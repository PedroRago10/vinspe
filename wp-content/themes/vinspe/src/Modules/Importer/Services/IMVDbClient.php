<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Services;

use Vinspe\Contracts\ImportClientInterface;
use Vinspe\Support\RateLimiter;

/**
 * HTTP client for the IMVDb REST API v1.
 *
 * Implements rate limiting (≈1 000 req/min), automatic retry on timeout,
 * and structured error logging for 4xx/5xx responses.
 *
 * Requirements: 2.1, 2.5, 2.6
 */
final class IMVDbClient implements ImportClientInterface
{
    /** Base URL for all IMVDb API v1 endpoints. */
    public const BASE_URL = 'https://imvdb.com/api/v1';

    /**
     * Minimum interval between consecutive requests in milliseconds.
     * 60 ms ≈ 1 000 requests per minute.
     */
    public const MIN_INTERVAL_MS = 60;

    /** Cache key used to track the timestamp of the last request. */
    private const LAST_REQUEST_KEY = 'imvdb_last_request_ts';

    /** Cache group for rate-limit tracking. */
    private const CACHE_GROUP = 'imvdb_client';

    public function __construct(
        private readonly string $apiKey,
        private readonly RateLimiter $rateLimiter,
    ) {}

    private ?string $lastError = null;

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    // -------------------------------------------------------------------------
    // ImportClientInterface
    // -------------------------------------------------------------------------

    /**
     * Fetch a single video by its IMVDb identifier.
     *
     * Calls GET /video/{externalId}?include=sources,bts,credits
     *
     * @param int|string $externalId IMVDb video ID.
     *
     * @return array<string, mixed>|null Decoded JSON payload, or null on error.
     */
    public function fetchVideo(int|string $externalId): ?array
    {
        $url = sprintf(
            '%s/video/%s?include=sources,bts,credits',
            self::BASE_URL,
            rawurlencode((string) $externalId),
        );

        return $this->request($url);
    }

    /**
     * Search for videos matching a query string.
     *
     * Calls GET /search/videos?q={query}&page={page}&per_page=50
     *
     * @param string $query Search term.
     * @param int    $page  1-based page number.
     *
     * @return array<int, array<string, mixed>> List of video payloads (results key), or empty array on error.
     */
    public function searchVideos(string $query, int $page = 1): array
    {
        $url = sprintf(
            '%s/search/videos?q=%s&page=%d&per_page=50',
            self::BASE_URL,
            rawurlencode($query),
            $page,
        );

        $response = $this->request($url);

        if ($response === null) {
            return [];
        }

        // IMVDb search responses wrap results under a "results" key.
        if (isset($response['results']) && is_array($response['results'])) {
            return $response['results'];
        }

        // Fallback: if the response itself is a list, return it directly.
        return array_is_list($response) ? $response : [];
    }

    /**
     * Fetch a single entity (artist, director, studio) by its IMVDb identifier.
     *
     * Calls GET /entity/{externalId}
     *
     * @param int|string $externalId IMVDb entity ID.
     *
     * @return array<string, mixed>|null Decoded JSON payload, or null on error.
     */
    public function fetchEntity(int|string $externalId): ?array
    {
        $url = sprintf(
            '%s/entity/%s',
            self::BASE_URL,
            rawurlencode((string) $externalId),
        );

        return $this->request($url);
    }

    // -------------------------------------------------------------------------
    // Internal HTTP layer
    // -------------------------------------------------------------------------

    /**
     * Execute a GET request against the IMVDb API with rate limiting and retry.
     *
     * - Enforces MIN_INTERVAL_MS between consecutive requests.
     * - Retries once after a 2-second backoff on timeout (WP_Error).
     * - Logs and returns null on HTTP 4xx/5xx responses.
     *
     * @param string $url Fully-qualified URL to request.
     *
     * @return array<string, mixed>|null Decoded JSON body, or null on error.
     */
    private function request(string $url): ?array
    {
        $this->lastError = null;

        if (trim($this->apiKey) === '') {
            $this->lastError = 'Missing API key.';
            error_log('[IMVDbClient] Missing API key; request skipped.');

            return null;
        }

        $this->enforceRateLimit();

        $result = $this->doRequest($url);

        // On timeout (WP_Error), retry once after a 2-second backoff.
        if ($result instanceof \WP_Error) {
            if ($result->get_error_code() === 'http_request_failed') {
                sleep(2);
                $this->enforceRateLimit();
                $result = $this->doRequest($url);
            }

            // If still a WP_Error after retry, log and return null.
            if ($result instanceof \WP_Error) {
                $this->lastError = sprintf(
                    '%s: %s',
                    $result->get_error_code(),
                    $result->get_error_message(),
                );

                error_log(sprintf(
                    '[IMVDbClient] WP_Error on %s — %s: %s',
                    $url,
                    $result->get_error_code(),
                    $result->get_error_message(),
                ));

                return null;
            }
        }

        $statusCode = (int) wp_remote_retrieve_response_code($result);

        if ($statusCode >= 500) {
            sleep(2);
            $this->enforceRateLimit();
            $result = $this->doRequest($url);

            if ($result instanceof \WP_Error) {
                $this->lastError = sprintf(
                    '%s: %s',
                    $result->get_error_code(),
                    $result->get_error_message(),
                );

                error_log(sprintf(
                    '[IMVDbClient] WP_Error on retry for %s: %s',
                    $url,
                    $this->lastError,
                ));

                return null;
            }

            $statusCode = (int) wp_remote_retrieve_response_code($result);
        }

        if ($statusCode >= 400) {
            $this->lastError = sprintf('HTTP %d', $statusCode);

            error_log(sprintf(
                '[IMVDbClient] HTTP %d on %s',
                $statusCode,
                $url,
            ));

            return null;
        }

        $body = wp_remote_retrieve_body($result);

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            $this->lastError = 'Invalid JSON response.';

            return null;
        }

        return $decoded;
    }

    /**
     * Perform the actual wp_remote_get call and record the request timestamp.
     *
     * @param string $url Fully-qualified URL.
     *
     * @return array<string, mixed>|\WP_Error WordPress HTTP response or error.
     */
    private function doRequest(string $url): array|\WP_Error
    {
        $response = wp_remote_get($url, [
            'headers' => [
                'IMVDB-APP-KEY' => $this->apiKey,
            ],
            'timeout' => 15,
        ]);

        // Record the timestamp of this request for rate-limit enforcement.
        wp_cache_set(
            self::LAST_REQUEST_KEY,
            $this->nowMs(),
            self::CACHE_GROUP,
            60,
        );

        // Record a hit in the shared RateLimiter so other components can
        // observe the IMVDb request budget.
        $this->rateLimiter->hit('imvdb');

        return $response;
    }

    /**
     * Block execution until MIN_INTERVAL_MS has elapsed since the last request.
     *
     * Uses the WordPress Object Cache to persist the last-request timestamp
     * across PHP processes (when a persistent cache like Redis is available).
     */
    private function enforceRateLimit(): void
    {
        $lastMs = (int) wp_cache_get(self::LAST_REQUEST_KEY, self::CACHE_GROUP);

        if ($lastMs > 0) {
            $elapsedMs = $this->nowMs() - $lastMs;

            if ($elapsedMs < self::MIN_INTERVAL_MS) {
                $sleepUs = (self::MIN_INTERVAL_MS - $elapsedMs) * 1_000;
                usleep($sleepUs);
            }
        }
    }

    /**
     * Return the current Unix timestamp in milliseconds.
     */
    private function nowMs(): int
    {
        return (int) round(microtime(true) * 1_000);
    }
}

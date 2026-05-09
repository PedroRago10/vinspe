<?php

declare(strict_types=1);

namespace Vinspe\Modules\API\Middleware;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST API rate-limit middleware.
 *
 * Enforces a limit of 60 requests per minute per IP for unauthenticated
 * public endpoints. Returns HTTP 429 with a `Retry-After` header when the
 * limit is exceeded.
 *
 * Requirement 9.7 — Rate limiting of 60 req/min per IP.
 * Requirement 9.8 — HTTP 429 with Retry-After header on excess.
 */
final class RateLimitMiddleware
{
    /** Maximum number of requests allowed per window. */
    public const LIMIT = 60;

    /** Time window in seconds. */
    public const WINDOW = 60;

    /**
     * Check whether the current request is within the rate limit.
     *
     * Uses the WordPress Object Cache (wp_cache_get / wp_cache_set /
     * wp_cache_incr) to track request counts per IP address, bucketed by
     * the current time window.
     *
     * @param WP_REST_Request $request Incoming REST request.
     * @return WP_Error|true  Returns true when the request is allowed;
     *                        WP_Error with status 429 when the limit is exceeded.
     */
    public function check(WP_REST_Request $request): WP_Error|true
    {
        $ip  = $this->resolveClientIp();
        $key = 'rate_limit:' . md5($ip) . ':' . (int) floor(time() / self::WINDOW);

        $count = $this->getCounter($key);

        if ($count === false) {
            // First request in this window — initialise the counter.
            $this->setCounter($key, 1);

            return true;
        }

        if ((int) $count >= self::LIMIT) {
            $retryAfter = self::WINDOW - (time() % self::WINDOW);

            return new WP_Error(
                'rate_limit_exceeded',
                'Too Many Requests',
                [
                    'status'      => 429,
                    'retry_after' => $retryAfter,
                ],
            );
        }

        // Increment the existing counter.  wp_cache_incr returns the new value
        // on success or false when the key does not exist (race condition).
        $incremented = $this->incrementCounter($key);

        if ($incremented === false) {
            // Key expired between the get and the incr — safe to allow and
            // re-initialise.
            $this->setCounter($key, 1);
        }

        return true;
    }

    /**
     * Register the middleware hooks with WordPress.
     *
     * Hooks into `rest_pre_dispatch` to run the rate-limit check before any
     * REST handler executes, and into `rest_post_dispatch` to inject
     * rate-limit headers into every response.
     */
    public function register(): void
    {
        add_filter('rest_pre_dispatch', [$this, 'handlePreDispatch'], 10, 3);
        add_filter('rest_post_dispatch', [$this, 'handlePostDispatch'], 10, 3);
    }

    /**
     * `rest_pre_dispatch` callback.
     *
     * Applies rate limiting only to unauthenticated requests. Runs the
     * rate-limit check and short-circuits the REST dispatch with a WP_Error
     * when the limit is exceeded.
     *
     * @param mixed           $result  Current pre-dispatch result (null by default).
     * @param WP_REST_Server  $server  REST server instance.
     * @param WP_REST_Request $request Incoming request.
     * @return mixed  The original $result when allowed, or a WP_Error on excess.
     */
    public function handlePreDispatch(mixed $result, WP_REST_Server $server, WP_REST_Request $request): mixed
    {
        // Rate limiting only applies to unauthenticated (public) requests.
        if (is_user_logged_in()) {
            return $result;
        }

        $check = $this->check($request);

        if (is_wp_error($check)) {
            return $check;
        }

        return $result;
    }

    /**
     * `rest_post_dispatch` callback.
     *
     * Injects `X-RateLimit-Limit` and `X-RateLimit-Remaining` headers into
     * every REST response, and adds a `Retry-After` header when the response
     * status is 429.
     *
     * @param WP_REST_Response $response Outgoing REST response.
     * @param WP_REST_Server   $server   REST server instance.
     * @param WP_REST_Request  $request  Original request.
     * @return WP_REST_Response The (possibly modified) response.
     */
    public function handlePostDispatch(WP_REST_Response $response, WP_REST_Server $server, WP_REST_Request $request): WP_REST_Response
    {
        $ip        = $this->resolveClientIp();
        $key       = 'rate_limit:' . md5($ip) . ':' . (int) floor(time() / self::WINDOW);
        $count     = (int) ($this->getCounter($key) ?: 0);
        $remaining = max(0, self::LIMIT - $count);

        $response->header('X-RateLimit-Limit', (string) self::LIMIT);
        $response->header('X-RateLimit-Remaining', (string) $remaining);

        if ($response->get_status() === 429) {
            $retryAfter = self::WINDOW - (time() % self::WINDOW);
            $response->header('Retry-After', (string) $retryAfter);
        }

        return $response;
    }

    /**
     * Resolve the real client IP address.
     *
     * Prefers the first entry of `HTTP_X_FORWARDED_FOR` when the application
     * is running behind a reverse proxy; falls back to `REMOTE_ADDR`.
     */
    private function resolveClientIp(): string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';

        if ($forwarded !== '') {
            // X-Forwarded-For may contain a comma-separated list; the first
            // entry is the original client IP.
            $parts = explode(',', $forwarded);

            return trim($parts[0]);
        }

        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    private function shouldUseTransientFallback(): bool
    {
        return function_exists('wp_using_ext_object_cache') && !wp_using_ext_object_cache();
    }

    private function getCounter(string $key): int|false
    {
        if ($this->shouldUseTransientFallback()) {
            $value = get_transient($key);

            return $value === false ? false : (int) $value;
        }

        $value = wp_cache_get($key, 'mvp_rate_limit');

        return $value === false ? false : (int) $value;
    }

    private function setCounter(string $key, int $value): void
    {
        if ($this->shouldUseTransientFallback()) {
            set_transient($key, $value, self::WINDOW);

            return;
        }

        wp_cache_set($key, $value, 'mvp_rate_limit', self::WINDOW);
    }

    private function incrementCounter(string $key): int|false
    {
        if ($this->shouldUseTransientFallback()) {
            $value = $this->getCounter($key);

            if ($value === false) {
                return false;
            }

            $value++;
            $this->setCounter($key, $value);

            return $value;
        }

        $incremented = wp_cache_incr($key, 1, 'mvp_rate_limit');

        return $incremented === false ? false : (int) $incremented;
    }
}

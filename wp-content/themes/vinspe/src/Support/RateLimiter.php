<?php

declare(strict_types=1);

namespace Vinspe\Support;

/**
 * Generic token-bucket rate limiter backed by the WordPress Object Cache.
 *
 * Used by:
 * - REST API middleware (60 req/min per IP) — Requirement 9.7
 * - IMVDb import client (respect API rate limits) — Requirement 2.6
 * - Login protection (5 attempts / 15 min per IP) — Requirement 12.5
 */
final class RateLimiter
{
    /**
     * @param string $group       Cache group name (e.g. "rate_limit:api").
     * @param int    $maxAttempts Maximum number of attempts allowed within the window.
     * @param int    $windowSecs  Time window in seconds.
     */
    public function __construct(
        private readonly string $group,
        private readonly int $maxAttempts,
        private readonly int $windowSecs,
    ) {}

    /**
     * Check whether the given key is within the allowed rate.
     *
     * @param string $key A unique identifier for the rate-limited subject (e.g. IP address).
     *
     * @return bool True when the request is allowed, false when the limit is exceeded.
     */
    public function isAllowed(string $key): bool
    {
        return $this->getAttempts($key) < $this->maxAttempts;
    }

    /**
     * Record a single attempt for the given key and return the updated count.
     *
     * @param string $key A unique identifier for the rate-limited subject.
     *
     * @return int The total number of attempts recorded within the current window.
     */
    public function hit(string $key): int
    {
        $cacheKey = $this->buildCacheKey($key);
        $current  = (int) wp_cache_get($cacheKey, $this->group);

        if ($current === 0) {
            wp_cache_set($cacheKey, 1, $this->group, $this->windowSecs);

            return 1;
        }

        $new = $current + 1;
        wp_cache_set($cacheKey, $new, $this->group, $this->windowSecs);

        return $new;
    }

    /**
     * Return the number of attempts recorded for the given key in the current window.
     *
     * @param string $key A unique identifier for the rate-limited subject.
     */
    public function getAttempts(string $key): int
    {
        return (int) wp_cache_get($this->buildCacheKey($key), $this->group);
    }

    /**
     * Return the number of seconds remaining until the window resets.
     *
     * Note: WordPress Object Cache does not expose TTL natively; this returns
     * the full window duration as a conservative upper bound.
     *
     * @param string $key A unique identifier for the rate-limited subject.
     */
    public function getRetryAfter(string $key): int
    {
        // WordPress Object Cache does not expose remaining TTL.
        // Return the full window as a safe upper bound.
        return $this->windowSecs;
    }

    /**
     * Reset the attempt counter for the given key.
     *
     * @param string $key A unique identifier for the rate-limited subject.
     */
    public function reset(string $key): void
    {
        wp_cache_delete($this->buildCacheKey($key), $this->group);
    }

    /**
     * Return the maximum number of attempts allowed within the window.
     */
    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    /**
     * Return the time window in seconds.
     */
    public function getWindowSecs(): int
    {
        return $this->windowSecs;
    }

    private function buildCacheKey(string $key): string
    {
        return sprintf('%s:%s', $this->group, $key);
    }
}

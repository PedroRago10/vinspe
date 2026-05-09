<?php

declare(strict_types=1);

namespace Vinspe\Support;

/**
 * Thin wrapper around the WordPress Object Cache API.
 *
 * Provides a consistent interface for cache reads, writes and
 * group-based invalidation. Degrades gracefully when the cache
 * backend (Redis/Memcached) is unavailable.
 *
 * Requirement 11.1 — Cache-first reads via WordPress Object Cache.
 * Requirement 11.2 — Automatic invalidation on data changes.
 * Requirement 11.7 — Graceful degradation when cache is unavailable.
 */
class CacheManager
{
    /**
     * Retrieve a value from the cache.
     *
     * @param string $key   Cache key.
     * @param string $group Cache group.
     *
     * @return mixed The cached value, or null when not found or on error.
     */
    public function get(string $key, string $group = ''): mixed
    {
        try {
            $value = wp_cache_get($this->versionedKey($key, $group), $group);

            return $value !== false ? $value : null;
        } catch (\Throwable) {
            // Graceful degradation: treat cache miss on error.
            return null;
        }
    }

    /**
     * Store a value in the cache.
     *
     * @param string $key        Cache key.
     * @param mixed  $value      Value to store (must be serialisable).
     * @param string $group      Cache group.
     * @param int    $expiration TTL in seconds (0 = no expiration).
     *
     * @return bool True on success, false on failure.
     */
    public function set(string $key, mixed $value, string $group = '', int $expiration = 0): bool
    {
        try {
            return (bool) wp_cache_set($this->versionedKey($key, $group), $value, $group, $expiration);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Delete a single cache entry.
     *
     * @param string $key   Cache key.
     * @param string $group Cache group.
     *
     * @return bool True on success, false when the key did not exist.
     */
    public function delete(string $key, string $group = ''): bool
    {
        try {
            $deletedVersioned = (bool) wp_cache_delete($this->versionedKey($key, $group), $group);
            $deletedLegacy    = (bool) wp_cache_delete($key, $group);

            return $deletedVersioned || $deletedLegacy;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Invalidate all entries belonging to a cache group.
     *
     * Uses wp_cache_flush_group() when available (Redis Object Cache),
     * otherwise falls back to incrementing a group version key.
     *
     * @param string $group The cache group to flush.
     */
    public function flushGroup(string $group): void
    {
        try {
            if (function_exists('wp_cache_flush_group') && wp_cache_flush_group($group)) {

                return;
            }

            // Fallback: increment a version key so all group keys become stale.
            $versionKey = sprintf('__group_version__%s', $group);
            $version    = $this->groupVersion($group);
            wp_cache_set($versionKey, $version + 1, 'cache_versions', 0);
        } catch (\Throwable) {
            // Graceful degradation: log but do not throw.
        }
    }

    /**
     * Retrieve a value from the cache, or compute and store it if missing.
     *
     * @param string   $key        Cache key.
     * @param string   $group      Cache group.
     * @param int      $expiration TTL in seconds.
     * @param callable $callback   Factory called on cache miss; receives no arguments.
     *
     * @return mixed The cached or freshly computed value.
     */
    public function remember(string $key, string $group, int $expiration, callable $callback): mixed
    {
        $cached = $this->get($key, $group);

        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();

        if ($value !== null) {
            $this->set($key, $value, $group, $expiration);
        }

        return $value;
    }

    private function versionedKey(string $key, string $group): string
    {
        if ($group === '') {
            return $key;
        }

        return sprintf('v%d:%s', $this->groupVersion($group), $key);
    }

    private function groupVersion(string $group): int
    {
        if ($group === '') {
            return 1;
        }

        try {
            $version = wp_cache_get(sprintf('__group_version__%s', $group), 'cache_versions');

            return $version === false ? 1 : max(1, (int) $version);
        } catch (\Throwable) {
            return 1;
        }
    }
}

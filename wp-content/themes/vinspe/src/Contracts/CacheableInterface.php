<?php

declare(strict_types=1);

namespace Vinspe\Contracts;

/**
 * Contract for objects that can be stored in the cache layer.
 *
 * Implementing this interface allows CacheManager to handle cache
 * key generation, TTL and group management in a uniform way.
 * Requirement 11.1 — Cache-first reads via Object Cache.
 */
interface CacheableInterface
{
    /**
     * Return the unique cache key for this object.
     *
     * Keys should be deterministic and include all parameters that
     * affect the cached value (e.g. "mv:detail:{slug}:{locale}").
     */
    public function getCacheKey(): string;

    /**
     * Return the time-to-live in seconds for this cache entry.
     *
     * A value of 0 means the entry never expires (until invalidated).
     */
    public function getCacheTtl(): int;

    /**
     * Return the cache group name.
     *
     * Groups allow bulk invalidation of related entries
     * (e.g. invalidating all "music_videos" entries at once).
     */
    public function getCacheGroup(): string;
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Auth\Repositories;

/**
 * Contract for the login-attempt repository.
 *
 * Extracted so that LoginRateLimiter can be unit-tested without a real
 * database connection (the interface can be mocked by PHPUnit).
 *
 * Requirements:
 *   12.5 — Rate-limit login attempts: block IP after 5 failures for 15 min.
 *   13.3 — Repository is the sole database access layer.
 */
interface LoginAttemptRepositoryInterface
{
    /**
     * Find the login-attempt record for the given IP address.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return object|null Row object with ip_address, attempt_count, blocked_until,
     *                     last_attempt_at; or null if no record exists.
     */
    public function findByIp(string $ip): ?object;

    /**
     * Insert a new record for the given IP with attempt_count = 1.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function insert(string $ip): bool;

    /**
     * Increment the attempt_count for the given IP by 1.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function incrementAttempts(string $ip): bool;

    /**
     * Set the blocked_until timestamp for the given IP.
     *
     * @param string $ip           IPv4 or IPv6 address.
     * @param string $blockedUntil MySQL DATETIME string (UTC).
     *
     * @return bool True on success, false on failure.
     */
    public function setBlockedUntil(string $ip, string $blockedUntil): bool;

    /**
     * Delete the login-attempt record for the given IP.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function delete(string $ip): bool;

    /**
     * Insert a new record or increment attempt_count if one already exists.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function upsert(string $ip): bool;
}

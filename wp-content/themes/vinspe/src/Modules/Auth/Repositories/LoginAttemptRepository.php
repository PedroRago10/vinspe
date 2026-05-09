<?php

declare(strict_types=1);

namespace Vinspe\Modules\Auth\Repositories;

/**
 * Repository for the mv_login_attempts table.
 *
 * Tracks failed login attempts per IP address and stores the
 * blocked_until timestamp when an IP is temporarily locked out.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 *
 * Requirements:
 *   12.5  — Rate-limit login attempts: block IP after 5 failures for 15 min.
 *   12.4  — Use prepared statements for all custom SQL queries.
 *   13.3  — Repository is the sole database access layer.
 */
final class LoginAttemptRepository implements LoginAttemptRepositoryInterface
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_login_attempts';
    }

    /**
     * Find the login-attempt record for the given IP address.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return object|null Row object with ip_address, attempt_count, blocked_until,
     *                     last_attempt_at; or null if no record exists.
     */
    public function findByIp(string $ip): ?object
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE ip_address = %s LIMIT 1",
            $ip,
        );

        $row = $this->wpdb->get_row($sql);

        return $row !== null ? $row : null;
    }

    /**
     * Insert a new record for the given IP with attempt_count = 1.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function insert(string $ip): bool
    {
        $result = $this->wpdb->insert(
            $this->table,
            [
                'ip_address'      => $ip,
                'attempt_count'   => 1,
                'blocked_until'   => null,
                'last_attempt_at' => current_time('mysql', true),
            ],
            ['%s', '%d', '%s', '%s'],
        );

        return $result !== false;
    }

    /**
     * Increment the attempt_count for the given IP by 1.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function incrementAttempts(string $ip): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}`
             SET attempt_count   = attempt_count + 1,
                 last_attempt_at = %s
             WHERE ip_address = %s",
            current_time('mysql', true),
            $ip,
        );

        $result = $this->wpdb->query($sql);

        return $result !== false;
    }

    /**
     * Set the blocked_until timestamp for the given IP.
     *
     * @param string $ip           IPv4 or IPv6 address.
     * @param string $blockedUntil MySQL DATETIME string (UTC) until which the IP is blocked.
     *
     * @return bool True on success, false on failure.
     */
    public function setBlockedUntil(string $ip, string $blockedUntil): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['blocked_until' => $blockedUntil],
            ['ip_address'    => $ip],
            ['%s'],
            ['%s'],
        );

        return $result !== false;
    }

    /**
     * Delete the login-attempt record for the given IP.
     *
     * Called after a successful login to clear the failure counter.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function delete(string $ip): bool
    {
        $result = $this->wpdb->delete(
            $this->table,
            ['ip_address' => $ip],
            ['%s'],
        );

        return $result !== false;
    }

    /**
     * Insert a new record or increment attempt_count if one already exists.
     *
     * Uses INSERT … ON DUPLICATE KEY UPDATE so the operation is atomic.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True on success, false on failure.
     */
    public function upsert(string $ip): bool
    {
        $now = current_time('mysql', true);

        $sql = $this->wpdb->prepare(
            "INSERT INTO `{$this->table}` (ip_address, attempt_count, blocked_until, last_attempt_at)
             VALUES (%s, 1, NULL, %s)
             ON DUPLICATE KEY UPDATE
                 attempt_count   = attempt_count + 1,
                 last_attempt_at = VALUES(last_attempt_at)",
            $ip,
            $now,
        );

        $result = $this->wpdb->query($sql);

        return $result !== false;
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Auth\Services;

use Vinspe\Modules\Auth\Repositories\LoginAttemptRepositoryInterface;

/**
 * Login rate-limiter service.
 *
 * Enforces a maximum of MAX_ATTEMPTS failed login attempts per IP address
 * within a rolling window. After the threshold is reached the IP is blocked
 * for BLOCK_DURATION_MINUTES minutes.
 *
 * WordPress hooks registered by register():
 *   - authenticate (priority 30) — blocks the login attempt before WP processes it.
 *   - wp_login_failed             — records a failure after WP rejects credentials.
 *   - wp_login                    — clears the failure record on successful login.
 *
 * Requirements:
 *   12.5 — Rate-limit login: block IP after 5 failures for 15 min.
 *   13.2 — Business logic lives in Service classes.
 */
final class LoginRateLimiter
{
    /** Maximum number of failed attempts before an IP is blocked. */
    public const MAX_ATTEMPTS = 5;

    /** Duration (in minutes) for which a blocked IP cannot attempt login. */
    public const BLOCK_DURATION_MINUTES = 15;

    public function __construct(
        private readonly LoginAttemptRepositoryInterface $repo,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Check whether the given IP is currently allowed to attempt a login.
     *
     * @param string $ip IPv4 or IPv6 address.
     *
     * @return bool True if the IP is allowed, false if it is blocked.
     */
    public function check(string $ip): bool
    {
        $record = $this->repo->findByIp($ip);

        if ($record === null) {
            return true;
        }

        if (
            !empty($record->blocked_until)
            && strtotime($record->blocked_until . ' UTC') > time()
        ) {
            return false;
        }

        return true;
    }

    /**
     * Record a failed login attempt for the given IP.
     *
     * Upserts the attempt record (incrementing the counter) and, when the
     * counter reaches MAX_ATTEMPTS, sets blocked_until to NOW() + 15 minutes.
     *
     * @param string $ip IPv4 or IPv6 address.
     */
    public function recordFailure(string $ip): void
    {
        $this->repo->upsert($ip);

        // Re-fetch to get the updated attempt_count.
        $record = $this->repo->findByIp($ip);

        if ($record !== null && (int) $record->attempt_count >= self::MAX_ATTEMPTS) {
            $blockedUntil = gmdate(
                'Y-m-d H:i:s',
                time() + self::BLOCK_DURATION_MINUTES * 60,
            );

            $this->repo->setBlockedUntil($ip, $blockedUntil);
        }
    }

    /**
     * Clear all failure records for the given IP after a successful login.
     *
     * @param string $ip IPv4 or IPv6 address.
     */
    public function clearFailures(string $ip): void
    {
        $this->repo->delete($ip);
    }

    // -------------------------------------------------------------------------
    // WordPress hook registration
    // -------------------------------------------------------------------------

    /**
     * Register the WordPress hooks that integrate the rate limiter into the
     * authentication flow.
     */
    public function register(): void
    {
        add_filter('authenticate', [$this, 'onAuthenticate'], 30, 3);
        add_action('wp_login_failed', [$this, 'onLoginFailed']);
        add_action('wp_login', [$this, 'onLoginSuccess'], 10, 2);
    }

    // -------------------------------------------------------------------------
    // Hook callbacks
    // -------------------------------------------------------------------------

    /**
     * authenticate filter (priority 30) — runs before WordPress validates
     * credentials. Returns a WP_Error to short-circuit the login when the IP
     * is blocked.
     *
     * @param \WP_User|\WP_Error|null $user     Current authentication result.
     * @param string                  $username Submitted username (unused here).
     * @param string                  $password Submitted password (unused here).
     *
     * @return \WP_User|\WP_Error|null Original $user when allowed; WP_Error when blocked.
     */
    public function onAuthenticate(
        \WP_User|\WP_Error|null $user,
        string $username,
        string $password,
    ): \WP_User|\WP_Error|null {
        $ip = $this->getClientIp();

        if (!$this->check($ip)) {
            return new \WP_Error(
                'too_many_login_attempts',
                __(
                    'Too many failed login attempts. Please try again in 15 minutes.',
                    'vinspe',
                ),
            );
        }

        return $user;
    }

    /**
     * wp_login_failed action — fired by WordPress after a failed login attempt.
     *
     * @param string $username The username that failed to authenticate.
     */
    public function onLoginFailed(string $username): void
    {
        $ip = $this->getClientIp();
        $this->recordFailure($ip);
    }

    /**
     * wp_login action — fired by WordPress after a successful login.
     *
     * @param string   $userLogin The user's login name.
     * @param \WP_User $user      The authenticated WP_User object.
     */
    public function onLoginSuccess(string $userLogin, \WP_User $user): void
    {
        $ip = $this->getClientIp();
        $this->clearFailures($ip);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Resolve the client IP address from the current request.
     *
     * Prefers REMOTE_ADDR (the direct connection IP) to avoid spoofing via
     * forwarded headers. Falls back to '0.0.0.0' when running in CLI/test
     * contexts where $_SERVER is not populated.
     *
     * @return string IPv4 or IPv6 address string.
     */
    private function getClientIp(): string
    {
        return isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '0.0.0.0';
    }
}

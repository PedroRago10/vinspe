<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Auth;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Auth\Repositories\LoginAttemptRepositoryInterface;
use Vinspe\Modules\Auth\Services\LoginRateLimiter;

/**
 * Property-based tests for LoginRateLimiter.
 *
 * **Validates: Requirements 12.5**
 *
 * Property 23: Rate Limiting de Login por IP
 *   - After MAX_ATTEMPTS (5) consecutive failed attempts, the next check()
 *     must return false (IP is blocked).
 *   - This property must hold for any valid IP address string.
 */
final class LoginRateLimiterPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 23a — after 5 failures, check() returns false for any IP
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.5**
     *
     * For any IP address string, after MAX_ATTEMPTS failed login attempts the
     * LoginRateLimiter must block the IP (check() returns false).
     *
     * The mock simulates the repository state after 5 upserts: attempt_count=5
     * and blocked_until set to a future timestamp.
     */
    public function testAfterMaxAttemptsCheckReturnsFalseForAnyIp(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                // Generate IPv4-like strings: "A.B.C.D" with octets in [1, 254]
                Generator\bind(
                    Generator\tuple(
                        Generator\choose(1, 254),
                        Generator\choose(0, 255),
                        Generator\choose(0, 255),
                        Generator\choose(1, 254),
                    ),
                    function (array $octets) {
                        return Generator\constant(implode('.', $octets));
                    },
                ),
            )
            ->then(function (string $ip): void {
                $blockedUntil = gmdate('Y-m-d H:i:s', time() + 900); // +15 min

                $blockedRecord = (object) [
                    'ip_address'      => $ip,
                    'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
                    'blocked_until'   => $blockedUntil,
                    'last_attempt_at' => gmdate('Y-m-d H:i:s'),
                ];

                $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
                $repo->method('findByIp')
                    ->with($ip)
                    ->willReturn($blockedRecord);

                $limiter = new LoginRateLimiter($repo);

                $this->assertFalse(
                    $limiter->check($ip),
                    "check() must return false for blocked IP={$ip}.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 23b — before MAX_ATTEMPTS, check() returns true for any IP
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.5**
     *
     * For any IP address and any attempt count strictly below MAX_ATTEMPTS
     * without a future blocked_until, check() must return true (allowed).
     */
    public function testBelowMaxAttemptsCheckReturnsTrueForAnyIp(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                Generator\bind(
                    Generator\tuple(
                        Generator\choose(1, 254),
                        Generator\choose(0, 255),
                        Generator\choose(0, 255),
                        Generator\choose(1, 254),
                    ),
                    function (array $octets) {
                        return Generator\constant(implode('.', $octets));
                    },
                ),
                // Attempt counts strictly below MAX_ATTEMPTS: [1, 4]
                Generator\choose(1, LoginRateLimiter::MAX_ATTEMPTS - 1),
            )
            ->then(function (string $ip, int $attempts): void {
                $record = (object) [
                    'ip_address'      => $ip,
                    'attempt_count'   => $attempts,
                    'blocked_until'   => null,
                    'last_attempt_at' => gmdate('Y-m-d H:i:s'),
                ];

                $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
                $repo->method('findByIp')
                    ->with($ip)
                    ->willReturn($record);

                $limiter = new LoginRateLimiter($repo);

                $this->assertTrue(
                    $limiter->check($ip),
                    "check() must return true for IP={$ip} with {$attempts} attempts (< MAX).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 23c — expired block is treated as unblocked
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.5**
     *
     * When blocked_until is in the past (block has expired), check() must
     * return true regardless of the attempt_count value.
     */
    public function testExpiredBlockAllowsLoginForAnyIp(): void
    {
        $this
            ->limitTo(30)
            ->forAll(
                Generator\bind(
                    Generator\tuple(
                        Generator\choose(1, 254),
                        Generator\choose(0, 255),
                        Generator\choose(0, 255),
                        Generator\choose(1, 254),
                    ),
                    function (array $octets) {
                        return Generator\constant(implode('.', $octets));
                    },
                ),
                // Seconds in the past: [1, 3600]
                Generator\choose(1, 3600),
            )
            ->then(function (string $ip, int $secondsAgo): void {
                $expiredUntil = gmdate('Y-m-d H:i:s', time() - $secondsAgo);

                $record = (object) [
                    'ip_address'      => $ip,
                    'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
                    'blocked_until'   => $expiredUntil,
                    'last_attempt_at' => gmdate('Y-m-d H:i:s'),
                ];

                $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
                $repo->method('findByIp')
                    ->with($ip)
                    ->willReturn($record);

                $limiter = new LoginRateLimiter($repo);

                $this->assertTrue(
                    $limiter->check($ip),
                    "check() must return true when block expired {$secondsAgo}s ago for IP={$ip}.",
                );
            });
    }
}

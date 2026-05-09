<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Auth\Repositories\LoginAttemptRepositoryInterface;
use Vinspe\Modules\Auth\Services\LoginRateLimiter;

/**
 * Unit tests for LoginRateLimiter.
 *
 * Covers:
 *   - Requirement 12.5: Block IP after 5 failed login attempts for 15 minutes.
 *   - Requirement 13.7: Business logic is unit-testable via dependency injection.
 *
 * Uses PHPUnit createMock() to isolate LoginRateLimiter from the database.
 */
final class LoginRateLimiterTest extends TestCase
{
    // =========================================================================
    // Constants
    // =========================================================================

    public function testMaxAttemptsConstantIs5(): void
    {
        $this->assertSame(5, LoginRateLimiter::MAX_ATTEMPTS);
    }

    public function testBlockDurationMinutesConstantIs15(): void
    {
        $this->assertSame(15, LoginRateLimiter::BLOCK_DURATION_MINUTES);
    }

    // =========================================================================
    // check() — IP not in repository
    // =========================================================================

    /**
     * When no record exists for the IP, check() must return true (allowed).
     *
     * Requirement 12.5
     */
    public function testCheckReturnsTrueWhenNoRecordExists(): void
    {
        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn(null);

        $limiter = new LoginRateLimiter($repo);

        $this->assertTrue($limiter->check('192.168.1.1'));
    }

    // =========================================================================
    // check() — IP has attempts but is not blocked
    // =========================================================================

    /**
     * When the record exists with attempt_count < MAX_ATTEMPTS and no
     * blocked_until, check() must return true.
     *
     * Requirement 12.5
     */
    public function testCheckReturnsTrueWhenAttemptsAreBelowThreshold(): void
    {
        $record = (object) [
            'ip_address'      => '10.0.0.1',
            'attempt_count'   => 3,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn($record);

        $limiter = new LoginRateLimiter($repo);

        $this->assertTrue($limiter->check('10.0.0.1'));
    }

    /**
     * When the record exists with attempt_count = MAX_ATTEMPTS - 1 (4) and
     * no blocked_until, check() must return true.
     *
     * Requirement 12.5
     */
    public function testCheckReturnsTrueWhenAttemptCountIsOneBeforeThreshold(): void
    {
        $record = (object) [
            'ip_address'      => '10.0.0.2',
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS - 1,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn($record);

        $limiter = new LoginRateLimiter($repo);

        $this->assertTrue($limiter->check('10.0.0.2'));
    }

    // =========================================================================
    // check() — IP is blocked
    // =========================================================================

    /**
     * When blocked_until is in the future, check() must return false (blocked).
     *
     * Requirement 12.5
     */
    public function testCheckReturnsFalseWhenBlockedUntilIsInFuture(): void
    {
        $blockedUntil = gmdate('Y-m-d H:i:s', time() + 900); // +15 min

        $record = (object) [
            'ip_address'      => '10.0.0.3',
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
            'blocked_until'   => $blockedUntil,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn($record);

        $limiter = new LoginRateLimiter($repo);

        $this->assertFalse($limiter->check('10.0.0.3'));
    }

    /**
     * When blocked_until is exactly 1 second in the future, check() must
     * return false (still blocked).
     *
     * Requirement 12.5
     */
    public function testCheckReturnsFalseWhenBlockedUntilIsOneSecondInFuture(): void
    {
        $blockedUntil = gmdate('Y-m-d H:i:s', time() + 1);

        $record = (object) [
            'ip_address'      => '10.0.0.4',
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
            'blocked_until'   => $blockedUntil,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn($record);

        $limiter = new LoginRateLimiter($repo);

        $this->assertFalse($limiter->check('10.0.0.4'));
    }

    // =========================================================================
    // check() — expired block
    // =========================================================================

    /**
     * When blocked_until is in the past (block expired), check() must return
     * true (allowed again).
     *
     * Requirement 12.5
     */
    public function testCheckReturnsTrueWhenBlockHasExpired(): void
    {
        $expiredUntil = gmdate('Y-m-d H:i:s', time() - 1); // 1 second ago

        $record = (object) [
            'ip_address'      => '10.0.0.5',
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
            'blocked_until'   => $expiredUntil,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn($record);

        $limiter = new LoginRateLimiter($repo);

        $this->assertTrue($limiter->check('10.0.0.5'));
    }

    /**
     * When blocked_until is 15 minutes in the past, check() must return true.
     *
     * Requirement 12.5
     */
    public function testCheckReturnsTrueWhenBlockExpiredFifteenMinutesAgo(): void
    {
        $expiredUntil = gmdate('Y-m-d H:i:s', time() - 900); // -15 min

        $record = (object) [
            'ip_address'      => '10.0.0.6',
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
            'blocked_until'   => $expiredUntil,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('findByIp')->willReturn($record);

        $limiter = new LoginRateLimiter($repo);

        $this->assertTrue($limiter->check('10.0.0.6'));
    }

    // =========================================================================
    // recordFailure() — upsert and block after MAX_ATTEMPTS
    // =========================================================================

    /**
     * recordFailure() must call repo->upsert() and then repo->findByIp() to
     * check the updated count.
     *
     * Requirement 12.5
     */
    public function testRecordFailureCallsUpsertAndFindByIp(): void
    {
        $ip = '172.16.0.1';

        $record = (object) [
            'ip_address'      => $ip,
            'attempt_count'   => 2,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->expects($this->once())->method('upsert')->with($ip);
        $repo->expects($this->once())->method('findByIp')->with($ip)->willReturn($record);
        $repo->expects($this->never())->method('setBlockedUntil');

        $limiter = new LoginRateLimiter($repo);
        $limiter->recordFailure($ip);
    }

    /**
     * recordFailure() must call setBlockedUntil() when attempt_count reaches
     * MAX_ATTEMPTS after the upsert.
     *
     * Requirement 12.5
     */
    public function testRecordFailureSetsBlockedUntilWhenAttemptCountReachesMax(): void
    {
        $ip = '172.16.0.2';

        $record = (object) [
            'ip_address'      => $ip,
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('upsert')->with($ip);
        $repo->method('findByIp')->with($ip)->willReturn($record);
        $repo->expects($this->once())
            ->method('setBlockedUntil')
            ->with(
                $ip,
                $this->callback(static function (string $blockedUntil): bool {
                    // blocked_until must be approximately NOW + 15 minutes.
                    // The value is stored as UTC, so parse it as UTC.
                    $ts = strtotime($blockedUntil . ' UTC');
                    $expected = time() + LoginRateLimiter::BLOCK_DURATION_MINUTES * 60;

                    // Allow ±5 seconds tolerance for test execution time.
                    return abs($ts - $expected) <= 5;
                }),
            );

        $limiter = new LoginRateLimiter($repo);
        $limiter->recordFailure($ip);
    }

    /**
     * recordFailure() must call setBlockedUntil() when attempt_count exceeds
     * MAX_ATTEMPTS (e.g. 6 or more).
     *
     * Requirement 12.5
     */
    public function testRecordFailureSetsBlockedUntilWhenAttemptCountExceedsMax(): void
    {
        $ip = '172.16.0.3';

        $record = (object) [
            'ip_address'      => $ip,
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS + 1,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('upsert')->with($ip);
        $repo->method('findByIp')->with($ip)->willReturn($record);
        $repo->expects($this->once())->method('setBlockedUntil');

        $limiter = new LoginRateLimiter($repo);
        $limiter->recordFailure($ip);
    }

    /**
     * recordFailure() must NOT call setBlockedUntil() when attempt_count is
     * below MAX_ATTEMPTS.
     *
     * Requirement 12.5
     */
    public function testRecordFailureDoesNotBlockWhenBelowMaxAttempts(): void
    {
        $ip = '172.16.0.4';

        $record = (object) [
            'ip_address'      => $ip,
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS - 1,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('upsert')->with($ip);
        $repo->method('findByIp')->with($ip)->willReturn($record);
        $repo->expects($this->never())->method('setBlockedUntil');

        $limiter = new LoginRateLimiter($repo);
        $limiter->recordFailure($ip);
    }

    /**
     * recordFailure() must NOT call setBlockedUntil() when findByIp returns
     * null after the upsert (edge case: record deleted between upsert and find).
     *
     * Requirement 12.5
     */
    public function testRecordFailureDoesNotBlockWhenRecordIsNullAfterUpsert(): void
    {
        $ip = '172.16.0.5';

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('upsert')->with($ip);
        $repo->method('findByIp')->with($ip)->willReturn(null);
        $repo->expects($this->never())->method('setBlockedUntil');

        $limiter = new LoginRateLimiter($repo);
        $limiter->recordFailure($ip);
    }

    // =========================================================================
    // recordFailure() — 15-minute block duration
    // =========================================================================

    /**
     * The blocked_until timestamp set by recordFailure() must be exactly
     * BLOCK_DURATION_MINUTES (15) minutes in the future.
     *
     * Requirement 12.5
     */
    public function testRecordFailureBlockDurationIsExactlyFifteenMinutes(): void
    {
        $ip = '172.16.0.6';

        $record = (object) [
            'ip_address'      => $ip,
            'attempt_count'   => LoginRateLimiter::MAX_ATTEMPTS,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $capturedBlockedUntil = null;

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('upsert');
        $repo->method('findByIp')->willReturn($record);
        $repo->method('setBlockedUntil')
            ->willReturnCallback(static function (string $ip, string $blockedUntil) use (&$capturedBlockedUntil): bool {
                $capturedBlockedUntil = $blockedUntil;
                return true;
            });

        $before = time();
        $limiter = new LoginRateLimiter($repo);
        $limiter->recordFailure($ip);
        $after = time();

        $this->assertNotNull($capturedBlockedUntil, 'setBlockedUntil must have been called.');

        // The value is stored as UTC, so parse it as UTC.
        $ts = strtotime($capturedBlockedUntil . ' UTC');
        $expectedMin = $before + LoginRateLimiter::BLOCK_DURATION_MINUTES * 60;
        $expectedMax = $after  + LoginRateLimiter::BLOCK_DURATION_MINUTES * 60;

        $this->assertGreaterThanOrEqual(
            $expectedMin,
            $ts,
            'blocked_until must be at least 15 minutes from now.',
        );

        $this->assertLessThanOrEqual(
            $expectedMax,
            $ts,
            'blocked_until must be at most 15 minutes from now.',
        );
    }

    // =========================================================================
    // clearFailures() — successful login clears the record
    // =========================================================================

    /**
     * clearFailures() must call repo->delete() with the given IP.
     *
     * Requirement 12.5
     */
    public function testClearFailuresCallsDelete(): void
    {
        $ip = '192.168.100.1';

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->expects($this->once())->method('delete')->with($ip);

        $limiter = new LoginRateLimiter($repo);
        $limiter->clearFailures($ip);
    }

    /**
     * After clearFailures(), check() must return true because the record is
     * gone (findByIp returns null).
     *
     * Requirement 12.5
     */
    public function testAfterClearFailuresCheckReturnsTrueForPreviouslyBlockedIp(): void
    {
        $ip = '192.168.100.2';

        // Simulate: after delete, findByIp returns null.
        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('delete')->with($ip);
        $repo->method('findByIp')->with($ip)->willReturn(null);

        $limiter = new LoginRateLimiter($repo);
        $limiter->clearFailures($ip);

        $this->assertTrue(
            $limiter->check($ip),
            'check() must return true after clearFailures() removes the record.',
        );
    }

    // =========================================================================
    // Block after exactly 5 failed attempts (integration scenario)
    // =========================================================================

    /**
     * Simulates the full scenario: 5 consecutive failures must result in the
     * IP being blocked. On the 5th recordFailure() call, setBlockedUntil()
     * must be invoked.
     *
     * Requirement 12.5
     */
    public function testBlockOccursAfterExactlyFiveFailedAttempts(): void
    {
        $ip = '10.10.10.10';

        // Simulate the repository state after 5 upserts.
        $recordAfterFifthFailure = (object) [
            'ip_address'      => $ip,
            'attempt_count'   => 5,
            'blocked_until'   => null,
            'last_attempt_at' => gmdate('Y-m-d H:i:s'),
        ];

        $repo = $this->createMock(LoginAttemptRepositoryInterface::class);
        $repo->method('upsert');
        $repo->method('findByIp')->willReturn($recordAfterFifthFailure);
        $repo->expects($this->once())->method('setBlockedUntil')->with($ip, $this->isType('string'));

        $limiter = new LoginRateLimiter($repo);

        // The 5th failure triggers the block.
        $limiter->recordFailure($ip);
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\API;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\API\Middleware\RateLimitMiddleware;
use WP_Error;
use WP_Mock;

/**
 * Property-based tests for RateLimitMiddleware.
 *
 * **Validates: Requirements 9.7**
 *
 * Property 21: Rate Limiting da REST API por IP
 *   - After exactly LIMIT (60) requests in a window, the next request must
 *     return a WP_Error with HTTP status 429.
 *   - For any count strictly below LIMIT, the request must be allowed (true).
 */
final class RateLimitMiddlewarePropertyTest extends TestCase
{
    use TestTrait;

    private RateLimitMiddleware $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        WP_Mock::setUp();
        $this->middleware = new RateLimitMiddleware();
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    // -------------------------------------------------------------------------
    // Property 21a — any count >= LIMIT triggers a 429 WP_Error
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.7**
     *
     * For any cached counter value >= 60, check() must return a WP_Error
     * with status 429. This holds for any IP address.
     */
    public function testAnyCountAtOrAboveLimitReturns429(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                // Counts at or above the limit: [60, 160]
                Generator\choose(RateLimitMiddleware::LIMIT, RateLimitMiddleware::LIMIT + 100),
            )
            ->then(function (int $count): void {
                WP_Mock::userFunction('wp_cache_get')
                    ->once()
                    ->andReturn($count);

                $request = $this->createMock(\WP_REST_Request::class);
                $result  = $this->middleware->check($request);

                $this->assertInstanceOf(
                    WP_Error::class,
                    $result,
                    "Expected WP_Error for count={$count} (>= LIMIT).",
                );

                /** @var WP_Error $result */
                $data = $result->get_error_data('rate_limit_exceeded');
                $this->assertSame(
                    429,
                    $data['status'],
                    "Expected HTTP 429 for count={$count}.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 21b — any count strictly below LIMIT allows the request
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.7**
     *
     * For any cached counter value in [1, 59], check() must return true
     * (request allowed), and wp_cache_incr must be called to increment.
     */
    public function testAnyCountBelowLimitAllowsRequest(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                // Counts strictly below the limit: [1, 59]
                Generator\choose(1, RateLimitMiddleware::LIMIT - 1),
            )
            ->then(function (int $count): void {
                WP_Mock::userFunction('wp_cache_get')
                    ->once()
                    ->andReturn($count);

                WP_Mock::userFunction('wp_cache_incr')
                    ->once()
                    ->andReturn($count + 1);

                $request = $this->createMock(\WP_REST_Request::class);
                $result  = $this->middleware->check($request);

                $this->assertTrue(
                    $result,
                    "Expected true (allowed) for count={$count} (< LIMIT).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 21c — the 61st request (after exactly 60) is blocked
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.7**
     *
     * Simulates the exact scenario: cache returns LIMIT (60), meaning 60
     * requests have already been made. The next call must be blocked.
     * This is the canonical "after exactly 60 requests, the 61st is blocked"
     * property described in the spec.
     */
    public function testSixtyFirstRequestIsBlocked(): void
    {
        $this
            ->limitTo(20)
            ->forAll(
                // Use different IPs to ensure the property holds universally.
                Generator\choose(1, 254),
            )
            ->then(function (int $lastOctet): void {
                $_SERVER['REMOTE_ADDR'] = "10.0.0.{$lastOctet}";

                // Cache reports exactly LIMIT requests already made.
                WP_Mock::userFunction('wp_cache_get')
                    ->once()
                    ->andReturn(RateLimitMiddleware::LIMIT);

                $request = $this->createMock(\WP_REST_Request::class);
                $result  = $this->middleware->check($request);

                $this->assertInstanceOf(
                    WP_Error::class,
                    $result,
                    "The 61st request from 10.0.0.{$lastOctet} must be blocked.",
                );

                /** @var WP_Error $result */
                $this->assertSame('rate_limit_exceeded', $result->get_error_code());

                $data = $result->get_error_data('rate_limit_exceeded');
                $this->assertSame(429, $data['status']);
                $this->assertArrayHasKey('retry_after', $data);
                $this->assertGreaterThanOrEqual(1, $data['retry_after']);
                $this->assertLessThanOrEqual(RateLimitMiddleware::WINDOW, $data['retry_after']);
            });
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\API;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\API\Middleware\RateLimitMiddleware;
use WP_Error;
use WP_Mock;

/**
 * Testes unitários para RateLimitMiddleware.
 *
 * Cobre:
 *  - Requirement 9.7: rate limiting de 60 req/min por IP.
 *  - Requirement 9.8: HTTP 429 com Retry-After quando limite excedido.
 */
final class RateLimitMiddlewareTest extends TestCase
{
    private RateLimitMiddleware $middleware;

    protected function setUp(): void
    {
        WP_Mock::setUp();
        $this->middleware = new RateLimitMiddleware();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        // Clean up superglobals between tests.
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    // -------------------------------------------------------------------------
    // Constants
    // -------------------------------------------------------------------------

    public function testLimitConstantIs60(): void
    {
        $this->assertSame(60, RateLimitMiddleware::LIMIT);
    }

    public function testWindowConstantIs60(): void
    {
        $this->assertSame(60, RateLimitMiddleware::WINDOW);
    }

    // -------------------------------------------------------------------------
    // check() — first request (cache miss)
    // -------------------------------------------------------------------------

    public function testCheckAllowsFirstRequestWhenCacheMiss(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->with(\WP_Mock\Functions::type('string'), 1, 'mvp_rate_limit', 60)
            ->andReturn(true);

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertTrue($result);
    }

    // -------------------------------------------------------------------------
    // check() — within limit (cache hit, count < LIMIT)
    // -------------------------------------------------------------------------

    public function testCheckAllowsRequestWhenCountBelowLimit(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(30);

        WP_Mock::userFunction('wp_cache_incr')
            ->once()
            ->andReturn(31);

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertTrue($result);
    }

    public function testCheckAllowsRequestWhenCountIsOneLessThanLimit(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.0.0.2';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(59); // one below LIMIT

        WP_Mock::userFunction('wp_cache_incr')
            ->once()
            ->andReturn(60);

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertTrue($result);
    }

    // -------------------------------------------------------------------------
    // check() — limit reached (count >= LIMIT)
    // -------------------------------------------------------------------------

    public function testCheckReturnsWpErrorWhenLimitExactlyReached(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.1.1';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(60); // exactly at LIMIT

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function testCheckReturnsWpErrorWhenLimitExceeded(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.1.2';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(100); // well above LIMIT

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function testCheckWpErrorHasCorrectCode(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.16.0.1';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(60);

        $request = $this->createMock(\WP_REST_Request::class);
        /** @var WP_Error $result */
        $result = $this->middleware->check($request);

        $this->assertSame('rate_limit_exceeded', $result->get_error_code());
    }

    public function testCheckWpErrorHasStatus429(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.16.0.2';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(60);

        $request = $this->createMock(\WP_REST_Request::class);
        /** @var WP_Error $result */
        $result = $this->middleware->check($request);

        $data = $result->get_error_data('rate_limit_exceeded');
        $this->assertSame(429, $data['status']);
    }

    public function testCheckWpErrorHasRetryAfterBetween1And60(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.16.0.3';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(60);

        $request = $this->createMock(\WP_REST_Request::class);
        /** @var WP_Error $result */
        $result = $this->middleware->check($request);

        $data        = $result->get_error_data('rate_limit_exceeded');
        $retryAfter  = $data['retry_after'];

        // retry_after = WINDOW - (time() % WINDOW), so it is in [1, 60].
        $this->assertIsInt($retryAfter);
        $this->assertGreaterThanOrEqual(1, $retryAfter);
        $this->assertLessThanOrEqual(60, $retryAfter);
    }

    // -------------------------------------------------------------------------
    // check() — wp_cache_incr race condition (returns false)
    // -------------------------------------------------------------------------

    public function testCheckHandlesIncrRaceConditionGracefully(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.10.10.10';

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(5);

        // Simulate key expiring between get and incr.
        WP_Mock::userFunction('wp_cache_incr')
            ->once()
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->andReturn(true);

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertTrue($result);
    }

    // -------------------------------------------------------------------------
    // check() — IP resolution
    // -------------------------------------------------------------------------

    public function testCheckUsesXForwardedForWhenPresent(): void
    {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.5, 10.0.0.1';
        unset($_SERVER['REMOTE_ADDR']);

        // The cache key should be derived from the first IP in the header.
        $bucket      = (int) floor(time() / RateLimitMiddleware::WINDOW);
        $expectedKey = 'rate_limit:' . md5('203.0.113.5') . ':' . $bucket;

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->with($expectedKey, 'mvp_rate_limit')
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->andReturn(true);

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertTrue($result);
    }

    public function testCheckFallsBackToRemoteAddrWhenNoForwardedFor(): void
    {
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';

        $bucket      = (int) floor(time() / RateLimitMiddleware::WINDOW);
        $expectedKey = 'rate_limit:' . md5('198.51.100.7') . ':' . $bucket;

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->with($expectedKey, 'mvp_rate_limit')
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->andReturn(true);

        $request = $this->createMock(\WP_REST_Request::class);
        $result  = $this->middleware->check($request);

        $this->assertTrue($result);
    }

    // -------------------------------------------------------------------------
    // handlePreDispatch()
    // -------------------------------------------------------------------------

    public function testHandlePreDispatchPassesThroughWhenAllowed(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        WP_Mock::userFunction('is_user_logged_in')->andReturn(false);
        WP_Mock::userFunction('wp_cache_get')->andReturn(false);
        WP_Mock::userFunction('wp_cache_set')->andReturn(true);
        WP_Mock::userFunction('is_wp_error')
            ->with(true)
            ->andReturn(false);

        $server  = $this->createMock(\WP_REST_Server::class);
        $request = $this->createMock(\WP_REST_Request::class);

        $result = $this->middleware->handlePreDispatch(null, $server, $request);

        $this->assertNull($result);
    }

    public function testHandlePreDispatchReturnsWpErrorWhenLimitExceeded(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        WP_Mock::userFunction('is_user_logged_in')->andReturn(false);
        WP_Mock::userFunction('wp_cache_get')->andReturn(60);
        WP_Mock::userFunction('is_wp_error')
            ->with(\Mockery::on(static fn (mixed $value): bool => $value instanceof WP_Error))
            ->andReturn(true);

        $server  = $this->createMock(\WP_REST_Server::class);
        $request = $this->createMock(\WP_REST_Request::class);

        $result = $this->middleware->handlePreDispatch(null, $server, $request);

        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function testHandlePreDispatchSkipsCheckForLoggedInUsers(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        WP_Mock::userFunction('is_user_logged_in')->andReturn(true);

        // wp_cache_get must NOT be called for authenticated users.
        WP_Mock::userFunction('wp_cache_get')->never();

        $server  = $this->createMock(\WP_REST_Server::class);
        $request = $this->createMock(\WP_REST_Request::class);

        $result = $this->middleware->handlePreDispatch('existing_result', $server, $request);

        $this->assertSame('existing_result', $result);
    }

    // -------------------------------------------------------------------------
    // handlePostDispatch()
    // -------------------------------------------------------------------------

    public function testHandlePostDispatchAddsRateLimitHeaders(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        WP_Mock::userFunction('wp_cache_get')->andReturn(10);

        $response = $this->createMock(\WP_REST_Response::class);
        $response->method('get_status')->willReturn(200);
        $response->expects($this->exactly(2))
            ->method('header')
            ->withConsecutive(
                ['X-RateLimit-Limit', '60'],
                ['X-RateLimit-Remaining', '50'],
            );

        $server  = $this->createMock(\WP_REST_Server::class);
        $request = $this->createMock(\WP_REST_Request::class);

        $returned = $this->middleware->handlePostDispatch($response, $server, $request);

        $this->assertSame($response, $returned);
    }

    public function testHandlePostDispatchAddsRetryAfterHeaderOn429(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        WP_Mock::userFunction('wp_cache_get')->andReturn(60);

        $response = $this->createMock(\WP_REST_Response::class);
        $response->method('get_status')->willReturn(429);
        $response->expects($this->exactly(3))
            ->method('header')
            ->withConsecutive(
                ['X-RateLimit-Limit', '60'],
                ['X-RateLimit-Remaining', '0'],
                [$this->equalTo('Retry-After'), $this->isType('string')],
            );

        $server  = $this->createMock(\WP_REST_Server::class);
        $request = $this->createMock(\WP_REST_Request::class);

        $this->middleware->handlePostDispatch($response, $server, $request);
    }

    // -------------------------------------------------------------------------
    // register()
    // -------------------------------------------------------------------------

    public function testRegisterAddsRestPreDispatchFilter(): void
    {
        WP_Mock::expectFilterAdded('rest_pre_dispatch', [$this->middleware, 'handlePreDispatch'], 10, 3);
        WP_Mock::expectFilterAdded('rest_post_dispatch', [$this->middleware, 'handlePostDispatch'], 10, 3);

        $this->middleware->register();

        $this->addToAssertionCount(1); // WP_Mock verifies the expectations on tearDown
    }
}

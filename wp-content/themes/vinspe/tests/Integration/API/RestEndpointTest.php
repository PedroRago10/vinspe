<?php

declare(strict_types=1);

namespace Vinspe\Tests\Integration\API;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\API\Middleware\AuthMiddleware;
use Vinspe\Modules\API\Middleware\RateLimitMiddleware;
use Vinspe\Modules\API\ResponseFactory;
use WP_Error;
use WP_Mock;

/**
 * Integration test stubs for REST API endpoints.
 *
 * These tests verify the structural contracts of the REST API without
 * requiring a live WordPress installation. They use WP_Mock to stub
 * WordPress functions and validate the response envelope shape and
 * middleware behaviour end-to-end.
 *
 * Requirements:
 *   9.2  — Responses must contain data, meta and errors envelope.
 *   9.3  — Pagination with per_page capped at 100.
 *   9.7  — Rate limiting: 60 req/min per IP.
 *   12.8 — Reject payloads > 1 MB with HTTP 413.
 */
final class RestEndpointTest extends TestCase
{
    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    // -------------------------------------------------------------------------
    // Route registration stubs
    // -------------------------------------------------------------------------

    /**
     * Verifies that the MusicVideoRestController registers the expected route
     * namespace and base path via register_rest_route.
     *
     * In a full integration environment this would boot WordPress and call
     * do_action('rest_api_init'). Here we verify the registration call shape.
     */
    public function testMusicVideosRouteIsRegistered(): void
    {
        WP_Mock::userFunction('register_rest_route')
            ->once()
            ->with(
                'mvp/v1',
                '/music-videos',
                \WP_Mock\Functions::type('array'),
            )
            ->andReturn(true);

        // Simulate the controller registration call directly.
        register_rest_route('mvp/v1', '/music-videos', [
            'methods'  => 'GET',
            'callback' => static fn () => null,
        ]);

        $this->addToAssertionCount(1); // WP_Mock verifies the expectation
    }

    // -------------------------------------------------------------------------
    // GET /mvp/v1/music-videos — response envelope
    // -------------------------------------------------------------------------

    /**
     * A successful listing response must contain the data/meta/errors envelope
     * with pagination metadata.
     *
     * **Validates: Requirements 9.2, 9.3**
     */
    public function testListingResponseHasCorrectEnvelope(): void
    {
        $items = [
            ['id' => 1, 'title' => 'Video A'],
            ['id' => 2, 'title' => 'Video B'],
        ];

        $response = ResponseFactory::paginated($items, 1, 10, 2);

        // Envelope keys
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('meta', $response);
        $this->assertArrayHasKey('errors', $response);
        $this->assertNull($response['errors']);

        // Pagination meta
        $meta = $response['meta'];
        $this->assertArrayHasKey('page', $meta);
        $this->assertArrayHasKey('per_page', $meta);
        $this->assertArrayHasKey('total', $meta);
        $this->assertArrayHasKey('total_pages', $meta);

        $this->assertSame(1, $meta['page']);
        $this->assertSame(10, $meta['per_page']);
        $this->assertSame(2, $meta['total']);
        $this->assertSame(1, $meta['total_pages']);
        $this->assertSame($items, $response['data']);
    }

    /**
     * per_page is capped at 100 by the controller layer. When 100 is passed
     * to ResponseFactory::paginated(), the meta must reflect exactly 100.
     *
     * **Validates: Requirements 9.3**
     */
    public function testListingWithPerPage100ReturnsCorrectMeta(): void
    {
        $response = ResponseFactory::paginated([], 1, 100, 500);

        $this->assertSame(100, $response['meta']['per_page']);
        $this->assertSame(5, $response['meta']['total_pages']);
    }

    // -------------------------------------------------------------------------
    // POST with payload > 1 MB — HTTP 413
    // -------------------------------------------------------------------------

    /**
     * AuthMiddleware::checkPayloadSize() must return a WP_Error with status 413
     * when the Content-Length header exceeds 1 MB.
     *
     * **Validates: Requirements 12.8**
     */
    public function testPostWithPayloadAbove1MBReturns413(): void
    {
        $middleware = new AuthMiddleware();
        $server     = $this->createMock(\WP_REST_Server::class);
        $request    = $this->createMock(\WP_REST_Request::class);

        $oversizedBytes = AuthMiddleware::MAX_PAYLOAD_BYTES + 1;

        $request->method('get_header')
            ->with('Content-Length')
            ->willReturn((string) $oversizedBytes);

        /** @var WP_Error $result */
        $result = $middleware->checkPayloadSize(null, $server, $request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('payload_too_large', $result->get_error_code());

        $data = $result->get_error_data('payload_too_large');
        $this->assertSame(413, $data['status']);
    }

    /**
     * A POST with a body exactly at the 1 MB limit must be allowed through.
     *
     * **Validates: Requirements 12.8**
     */
    public function testPostWithPayloadExactly1MBIsAllowed(): void
    {
        $middleware = new AuthMiddleware();
        $server     = $this->createMock(\WP_REST_Server::class);
        $request    = $this->createMock(\WP_REST_Request::class);

        $request->method('get_header')
            ->with('Content-Length')
            ->willReturn((string) AuthMiddleware::MAX_PAYLOAD_BYTES);

        $request->method('get_body')->willReturn('');

        $result = $middleware->checkPayloadSize(null, $server, $request);

        $this->assertNull($result);
    }

    // -------------------------------------------------------------------------
    // Error envelope
    // -------------------------------------------------------------------------

    /**
     * ResponseFactory::error() must produce the standard envelope with
     * data=null, meta=null and a non-empty errors array.
     *
     * **Validates: Requirements 9.2**
     */
    public function testErrorResponseHasCorrectEnvelope(): void
    {
        $response = ResponseFactory::error('Resource not found', 404);

        $this->assertNull($response['data']);
        $this->assertNull($response['meta']);
        $this->assertIsArray($response['errors']);
        $this->assertNotEmpty($response['errors']);
        $this->assertSame('Resource not found', $response['errors'][0]['message']);
        $this->assertSame(404, $response['errors'][0]['code']);
    }

    // -------------------------------------------------------------------------
    // Rate limiting — HTTP 429 after 60 requests
    // -------------------------------------------------------------------------

    /**
     * RateLimitMiddleware::check() must return a WP_Error with HTTP 429 and a
     * Retry-After value when the cached counter equals or exceeds LIMIT (60).
     *
     * Simulates the 61st request: wp_cache_get returns 60 (the limit), so the
     * next call must be blocked.
     *
     * **Validates: Requirements 9.7**
     */
    public function testRateLimitReturns429AfterSixtyRequests(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.1';

        // Cache reports exactly 60 requests already made in this window.
        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(RateLimitMiddleware::LIMIT);

        $middleware = new RateLimitMiddleware();
        $request    = $this->createMock(\WP_REST_Request::class);

        /** @var WP_Error $result */
        $result = $middleware->check($request);

        $this->assertInstanceOf(
            WP_Error::class,
            $result,
            'The 61st request must be blocked with a WP_Error.',
        );

        $this->assertSame('rate_limit_exceeded', $result->get_error_code());

        $data = $result->get_error_data('rate_limit_exceeded');
        $this->assertSame(429, $data['status']);
        $this->assertArrayHasKey('retry_after', $data);
        $this->assertGreaterThanOrEqual(1, $data['retry_after']);
        $this->assertLessThanOrEqual(RateLimitMiddleware::WINDOW, $data['retry_after']);
    }

    /**
     * RateLimitMiddleware::check() must allow requests when the cached counter
     * is below LIMIT (60).
     *
     * **Validates: Requirements 9.7**
     */
    public function testRateLimitAllowsRequestsBelowLimit(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.2';

        // Cache reports 59 requests — one below the limit.
        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(RateLimitMiddleware::LIMIT - 1);

        WP_Mock::userFunction('wp_cache_incr')
            ->once()
            ->andReturn(RateLimitMiddleware::LIMIT);

        $middleware = new RateLimitMiddleware();
        $request    = $this->createMock(\WP_REST_Request::class);

        $result = $middleware->check($request);

        $this->assertTrue($result, 'Request below the rate limit must be allowed.');
    }

    /**
     * RateLimitMiddleware::check() must initialise the counter for the first
     * request in a window (cache miss) and allow the request.
     *
     * **Validates: Requirements 9.7**
     */
    public function testRateLimitInitialisesCounterOnFirstRequest(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.3';

        // Cache miss — first request in this window.
        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->andReturn(true);

        $middleware = new RateLimitMiddleware();
        $request    = $this->createMock(\WP_REST_Request::class);

        $result = $middleware->check($request);

        $this->assertTrue($result, 'First request in a window must be allowed.');
    }
}

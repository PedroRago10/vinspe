<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\API;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\API\Middleware\AuthMiddleware;
use WP_Error;
use WP_Mock;

/**
 * Property-based tests for CSRF protection on write endpoints.
 *
 * **Validates: Requirements 12.2**
 *
 * Property 22: Protecao CSRF em Endpoints de Escrita
 *   - For any write endpoint (POST/PUT/PATCH/DELETE), a request that supplies
 *     an X-WP-Nonce header with an invalid nonce must be rejected with HTTP 403.
 *   - A request without any X-WP-Nonce header must be rejected with HTTP 403.
 *   - Read methods (GET, HEAD, OPTIONS) must never trigger nonce verification.
 */
final class CsrfProtectionPropertyTest extends TestCase
{
    use TestTrait;

    private AuthMiddleware $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        WP_Mock::setUp();
        $this->middleware = new AuthMiddleware();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // Property 22a — any write method with an invalid nonce returns HTTP 403
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.2**
     *
     * For any write HTTP method (POST, PUT, PATCH, DELETE) and any non-empty
     * nonce string that wp_verify_nonce() rejects, verifyNonce() must return
     * a WP_Error with HTTP status 403.
     *
     * This property holds for any combination of write method and invalid nonce.
     */
    public function testAnyWriteMethodWithInvalidNonceReturns403(): void
    {
        $writeMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];

        $this
            ->limitTo(50)
            ->forAll(
                // Pick a write method by index.
                Generator\choose(0, count($writeMethods) - 1),
                // Generate a non-empty nonce string (1–64 chars).
                Generator\bind(
                    Generator\choose(1, 64),
                    function (int $len) {
                        return Generator\constant(substr(
                            str_repeat('abcdefghijklmnopqrstuvwxyz0123456789', 2),
                            0,
                            $len,
                        ));
                    },
                ),
            )
            ->then(function (int $methodIndex, string $invalidNonce) use ($writeMethods): void {
                $method = $writeMethods[$methodIndex];

                $server  = $this->createMock(\WP_REST_Server::class);
                $request = $this->createMock(\WP_REST_Request::class);

                $request->method('get_method')->willReturn($method);
                $request->method('get_header')
                    ->with('X-WP-Nonce')
                    ->willReturn($invalidNonce);

                // wp_verify_nonce returns false for invalid nonces.
                WP_Mock::userFunction('wp_verify_nonce')
                    ->once()
                    ->with($invalidNonce, 'wp_rest')
                    ->andReturn(false);

                $result = $this->middleware->verifyNonce(null, $server, $request);

                $this->assertInstanceOf(
                    WP_Error::class,
                    $result,
                    "Expected WP_Error for {$method} with invalid nonce '{$invalidNonce}'.",
                );

                /** @var WP_Error $result */
                $data = $result->get_error_data('invalid_nonce');
                $this->assertSame(
                    403,
                    $data['status'],
                    "Expected HTTP 403 for {$method} with invalid nonce.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 22b — any write method without a nonce passes through
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.2**
     *
     * For any write HTTP method, when no X-WP-Nonce header is present (null
     * or empty string), verifyNonce() must reject the request with HTTP 403.
     */
    public function testAnyWriteMethodWithoutNonceReturns403(): void
    {
        $writeMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];

        $this
            ->limitTo(40)
            ->forAll(
                Generator\choose(0, count($writeMethods) - 1),
                // null (0) or empty string (1)
                Generator\choose(0, 1),
            )
            ->then(function (int $methodIndex, int $nonceVariant) use ($writeMethods): void {
                $method = $writeMethods[$methodIndex];
                $nonce  = $nonceVariant === 0 ? null : '';

                $server  = $this->createMock(\WP_REST_Server::class);
                $request = $this->createMock(\WP_REST_Request::class);

                $request->method('get_method')->willReturn($method);
                $request->method('get_header')
                    ->with('X-WP-Nonce')
                    ->willReturn($nonce);

                // wp_verify_nonce must NOT be called when no nonce is provided.
                WP_Mock::userFunction('wp_verify_nonce')->never();

                $result = $this->middleware->verifyNonce(null, $server, $request);

                $this->assertInstanceOf(
                    WP_Error::class,
                    $result,
                    "Expected WP_Error for {$method} without nonce.",
                );

                /** @var WP_Error $result */
                $data = $result->get_error_data('missing_nonce');
                $this->assertSame(
                    403,
                    $data['status'],
                    "Expected HTTP 403 for {$method} without nonce.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 22c — read methods never trigger nonce verification
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.2**
     *
     * For any read HTTP method (GET, HEAD, OPTIONS), verifyNonce() must never
     * call wp_verify_nonce() and must return the original $result unchanged,
     * regardless of whether an X-WP-Nonce header is present.
     */
    public function testReadMethodsNeverTriggerNonceVerification(): void
    {
        $readMethods = ['GET', 'HEAD', 'OPTIONS'];

        $this
            ->limitTo(30)
            ->forAll(
                Generator\choose(0, count($readMethods) - 1),
            )
            ->then(function (int $methodIndex) use ($readMethods): void {
                $method = $readMethods[$methodIndex];

                $server  = $this->createMock(\WP_REST_Server::class);
                $request = $this->createMock(\WP_REST_Request::class);

                $request->method('get_method')->willReturn($method);

                // wp_verify_nonce must NEVER be called for read methods.
                WP_Mock::userFunction('wp_verify_nonce')->never();

                $result = $this->middleware->verifyNonce(null, $server, $request);

                $this->assertNull(
                    $result,
                    "Expected null (pass-through) for read method {$method}.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 22d — any write method with a valid nonce passes through
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 12.2**
     *
     * For any write HTTP method and any nonce that wp_verify_nonce() accepts
     * (returns 1 or 2), verifyNonce() must return the original $result
     * unchanged (null), allowing the request to proceed.
     */
    public function testAnyWriteMethodWithValidNoncePassesThrough(): void
    {
        $writeMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];

        $this
            ->limitTo(40)
            ->forAll(
                Generator\choose(0, count($writeMethods) - 1),
                // wp_verify_nonce returns 1 (fresh) or 2 (12-24h old).
                Generator\choose(1, 2),
                // Generate a non-empty nonce string.
                Generator\bind(
                    Generator\choose(1, 32),
                    function (int $len) {
                        return Generator\constant(substr(
                            str_repeat('abcdefghijklmnopqrstuvwxyz0123456789', 2),
                            0,
                            $len,
                        ));
                    },
                ),
            )
            ->then(function (int $methodIndex, int $verifyResult, string $validNonce) use ($writeMethods): void {
                $method = $writeMethods[$methodIndex];

                $server  = $this->createMock(\WP_REST_Server::class);
                $request = $this->createMock(\WP_REST_Request::class);

                $request->method('get_method')->willReturn($method);
                $request->method('get_header')
                    ->with('X-WP-Nonce')
                    ->willReturn($validNonce);

                WP_Mock::userFunction('wp_verify_nonce')
                    ->once()
                    ->with($validNonce, 'wp_rest')
                    ->andReturn($verifyResult);

                $result = $this->middleware->verifyNonce(null, $server, $request);

                $this->assertNull(
                    $result,
                    "Expected null (pass-through) for {$method} with valid nonce (verify={$verifyResult}).",
                );
            });
    }
}

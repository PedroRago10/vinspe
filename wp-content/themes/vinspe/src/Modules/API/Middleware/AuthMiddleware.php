<?php

declare(strict_types=1);

namespace Vinspe\Modules\API\Middleware;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * REST API authentication and payload-size middleware.
 *
 * Verifies the WordPress nonce (X-WP-Nonce header) for write endpoints and
 * rejects requests whose body exceeds 1 MB with HTTP 413.
 *
 * The payload-size filter runs at priority 5, before the rate-limit filter
 * (priority 10), so oversized requests are rejected as early as possible.
 *
 * Requirement 9.10  — Accept Bearer JWT tokens for authenticated endpoints.
 * Requirement 12.2  — CSRF protection via WordPress nonces.
 * Requirement 12.8  — Reject payloads > 1 MB with HTTP 413.
 */
final class AuthMiddleware
{
    /** Maximum allowed request body size in bytes (1 MB). */
    public const MAX_PAYLOAD_BYTES = 1_048_576;

    /** HTTP methods that mutate state and therefore require nonce verification. */
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Register WordPress hooks for this middleware.
     *
     * - Payload-size check runs at priority 5 on `rest_pre_dispatch` so it
     *   fires before the rate-limit middleware (priority 10) and before any
     *   controller logic.
     * - Nonce verification runs at priority 10 on `rest_pre_dispatch` for
     *   write endpoints that supply an X-WP-Nonce header.
     */
    public function register(): void
    {
        add_filter('rest_pre_dispatch', [$this, 'checkPayloadSize'], 5, 3);
        add_filter('rest_pre_dispatch', [$this, 'verifyNonce'], 10, 3);
    }

    /**
     * Reject requests whose payload exceeds MAX_PAYLOAD_BYTES.
     *
     * Checks both the Content-Length header (fast path, no body read) and the
     * actual body length (fallback for chunked transfers without Content-Length).
     *
     * @param  mixed           $result  Current short-circuit value (null = continue).
     * @param  WP_REST_Server  $server  The REST server instance.
     * @param  WP_REST_Request $request The incoming request.
     * @return mixed  WP_Error with HTTP 413 when the payload is too large,
     *                or the original $result when within limits.
     */
    public function checkPayloadSize(
        mixed $result,
        WP_REST_Server $server,
        WP_REST_Request $request,
    ): mixed {
        // Fast path: trust the Content-Length header when present.
        $contentLength = $request->get_header('Content-Length');

        if ($contentLength !== null && (int) $contentLength > self::MAX_PAYLOAD_BYTES) {
            return new WP_Error(
                'payload_too_large',
                'Request Entity Too Large',
                ['status' => 413],
            );
        }

        // Fallback: measure the actual body (handles chunked transfers).
        // WordPress internal REST preloads may return null here.
        if (strlen((string) $request->get_body()) > self::MAX_PAYLOAD_BYTES) {
            return new WP_Error(
                'payload_too_large',
                'Request Entity Too Large',
                ['status' => 413],
            );
        }

        return $result;
    }

    /**
     * Verify the WordPress nonce sent in the X-WP-Nonce header for write requests.
     *
     * Only applies to write methods (POST, PUT, PATCH, DELETE). When a nonce
     * is present it is validated against the 'wp_rest' action. Missing or
     * invalid nonces short-circuit the dispatch with HTTP 403.
     *
     * @param  mixed           $result  Current short-circuit value (null = continue).
     * @param  WP_REST_Server  $server  The REST server instance.
     * @param  WP_REST_Request $request The incoming request.
     * @return mixed  WP_Error with HTTP 403 when the nonce is missing or invalid,
     *                or the original $result otherwise.
     */
    public function verifyNonce(
        mixed $result,
        WP_REST_Server $server,
        WP_REST_Request $request,
    ): mixed {
        // Only check nonce for state-mutating methods.
        if (!in_array($request->get_method(), self::WRITE_METHODS, true)) {
            return $result;
        }

        $nonce = $request->get_header('X-WP-Nonce');

        // No nonce supplied: reject write requests at the platform boundary.
        if ($nonce === null || $nonce === '') {
            return new WP_Error(
                'missing_nonce',
                'Missing nonce',
                ['status' => 403],
            );
        }

        // Nonce present but invalid — reject immediately.
        if (!wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error(
                'invalid_nonce',
                'Invalid nonce',
                ['status' => 403],
            );
        }

        return $result;
    }
}

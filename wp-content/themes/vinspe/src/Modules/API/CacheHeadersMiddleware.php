<?php

declare(strict_types=1);

namespace Vinspe\Modules\API;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST API cache-headers middleware.
 *
 * Adds Cache-Control, ETag and Vary headers to GET responses for routes
 * under /mvp/v1/, enabling CDN and client-side caching.
 *
 * For non-GET requests or authenticated requests, sets Cache-Control: no-store
 * to prevent caching of user-specific or mutating responses.
 *
 * For deprecated API versions (e.g. /mvp/v1/ once /mvp/v2/ is live), injects
 * Deprecation, Sunset and Link headers so clients can migrate gracefully.
 *
 * Requirement 9.9  — Include Cache-Control and ETag headers on read responses.
 * Requirement 9.11 — Version breaking changes; keep old versions for ≥ 6 months.
 */
final class CacheHeadersMiddleware
{
    /** Route namespace prefix that qualifies for cache headers. */
    private const CACHEABLE_NAMESPACE = '/mvp/v1/';

    /** Cache-Control directive for public CDN-cacheable responses. */
    private const CACHE_CONTROL_PUBLIC = 'public, max-age=300, s-maxage=600';

    /** Cache-Control directive for non-cacheable responses. */
    private const CACHE_CONTROL_PRIVATE = 'no-store';

    /**
     * Deprecated API namespaces mapped to their deprecation metadata.
     *
     * Each entry describes a namespace that is still served but has a successor.
     * The 'sunset' value must be an RFC 7231 HTTP-date at least 6 months after
     * the successor version was released (Requirement 9.11).
     *
     * Format:
     *   '<namespace_prefix>' => [
     *       'sunset'    => '<RFC 7231 date>',
     *       'successor' => '<successor route prefix>',
     *   ]
     *
     * Example (uncomment when /mvp/v2/ is released):
     *   '/mvp/v1/' => [
     *       'sunset'    => 'Sat, 01 Jan 2026 00:00:00 GMT',
     *       'successor' => '/wp-json/mvp/v2/',
     *   ],
     *
     * @var array<string, array{sunset: string, successor: string}>
     */
    private const DEPRECATED_NAMESPACES = [
        // '/mvp/v1/' => [
        //     'sunset'    => 'Sat, 01 Jan 2026 00:00:00 GMT',
        //     'successor' => '/wp-json/mvp/v2/',
        // ],
    ];

    /**
     * Register WordPress hooks for this middleware.
     *
     * Hooks into `rest_post_dispatch` at priority 10 so cache headers are
     * applied after the response is fully built but before it is sent.
     */
    public function register(): void
    {
        add_filter('rest_post_dispatch', [$this, 'addCacheHeaders'], 10, 3);
    }

    /**
     * Add cache-related headers to qualifying REST responses.
     *
     * For GET requests to /mvp/v1/* routes from unauthenticated clients:
     *   - Cache-Control: public, max-age=300, s-maxage=600
     *   - ETag: MD5 hash of the serialised response body
     *   - Vary: Accept, Accept-Language
     *
     * For non-GET requests or authenticated requests:
     *   - Cache-Control: no-store
     *
     * For routes under a deprecated namespace:
     *   - Deprecation: true
     *   - Sunset: <RFC 7231 date>
     *   - Link: <successor>; rel="successor-version"
     *
     * @param WP_REST_Response $response The outgoing REST response.
     * @param WP_REST_Server   $server   The REST server instance.
     * @param WP_REST_Request  $request  The original request.
     * @return WP_REST_Response The (possibly modified) response.
     */
    public function addCacheHeaders(
        WP_REST_Response $response,
        WP_REST_Server $server,
        WP_REST_Request $request,
    ): WP_REST_Response {
        $route = $request->get_route();

        // Apply versioning headers for deprecated namespaces regardless of method.
        $this->addVersioningHeaders($response, $route);

        // Only apply cache headers to routes under the /mvp/v1/ namespace.
        if (!str_contains($route, self::CACHEABLE_NAMESPACE)) {
            return $response;
        }

        if (str_contains($route, '/likes')) {
            $response->header('Cache-Control', self::CACHE_CONTROL_PRIVATE);
            return $response;
        }

        // Non-GET requests must not be cached.
        if ($request->get_method() !== 'GET') {
            $response->header('Cache-Control', self::CACHE_CONTROL_PRIVATE);
            return $response;
        }

        // Authenticated requests carry user-specific data — must not be cached publicly.
        if (is_user_logged_in()) {
            $response->header('Cache-Control', self::CACHE_CONTROL_PRIVATE);
            return $response;
        }

        // Public GET request: safe to cache in CDN and client.
        $etag = md5((string) wp_json_encode($response->get_data()));

        $response->header('Cache-Control', self::CACHE_CONTROL_PUBLIC);
        $response->header('ETag', '"' . $etag . '"');
        $response->header('Vary', 'Accept, Accept-Language');

        return $response;
    }

    /**
     * Inject deprecation lifecycle headers when the requested route belongs to
     * a namespace that has been superseded by a newer API version.
     *
     * Headers added (RFC 8594 / IETF draft-ietf-httpapi-deprecation-header):
     *   - Deprecation: true
     *   - Sunset: <RFC 7231 HTTP-date>
     *   - Link: <successor>; rel="successor-version"
     *
     * @param WP_REST_Response $response The response to annotate.
     * @param string           $route    The matched route path.
     */
    private function addVersioningHeaders(WP_REST_Response $response, string $route): void
    {
        foreach (self::DEPRECATED_NAMESPACES as $namespace => $meta) {
            if (!str_contains($route, $namespace)) {
                continue;
            }

            $response->header('Deprecation', 'true');
            $response->header('Sunset', $meta['sunset']);
            $response->header('Link', '<' . $meta['successor'] . '>; rel="successor-version"');

            // Only the first matching namespace applies.
            break;
        }
    }
}

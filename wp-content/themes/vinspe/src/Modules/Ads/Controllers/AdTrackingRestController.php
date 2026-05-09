<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Ads\Services\ImpressionService;

/**
 * REST controller for ad tracking endpoints.
 *
 * Registers two public (no authentication required) POST endpoints:
 *   POST /wp-json/mvp/v1/ads/impression — record an ad impression
 *   POST /wp-json/mvp/v1/ads/click      — record an ad click
 *
 * Both endpoints are intentionally unauthenticated so that anonymous
 * visitors can trigger tracking without a WordPress session.
 *
 * Requirements:
 *   8.5 — Register each ad impression in mv_ad_impressions with creative_id,
 *          user_id (null for anonymous), session_id, timestamp and page URL.
 *   8.6 — Register each ad click in mv_ad_clicks with creative_id, user_id
 *          (null for anonymous), session_id, timestamp and destination URL.
 *   13.1 — Module has its own controller class.
 *   13.4 — REST routes are registered in controller/bootstrap classes.
 */
final class AdTrackingRestController
{
    private const NAMESPACE = 'mvp/v1';

    /** Maximum length accepted for session_id to prevent oversized payloads. */
    private const SESSION_ID_MAX_LENGTH = 64;

    /** Maximum length accepted for URL fields. */
    private const URL_MAX_LENGTH = 2048;

    public function __construct(
        private readonly ImpressionService $impressionService,
    ) {}

    /**
     * Register REST routes for ad tracking.
     *
     * Must be called inside a `rest_api_init` hook.
     *
     * Requirements 8.5, 8.6 — Expose impression and click tracking endpoints.
     */
    public function registerRoutes(): void
    {
        // POST /mvp/v1/ads/impression
        register_rest_route(
            self::NAMESPACE,
            '/ads/impression',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'recordImpression'],
                'permission_callback' => '__return_true',
                'args'                => $this->impressionArgs(),
            ],
        );

        // POST /mvp/v1/ads/click
        register_rest_route(
            self::NAMESPACE,
            '/ads/click',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'recordClick'],
                'permission_callback' => '__return_true',
                'args'                => $this->clickArgs(),
            ],
        );
    }

    /**
     * Alias kept for consistency with other controllers that use register().
     */
    public function register(): void
    {
        $this->registerRoutes();
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * POST /mvp/v1/ads/impression
     *
     * Records an ad impression for the given creative.
     *
     * Body params:
     *   creative_id (int)    — ID of the creative that was displayed.
     *   session_id  (string) — Browser/session identifier (max 64 chars).
     *   page_url    (string) — URL of the page where the impression occurred.
     *
     * Requirement 8.5 — Register each impression with all required fields.
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function recordImpression(\WP_REST_Request $request): \WP_REST_Response
    {
        $creativeId = (int) $request->get_param('creative_id');
        $sessionId  = (string) $request->get_param('session_id');
        $pageUrl    = (string) $request->get_param('page_url');
        $userId     = get_current_user_id() ?: null;

        $this->impressionService->recordImpression(
            $creativeId,
            $userId,
            $sessionId,
            $pageUrl,
        );

        return new \WP_REST_Response(ResponseFactory::success(['recorded' => true]), 200);
    }

    /**
     * POST /mvp/v1/ads/click
     *
     * Records an ad click for the given creative.
     *
     * Body params:
     *   creative_id     (int)    — ID of the creative that was clicked.
     *   session_id      (string) — Browser/session identifier (max 64 chars).
     *   destination_url (string) — URL the user was redirected to after clicking.
     *
     * Requirement 8.6 — Register each click with all required fields.
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function recordClick(\WP_REST_Request $request): \WP_REST_Response
    {
        $creativeId     = (int) $request->get_param('creative_id');
        $sessionId      = (string) $request->get_param('session_id');
        $destinationUrl = (string) $request->get_param('destination_url');
        $userId         = get_current_user_id() ?: null;

        $this->impressionService->recordClick(
            $creativeId,
            $userId,
            $sessionId,
            $destinationUrl,
        );

        return new \WP_REST_Response(ResponseFactory::success(['recorded' => true]), 200);
    }

    // -------------------------------------------------------------------------
    // Argument schemas
    // -------------------------------------------------------------------------

    /**
     * Argument schema for the impression endpoint.
     *
     * @return array<string, array<string, mixed>>
     */
    private function impressionArgs(): array
    {
        return [
            'creative_id' => [
                'required'          => true,
                'type'              => 'integer',
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'ID of the ad creative that was displayed.',
            ],
            'session_id' => [
                'required'          => true,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => is_string($v)
                    && strlen($v) > 0
                    && strlen($v) <= self::SESSION_ID_MAX_LENGTH,
                'sanitize_callback' => static fn ($v) => sanitize_text_field((string) $v),
                'description'       => 'Browser/session identifier (max 64 characters).',
            ],
            'page_url' => [
                'required'          => true,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => is_string($v)
                    && strlen($v) > 0
                    && strlen($v) <= self::URL_MAX_LENGTH,
                'sanitize_callback' => static fn ($v) => esc_url_raw((string) $v),
                'description'       => 'URL of the page where the impression occurred.',
            ],
        ];
    }

    /**
     * Argument schema for the click endpoint.
     *
     * @return array<string, array<string, mixed>>
     */
    private function clickArgs(): array
    {
        return [
            'creative_id' => [
                'required'          => true,
                'type'              => 'integer',
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'ID of the ad creative that was clicked.',
            ],
            'session_id' => [
                'required'          => true,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => is_string($v)
                    && strlen($v) > 0
                    && strlen($v) <= self::SESSION_ID_MAX_LENGTH,
                'sanitize_callback' => static fn ($v) => sanitize_text_field((string) $v),
                'description'       => 'Browser/session identifier (max 64 characters).',
            ],
            'destination_url' => [
                'required'          => true,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => is_string($v)
                    && strlen($v) > 0
                    && strlen($v) <= self::URL_MAX_LENGTH,
                'sanitize_callback' => static fn ($v) => esc_url_raw((string) $v),
                'description'       => 'URL the user was redirected to after clicking.',
            ],
        ];
    }
}

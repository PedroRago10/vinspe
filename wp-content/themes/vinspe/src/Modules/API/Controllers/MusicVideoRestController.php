<?php

declare(strict_types=1);

namespace Vinspe\Modules\API\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Content\Models\ListingCriteria;
use Vinspe\Modules\Content\Services\MusicVideoService;

/**
 * REST controller for public music-video listing and detail endpoints.
 *
 * Registers routes under the /wp-json/mvp/v1/ namespace and delegates
 * business logic to MusicVideoService.
 *
 * Requirements:
 *   9.1 — Endpoints under /wp-json/mvp/v1/ for all public entities.
 *   9.2 — Consistent JSON envelope: data, meta, errors.
 *   9.3 — Pagination params page / per_page (max 100).
 *   9.4 — Filtering by genre, country, artist, year, min_rating.
 *   9.5 — Ordering by release date, avg_rating, rating_count, title.
 *   9.6 — HTTP 404 with JSON body for missing resources.
 */
final class MusicVideoRestController
{
    private const NAMESPACE = 'mvp/v1';
    private const MAX_PER_PAGE = 100;
    private const DEFAULT_PER_PAGE = 20;

    public function __construct(
        private readonly MusicVideoService $mvService,
        private readonly ResponseFactory   $responseFactory,
    ) {}

    // -------------------------------------------------------------------------
    // Route registration
    // -------------------------------------------------------------------------

    /**
     * Register all REST routes for this controller.
     *
     * Must be called inside a `rest_api_init` hook.
     *
     * Requirement 9.1 — Endpoints under /wp-json/mvp/v1/.
     */
    public function registerRoutes(): void
    {
        // Music Videos — listing
        register_rest_route(
            self::NAMESPACE,
            '/music-videos',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listMusicVideos'],
                'permission_callback' => '__return_true',
                'args'                => $this->musicVideoListArgs(),
            ],
        );

        // Music Videos — single resource
        register_rest_route(
            self::NAMESPACE,
            '/music-videos/(?P<id>\d+)',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'getMusicVideo'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'id' => [
                        'required'          => true,
                        'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                        'sanitize_callback' => 'absint',
                        'description'       => 'Music video ID.',
                    ],
                ],
            ],
        );
    }

    /**
     * Alias kept for backwards compatibility with Bootstrap::boot().
     *
     * @deprecated Use registerRoutes() instead.
     */
    public function register(): void
    {
        $this->registerRoutes();
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * GET /mvp/v1/music-videos
     *
     * Returns a paginated, filterable list of published music videos.
     *
     * Requirements: 9.3, 9.4, 9.5
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function listMusicVideos(\WP_REST_Request $request): \WP_REST_Response
    {
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $criteria = new ListingCriteria(
            genreId:     $request->get_param('genre_id') !== null
                             ? (int) $request->get_param('genre_id')
                             : null,
            countryCode: $request->get_param('country_code') !== null
                             ? sanitize_text_field((string) $request->get_param('country_code'))
                             : null,
            artistId:    $request->get_param('artist_id') !== null
                             ? (int) $request->get_param('artist_id')
                             : null,
            year:        $request->get_param('year') !== null
                             ? (int) $request->get_param('year')
                             : null,
            minRating:   $request->get_param('min_rating') !== null
                             ? (float) $request->get_param('min_rating')
                             : null,
            orderBy:     $request->get_param('order_by') !== null
                             ? sanitize_key((string) $request->get_param('order_by'))
                             : 'created_at',
            orderDir:    $request->get_param('order_dir') !== null
                             ? sanitize_text_field((string) $request->get_param('order_dir'))
                             : 'DESC',
            page:        $page,
            perPage:     $perPage,
            // favorited_by_me=1 filters to current user's favorites
            favoritedByUser: $request->get_param('favorited_by_me')
                             ? get_current_user_id() ?: null
                             : null,
        );

        $result = $this->mvService->getListings($criteria);

        $body = ResponseFactory::paginated(
            $result->getItems(),
            $result->getPage(),
            $result->getPerPage(),
            $result->getTotal(),
        );

        return new \WP_REST_Response($body, 200);
    }

    /**
     * GET /mvp/v1/music-videos/{id}
     *
     * Returns a single music video by its numeric ID.
     * Returns HTTP 404 with a JSON error body when not found.
     *
     * Requirement 9.6 — HTTP 404 with JSON body for missing resources.
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function getMusicVideo(\WP_REST_Request $request): \WP_REST_Response
    {
        $id  = (int) $request->get_param('id');
        $row = $this->mvService->getById($id);

        if ($row === null) {
            $body = ResponseFactory::error(
                [['message' => 'Music video not found.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        $body = ResponseFactory::success($row);

        return new \WP_REST_Response($body, 200);
    }

    // -------------------------------------------------------------------------
    // Argument schemas
    // -------------------------------------------------------------------------

    /**
     * Return the argument schema for the music-video listing endpoint.
     *
     * Requirements: 9.3, 9.4, 9.5
     *
     * @return array<string, array<string, mixed>>
     */
    private function musicVideoListArgs(): array
    {
        return array_merge(
            $this->paginationArgs(),
            [
                'genre_id' => [
                    'required'          => false,
                    'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Filter by WordPress genre term ID.',
                ],
                'country_code' => [
                    'required'          => false,
                    'validate_callback' => static fn ($v) => (bool) preg_match('/^[A-Za-z]{2}$/', (string) $v),
                    'sanitize_callback' => static fn ($v) => strtoupper(sanitize_text_field((string) $v)),
                    'description'       => 'Filter by ISO 3166-1 alpha-2 country code.',
                ],
                'artist_id' => [
                    'required'          => false,
                    'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Filter by artist post ID.',
                ],
                'year' => [
                    'required'          => false,
                    'validate_callback' => static fn ($v) => is_numeric($v)
                        && (int) $v >= 1900
                        && (int) $v <= 2100,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Filter by release year.',
                ],
                'min_rating' => [
                    'required'          => false,
                    'validate_callback' => static fn ($v) => is_numeric($v)
                        && (float) $v >= 0.0
                        && (float) $v <= 10.0,
                    'sanitize_callback' => static fn ($v) => round((float) $v, 1),
                    'description'       => 'Minimum average rating (0.0–10.0).',
                ],
                'order_by' => [
                    'required'          => false,
                    'default'           => 'created_at',
                    'validate_callback' => static fn ($v) => in_array(
                        $v,
                        ['created_at', 'avg_rating', 'rating_count', 'release_year', 'title_pt_br', 'title_en_us'],
                        true,
                    ),
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Column to sort by.',
                ],
                'order_dir' => [
                    'required'          => false,
                    'default'           => 'DESC',
                    'validate_callback' => static fn ($v) => in_array(
                        strtoupper((string) $v),
                        ['ASC', 'DESC'],
                        true,
                    ),
                    'sanitize_callback' => static fn ($v) => strtoupper(sanitize_text_field((string) $v)),
                    'description'       => 'Sort direction: ASC or DESC.',
                ],
                'favorited_by_me' => [
                    'required'          => false,
                    'default'           => false,
                    'validate_callback' => static fn ($v) => in_array($v, [true, false, '0', '1', 0, 1], true),
                    'sanitize_callback' => 'rest_sanitize_boolean',
                    'description'       => 'When true, filters to videos favorited by the authenticated user.',
                ],
            ],
        );
    }

    /**
     * Return the common pagination argument schema.
     *
     * Requirement 9.3 — page and per_page params with max 100.
     *
     * @return array<string, array<string, mixed>>
     */
    private function paginationArgs(): array
    {
        return [
            'page' => [
                'required'          => false,
                'default'           => 1,
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v >= 1,
                'sanitize_callback' => 'absint',
                'description'       => 'Page number (1-based).',
            ],
            'per_page' => [
                'required'          => false,
                'default'           => self::DEFAULT_PER_PAGE,
                'validate_callback' => static fn ($v) => is_numeric($v)
                    && (int) $v >= 1
                    && (int) $v <= self::MAX_PER_PAGE,
                'sanitize_callback' => 'absint',
                'description'       => 'Items per page (1–100).',
            ],
        ];
    }
}

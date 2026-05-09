<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Reviews\Models\ReviewInput;
use Vinspe\Modules\Reviews\Services\ReviewService;
use Vinspe\Support\ValidationException;

/**
 * REST controller for review submission and retrieval endpoints.
 *
 * Registers routes under the /wp-json/mvp/v1/ namespace and delegates
 * business logic to ReviewService.
 *
 * Requirements:
 *   3.1  — Accept rating 0.0–10.0 with one decimal place.
 *   3.4  — Reject duplicate review (same user + music video) with 409.
 *   3.9  — Reject invalid rating with 422 and field identification.
 *   9.1  — Endpoints under /wp-json/mvp/v1/.
 *   9.2  — Consistent JSON envelope: data, meta, errors.
 *   9.3  — Pagination params page / per_page (max 100).
 *   12.2 — CSRF protection via is_user_logged_in() for write endpoints.
 */
final class ReviewRestController
{
    private const NAMESPACE       = 'mvp/v1';
    private const MAX_PER_PAGE    = 100;
    private const DEFAULT_PER_PAGE = 20;

    public function __construct(
        private readonly ReviewService  $reviewService,
        private readonly ResponseFactory $responseFactory,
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
        $idArg = [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'Music video ID.',
            ],
        ];

        // GET /mvp/v1/music-videos/{id}/reviews — public
        register_rest_route(
            self::NAMESPACE,
            '/music-videos/(?P<id>\d+)/reviews',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'getReviews'],
                    'permission_callback' => '__return_true',
                    'args'                => array_merge($idArg, $this->paginationArgs()),
                ],
                // POST /mvp/v1/music-videos/{id}/reviews — authenticated
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'submitReview'],
                    'permission_callback' => [$this, 'requireLoggedIn'],
                    'args'                => array_merge($idArg, $this->submitArgs()),
                ],
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/reviews/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'updateReview'],
                    'permission_callback' => [$this, 'requireLoggedIn'],
                    'args'                => array_merge($this->reviewIdArg(), $this->updateArgs()),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'deleteReview'],
                    'permission_callback' => [$this, 'requireLoggedIn'],
                    'args'                => $this->reviewIdArg(),
                ],
            ],
        );
    }

    /**
     * Alias kept for consistency with Bootstrap::boot() convention.
     */
    public function register(): void
    {
        $this->registerRoutes();
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    /**
     * Require the current user to be logged in.
     *
     * Requirement 12.2 — CSRF / authentication check for write endpoints.
     *
     * @return bool|\WP_Error
     */
    public function requireLoggedIn(): bool|\WP_Error
    {
        if (is_user_logged_in()) {
            return true;
        }

        return new \WP_Error(
            'rest_forbidden',
            __('You must be logged in to submit a review.', 'vinspe'),
            ['status' => 401],
        );
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * POST /mvp/v1/music-videos/{id}/reviews
     *
     * Submits a new review for the given music video.
     *
     * HTTP 201 — review created successfully.
     * HTTP 409 — user already reviewed this music video (duplicate).
     * HTTP 422 — rating or sub-rating failed validation.
     *
     * Requirements: 3.1, 3.4, 3.9, 9.1, 9.2, 12.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function submitReview(\WP_REST_Request $request): \WP_REST_Response
    {
        $musicVideoId = (int) $request->get_param('id');
        $userId       = get_current_user_id();

        $input = $this->buildInput($request, $musicVideoId);

        try {
            $dto  = $this->reviewService->submit($input, $userId);
            $body = ResponseFactory::success($dto);

            return new \WP_REST_Response($body, 201);

        } catch (ValidationException $e) {
            // Requirement 3.4 — duplicate review identified by field 'review'.
            if ($e->hasError('review')) {
                $errors = $this->buildErrorList($e);
                $body   = ResponseFactory::error($errors);

                return new \WP_REST_Response($body, 409);
            }

            // Requirement 3.9 — invalid rating or sub-rating → 422.
            $errors = $this->buildErrorList($e);
            $body   = ResponseFactory::error($errors);

            return new \WP_REST_Response($body, 422);
        }
    }

    /**
     * PUT /mvp/v1/reviews/{id}
     *
     * Updates an existing review owned by the current user.
     *
     * Requirements: 3.5, 3.6, 3.8, 9.1, 9.2, 12.2
     */
    public function updateReview(\WP_REST_Request $request): \WP_REST_Response
    {
        $reviewId     = (int) $request->get_param('id');
        $musicVideoId = (int) ($request->get_param('music_video_id') ?? 0);
        $userId       = get_current_user_id();
        $input        = $this->buildInput($request, $musicVideoId);

        try {
            $dto = $this->reviewService->update($reviewId, $input, $userId);

            return new \WP_REST_Response(ResponseFactory::success($dto), 200);
        } catch (ValidationException $e) {
            return new \WP_REST_Response(ResponseFactory::error($this->buildErrorList($e)), 403);
        } catch (\RuntimeException $e) {
            return new \WP_REST_Response(
                ResponseFactory::error([[
                    'message' => $e->getMessage(),
                    'code'    => 'review_update_failed',
                ]]),
                404,
            );
        }
    }

    /**
     * DELETE /mvp/v1/reviews/{id}
     *
     * Deletes an existing review owned by the current user.
     *
     * Requirements: 3.5, 3.6, 9.1, 9.2, 12.2
     */
    public function deleteReview(\WP_REST_Request $request): \WP_REST_Response
    {
        $reviewId = (int) $request->get_param('id');
        $userId   = get_current_user_id();

        try {
            $this->reviewService->delete($reviewId, $userId);

            return new \WP_REST_Response(ResponseFactory::success(['deleted' => true]), 200);
        } catch (ValidationException $e) {
            return new \WP_REST_Response(ResponseFactory::error($this->buildErrorList($e)), 403);
        } catch (\RuntimeException $e) {
            return new \WP_REST_Response(
                ResponseFactory::error([[
                    'message' => $e->getMessage(),
                    'code'    => 'review_delete_failed',
                ]]),
                404,
            );
        }
    }

    /**
     * GET /mvp/v1/music-videos/{id}/reviews
     *
     * Returns a paginated list of published reviews for the given music video.
     *
     * Requirements: 9.1, 9.2, 9.3
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function getReviews(\WP_REST_Request $request): \WP_REST_Response
    {
        $musicVideoId = (int) $request->get_param('id');
        $page         = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage      = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $result = $this->reviewService->getForMusicVideo($musicVideoId, $page, $perPage);

        $body = ResponseFactory::paginated(
            $result->getItems(),
            $result->getPage(),
            $result->getPerPage(),
            $result->getTotal(),
        );

        return new \WP_REST_Response($body, 200);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Parse and sanitise the sub_ratings parameter from the request body.
     *
     * Accepts an associative array of dimension → float value.
     * Non-numeric values are cast to float; non-array input returns [].
     *
     * @param mixed $raw Raw value from the request.
     *
     * @return array<string, float>
     */
    private function parseSubRatings(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $parsed = [];

        foreach ($raw as $key => $value) {
            $sanitisedKey = sanitize_key((string) $key);

            if ($sanitisedKey !== '' && is_numeric($value)) {
                $parsed[$sanitisedKey] = (float) $value;
            }
        }

        return $parsed;
    }

    /**
     * Build a ReviewInput from a REST request.
     */
    private function buildInput(\WP_REST_Request $request, int $musicVideoId): ReviewInput
    {
        $subRatings = $this->parseSubRatings($request->get_param('sub_ratings'));

        if ($subRatings === []) {
            $subRatings = $this->parseLegacySubRatings($request);
        }

        return new ReviewInput(
            musicVideoId: $musicVideoId,
            rating:       (float) $request->get_param('rating'),
            subRatings:   $subRatings,
            reviewText:   $request->get_param('review_text') !== null
                ? sanitize_textarea_field((string) $request->get_param('review_text'))
                : null,
        );
    }

    /**
     * Accept the flat rating_* payload used by earlier front-end builds.
     *
     * @return array<string, float>
     */
    private function parseLegacySubRatings(\WP_REST_Request $request): array
    {
        $map = [
            'direction'   => 'rating_direction',
            'photography' => 'rating_photography',
            'music'       => 'rating_music',
            'editing'     => 'rating_editing',
            'creativity'  => 'rating_creativity',
        ];

        $parsed = [];

        foreach ($map as $key => $param) {
            $value = $request->get_param($param);

            if ($value !== null && is_numeric($value)) {
                $parsed[$key] = (float) $value;
            }
        }

        return $parsed;
    }

    /**
     * Convert a ValidationException into the error list format expected by
     * ResponseFactory::error().
     *
     * @param ValidationException $e
     *
     * @return list<array{message: string, code: string, field: string}>
     */
    private function buildErrorList(ValidationException $e): array
    {
        $errors = [];

        foreach ($e->getErrors() as $field => $message) {
            $errors[] = [
                'message' => $message,
                'code'    => 'validation_error',
                'field'   => $field,
            ];
        }

        return $errors;
    }

    // -------------------------------------------------------------------------
    // Argument schemas
    // -------------------------------------------------------------------------

    /**
     * Return the argument schema for the review submission endpoint.
     *
     * @return array<string, array<string, mixed>>
     */
    private function submitArgs(): array
    {
        return [
            'rating' => [
                'required'          => true,
                'validate_callback' => static fn ($v) => is_numeric($v)
                    && (float) $v >= 0.0
                    && (float) $v <= 10.0,
                'sanitize_callback' => static fn ($v) => round((float) $v, 1),
                'description'       => 'Overall rating (0.0–10.0, one decimal place).',
            ],
            'sub_ratings' => [
                'required'          => false,
                'default'           => [],
                'validate_callback' => static fn ($v) => $v === null || is_array($v),
                'description'       => 'Optional sub-ratings map: direction, photography, music, editing, creativity (each 0.0–10.0).',
            ],
            'review_text' => [
                'required'          => false,
                'default'           => null,
                'validate_callback' => static fn ($v) => $v === null || is_string($v),
                'sanitize_callback' => static fn ($v) => $v !== null
                    ? sanitize_textarea_field((string) $v)
                    : null,
                'description'       => 'Optional free-text review body.',
            ],
        ];
    }

    /**
     * Return the argument schema for the review update endpoint.
     *
     * @return array<string, array<string, mixed>>
     */
    private function updateArgs(): array
    {
        return array_merge(
            [
                'music_video_id' => [
                    'required'          => false,
                    'validate_callback' => static fn ($v) => $v === null || (is_numeric($v) && (int) $v > 0),
                    'sanitize_callback' => 'absint',
                ],
            ],
            $this->submitArgs(),
        );
    }

    /**
     * Return the argument schema for review id route parameters.
     *
     * @return array<string, array<string, mixed>>
     */
    private function reviewIdArg(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'Review ID.',
            ],
        ];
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

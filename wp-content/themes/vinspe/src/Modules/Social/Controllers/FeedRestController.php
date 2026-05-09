<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Social\Repositories\ActivityRepository;
use Vinspe\Modules\Social\Services\FollowService;

/**
 * REST controller for social feed and follow/unfollow endpoints.
 *
 * Routes registered:
 *   GET    /mvp/v1/users/{id}/feed   — authenticated (owner or admin)
 *   POST   /mvp/v1/users/{id}/follow — authenticated
 *   DELETE /mvp/v1/users/{id}/follow — authenticated
 *
 * Requirements: 4.3, 9.1, 9.2
 */
final class FeedRestController
{
    private const NAMESPACE      = 'mvp/v1';
    private const MAX_PER_PAGE   = 20;
    private const DEFAULT_PER_PAGE = 20;

    public function __construct(
        private readonly ActivityRepository $activityRepo,
        private readonly FollowService      $followService,
    ) {}

    // -------------------------------------------------------------------------
    // Route registration
    // -------------------------------------------------------------------------

    /**
     * Register all REST routes for this controller.
     *
     * Must be called inside a `rest_api_init` hook.
     *
     * Requirements: 4.3, 9.1
     */
    public function registerRoutes(): void
    {
        // GET /mvp/v1/users/{id}/feed — authenticated
        register_rest_route(
            self::NAMESPACE,
            '/users/(?P<id>\d+)/feed',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'getFeed'],
                'permission_callback' => [$this, 'permissionFeed'],
                'args'                => $this->feedArgs(),
            ],
        );

        // POST /mvp/v1/users/{id}/follow — authenticated
        register_rest_route(
            self::NAMESPACE,
            '/users/(?P<id>\d+)/follow',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'followUser'],
                    'permission_callback' => [$this, 'permissionAuthenticated'],
                    'args'                => $this->userIdArg(),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'unfollowUser'],
                    'permission_callback' => [$this, 'permissionAuthenticated'],
                    'args'                => $this->userIdArg(),
                ],
            ],
        );
    }

    /**
     * Alias for backwards compatibility with Bootstrap::boot().
     */
    public function register(): void
    {
        $this->registerRoutes();
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    /**
     * Allow access to the feed only for the owner of the feed or an admin.
     *
     * Requirement 4.3 — feed is private to the authenticated user.
     *
     * @param \WP_REST_Request $request
     */
    public function permissionFeed(\WP_REST_Request $request): bool|\WP_Error
    {
        $currentUserId = get_current_user_id();

        if ($currentUserId === 0) {
            return new \WP_Error(
                'rest_forbidden',
                'Authentication required.',
                ['status' => 401],
            );
        }

        $requestedId = (int) $request->get_param('id');

        if ($currentUserId !== $requestedId && !current_user_can('manage_options')) {
            return new \WP_Error(
                'rest_forbidden',
                'You do not have permission to view this feed.',
                ['status' => 403],
            );
        }

        return true;
    }

    /**
     * Allow access only to authenticated (logged-in) users.
     *
     * @param \WP_REST_Request $request
     */
    public function permissionAuthenticated(\WP_REST_Request $request): bool|\WP_Error
    {
        if (get_current_user_id() === 0) {
            return new \WP_Error(
                'rest_forbidden',
                'Authentication required.',
                ['status' => 401],
            );
        }

        return true;
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * GET /mvp/v1/users/{id}/feed
     *
     * Returns a paginated activity feed for the given user, containing events
     * from all users that the user follows, ordered chronologically descending.
     *
     * Requirements: 4.3, 9.2, 9.3
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function getFeed(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId  = (int) $request->get_param('id');
        $page    = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $result = $this->activityRepo->findFeedForUser($userId, $page, $perPage);

        $body = ResponseFactory::paginated(
            $result->getItems(),
            $result->getPage(),
            $result->getPerPage(),
            $result->getTotal(),
        );

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/users/{id}/follow
     *
     * Makes the currently authenticated user follow the user identified by {id}.
     * Returns 400 if the user tries to follow themselves.
     *
     * Requirement 4.1
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function followUser(\WP_REST_Request $request): \WP_REST_Response
    {
        $followerId  = get_current_user_id();
        $followedId  = (int) $request->get_param('id');

        if ($followerId === $followedId) {
            $body = ResponseFactory::error(
                [['message' => 'You cannot follow yourself.', 'code' => 'self_follow']],
            );

            return new \WP_REST_Response($body, 400);
        }

        $this->followService->follow($followerId, $followedId);

        $body = ResponseFactory::success(['followed' => true]);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * DELETE /mvp/v1/users/{id}/follow
     *
     * Makes the currently authenticated user unfollow the user identified by {id}.
     *
     * Requirement 4.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function unfollowUser(\WP_REST_Request $request): \WP_REST_Response
    {
        $followerId = get_current_user_id();
        $followedId = (int) $request->get_param('id');

        $this->followService->unfollow($followerId, $followedId);

        $body = ResponseFactory::success(['unfollowed' => true]);

        return new \WP_REST_Response($body, 200);
    }

    // -------------------------------------------------------------------------
    // Argument schemas
    // -------------------------------------------------------------------------

    /**
     * Return the argument schema for the feed endpoint.
     *
     * @return array<string, array<string, mixed>>
     */
    private function feedArgs(): array
    {
        return array_merge(
            $this->userIdArg(),
            [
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
                    'description'       => 'Items per page (1–20).',
                ],
            ],
        );
    }

    /**
     * Return the argument schema for the {id} URL parameter.
     *
     * @return array<string, array<string, mixed>>
     */
    private function userIdArg(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'Target user ID.',
            ],
        ];
    }
}

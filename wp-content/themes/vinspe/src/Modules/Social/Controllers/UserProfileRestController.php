<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Social\Services\UserProfileService;

/**
 * REST controller for the public user profile endpoint.
 *
 * Routes registered:
 *   GET /mvp/v1/users/{id}/profile — public (no authentication required)
 *
 * Requirements: 4.12, 9.1, 9.2
 */
final class UserProfileRestController
{
    private const NAMESPACE = 'mvp/v1';

    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    // -------------------------------------------------------------------------
    // Route registration
    // -------------------------------------------------------------------------

    /**
     * Register all REST routes for this controller.
     *
     * Must be called inside a `rest_api_init` hook.
     *
     * Requirements: 4.12, 9.1
     */
    public function registerRoutes(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/users/(?P<id>\d+)/profile',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'getProfile'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'id' => [
                        'required'          => true,
                        'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                        'sanitize_callback' => 'absint',
                        'description'       => 'User ID.',
                    ],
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
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * GET /mvp/v1/users/{id}/profile
     *
     * Returns the public profile for the given user.
     * Returns HTTP 404 with a JSON error body when the user does not exist.
     *
     * Requirements: 4.12, 9.2, 9.6
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function getProfile(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId  = (int) $request->get_param('id');
        $profile = $this->profileService->getProfile($userId);

        // wp_user is false when the WordPress user does not exist.
        if ($profile['wp_user'] === false) {
            $body = ResponseFactory::error(
                [['message' => 'User not found.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        $body = ResponseFactory::success($profile);

        return new \WP_REST_Response($body, 200);
    }
}

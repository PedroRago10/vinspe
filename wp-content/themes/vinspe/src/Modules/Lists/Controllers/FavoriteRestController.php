<?php

declare(strict_types=1);

namespace Vinspe\Modules\Lists\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Playlists\Services\FavoriteService;

/**
 * REST controller for user favorites.
 *
 * Routes:
 * - GET    /mvp/v1/users/me/favorites
 * - POST   /mvp/v1/favorites
 * - DELETE /mvp/v1/favorites/{id}
 *
 * Requirements: 5.5, 5.6, 9.1, 9.2, 12.2
 */
final class FavoriteRestController
{
    private const NAMESPACE = 'mvp/v1';
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly FavoriteService $favoriteService,
    ) {}

    public function registerRoutes(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/users/me/favorites',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listFavorites'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => $this->paginationArgs(),
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/favorites',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'addFavorite'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => $this->favoriteBodyArgs(),
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/favorites/(?P<id>\d+)',
            [
                'methods'             => \WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'removeFavorite'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => $this->favoritePathArgs(),
            ],
        );
    }

    public function register(): void
    {
        $this->registerRoutes();
    }

    public function requireAuth(): bool|\WP_Error
    {
        if (is_user_logged_in()) {
            return true;
        }

        return new \WP_Error(
            'rest_not_logged_in',
            'Authentication required.',
            ['status' => 401],
        );
    }

    public function listFavorites(\WP_REST_Request $request): \WP_REST_Response
    {
        $page    = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $result = $this->favoriteService->getFavorites(get_current_user_id(), $page, $perPage);

        return new \WP_REST_Response(
            ResponseFactory::paginated(
                $result->getItems(),
                $result->getPage(),
                $result->getPerPage(),
                $result->getTotal(),
            ),
            200,
        );
    }

    public function addFavorite(\WP_REST_Request $request): \WP_REST_Response
    {
        $musicVideoId = (int) $request->get_param('music_video_id');
        $created      = $this->favoriteService->addFavorite(get_current_user_id(), $musicVideoId);

        return new \WP_REST_Response(
            ResponseFactory::success([
                'music_video_id' => $musicVideoId,
                'favorited'      => true,
                'created'        => $created,
                'favorite_count' => $this->favoriteService->countForMusicVideo($musicVideoId),
            ]),
            $created ? 201 : 200,
        );
    }

    public function removeFavorite(\WP_REST_Request $request): \WP_REST_Response
    {
        $musicVideoId = (int) $request->get_param('id');
        $removed      = $this->favoriteService->removeFavorite(get_current_user_id(), $musicVideoId);

        return new \WP_REST_Response(
            ResponseFactory::success([
                'music_video_id' => $musicVideoId,
                'favorited'      => false,
                'removed'        => $removed,
                'favorite_count' => $this->favoriteService->countForMusicVideo($musicVideoId),
            ]),
            200,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function favoriteBodyArgs(): array
    {
        return [
            'music_video_id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function favoritePathArgs(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function paginationArgs(): array
    {
        return [
            'page' => [
                'required'          => false,
                'default'           => 1,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value >= 1,
                'sanitize_callback' => 'absint',
            ],
            'per_page' => [
                'required'          => false,
                'default'           => self::DEFAULT_PER_PAGE,
                'validate_callback' => static fn ($value) => is_numeric($value)
                    && (int) $value >= 1
                    && (int) $value <= self::MAX_PER_PAGE,
                'sanitize_callback' => 'absint',
            ],
        ];
    }
}

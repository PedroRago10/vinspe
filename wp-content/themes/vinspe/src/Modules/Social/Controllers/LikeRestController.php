<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Social\Repositories\LikeRepository;
use Vinspe\Modules\Social\Services\LikeService;

/**
 * REST controller for high-frequency like/unlike operations.
 *
 * Routes:
 * - POST   /mvp/v1/likes
 * - DELETE /mvp/v1/likes/{object_type}/{object_id}
 * - POST   /mvp/v1/music-videos/{id}/likes
 * - DELETE /mvp/v1/music-videos/{id}/likes
 *
 * Requirements: 4.6, 4.7, 4.8, 9.1, 9.2, 12.2
 */
final class LikeRestController
{
    private const NAMESPACE = 'mvp/v1';
    private const ALLOWED_TYPES = ['music_video', 'review', 'playlist', 'comment'];

    public function __construct(
        private readonly LikeService $likeService,
        private readonly LikeRepository $likeRepo,
    ) {}

    public function registerRoutes(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/likes',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'likeGeneric'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => $this->genericArgs(),
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/likes/(?P<object_type>[a-z_]+)/(?P<object_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'getGeneric'],
                    'permission_callback' => '__return_true',
                    'args'                => $this->pathArgs(),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'unlikeGeneric'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->pathArgs(),
                ],
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/music-videos/(?P<id>\d+)/likes',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'getMusicVideo'],
                    'permission_callback' => '__return_true',
                    'args'                => $this->musicVideoArgs(),
                ],
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'likeMusicVideo'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->musicVideoArgs(),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'unlikeMusicVideo'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->musicVideoArgs(),
                ],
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

    public function likeGeneric(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->toggle(
            (string) $request->get_param('object_type'),
            (int) $request->get_param('object_id'),
            true,
        );
    }

    public function unlikeGeneric(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->toggle(
            (string) $request->get_param('object_type'),
            (int) $request->get_param('object_id'),
            false,
        );
    }

    public function getGeneric(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->status(
            (string) $request->get_param('object_type'),
            (int) $request->get_param('object_id'),
        );
    }

    public function likeMusicVideo(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->toggle('music_video', (int) $request->get_param('id'), true);
    }

    public function getMusicVideo(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->status('music_video', (int) $request->get_param('id'));
    }

    public function unlikeMusicVideo(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->toggle('music_video', (int) $request->get_param('id'), false);
    }

    private function toggle(string $objectType, int $objectId, bool $liked): \WP_REST_Response
    {
        $objectType = $this->normaliseObjectType($objectType);

        if (!in_array($objectType, self::ALLOWED_TYPES, true)) {
            return new \WP_REST_Response(
                ResponseFactory::error([[
                    'message' => 'Unsupported like object type.',
                    'code'    => 'invalid_object_type',
                    'field'   => 'object_type',
                ]]),
                422,
            );
        }

        $userId = get_current_user_id();

        if ($liked) {
            $this->likeService->like($userId, $objectType, $objectId);
        } else {
            $this->likeService->unlike($userId, $objectType, $objectId);
        }

        $count = $this->likeRepo->countByObject($objectType, $objectId);

        return new \WP_REST_Response(
            ResponseFactory::success([
                'object_type' => $objectType,
                'object_id'   => $objectId,
                'liked'       => $liked,
                'like_count'  => $count,
            ]),
            200,
        );
    }

    private function status(string $objectType, int $objectId): \WP_REST_Response
    {
        $objectType = $this->normaliseObjectType($objectType);

        if (!in_array($objectType, self::ALLOWED_TYPES, true)) {
            return new \WP_REST_Response(
                ResponseFactory::error([[
                    'message' => 'Unsupported like object type.',
                    'code'    => 'invalid_object_type',
                    'field'   => 'object_type',
                ]]),
                422,
            );
        }

        $userId = get_current_user_id();

        $response = new \WP_REST_Response(
            ResponseFactory::success([
                'object_type' => $objectType,
                'object_id'   => $objectId,
                'liked'       => $userId > 0 && $this->likeRepo->existsLike($userId, $objectType, $objectId),
                'like_count'  => $this->likeRepo->countByObject($objectType, $objectId),
            ]),
            200,
        );

        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');

        return $response;
    }

    private function normaliseObjectType(string $objectType): string
    {
        return $objectType === 'list' ? 'playlist' : $objectType;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function genericArgs(): array
    {
        return [
            'object_type' => [
                'required'          => true,
                'validate_callback' => fn ($value) => in_array(
                    $this->normaliseObjectType((string) $value),
                    self::ALLOWED_TYPES,
                    true,
                ),
                'sanitize_callback' => 'sanitize_key',
            ],
            'object_id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function pathArgs(): array
    {
        return [
            'object_type' => [
                'required'          => true,
                'validate_callback' => fn ($value) => in_array(
                    $this->normaliseObjectType((string) $value),
                    self::ALLOWED_TYPES,
                    true,
                ),
                'sanitize_callback' => 'sanitize_key',
            ],
            'object_id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function musicVideoArgs(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
        ];
    }
}

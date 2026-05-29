<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Social\Models\CommentInput;
use Vinspe\Modules\Social\Repositories\CommentRepository;
use Vinspe\Modules\Social\Services\CommentService;
use Vinspe\Support\ValidationException;

final class CommentRestController
{
    private const NAMESPACE = 'mvp/v1';
    private const ALLOWED_TYPES = ['music_video', 'review'];

    public function __construct(
        private readonly CommentService $commentService,
        private readonly CommentRepository $commentRepo,
    ) {}

    public function registerRoutes(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/comments',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => $this->createArgs(),
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/comments/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'update'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->updateArgs(),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'delete'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->idArgs(),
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

        return new \WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
    }

    public function create(\WP_REST_Request $request): \WP_REST_Response
    {
        $objectType = sanitize_key((string) $request->get_param('object_type'));

        if (!in_array($objectType, self::ALLOWED_TYPES, true)) {
            return new \WP_REST_Response(
                ResponseFactory::error([[
                    'message' => 'Unsupported comment object type.',
                    'code'    => 'invalid_object_type',
                    'field'   => 'object_type',
                ]]),
                422,
            );
        }

        try {
            $commentId = $this->commentService->post(
                new CommentInput(
                    objectType: $objectType,
                    objectId: (int) $request->get_param('object_id'),
                    text: sanitize_textarea_field((string) $request->get_param('comment_text')),
                    parentId: $request->get_param('parent_id') !== null ? (int) $request->get_param('parent_id') : null,
                ),
                get_current_user_id(),
            );
        } catch (ValidationException $e) {
            return new \WP_REST_Response(
                ResponseFactory::error(array_map(
                    static fn ($field, $message) => [
                        'message' => $message,
                        'code'    => 'validation_error',
                        'field'   => $field,
                    ],
                    array_keys($e->getErrors()),
                    $e->getErrors(),
                )),
                422,
            );
        } catch (\RuntimeException $e) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => $e->getMessage(), 'code' => 'comment_failed']]),
                404,
            );
        }

        return new \WP_REST_Response(
            ResponseFactory::success($this->commentRepo->findByIdWithAuthor($commentId)),
            201,
        );
    }

    public function update(\WP_REST_Request $request): \WP_REST_Response
    {
        $commentId = (int) $request->get_param('id');
        $newText   = sanitize_textarea_field((string) $request->get_param('comment_text'));
        $userId    = get_current_user_id();

        try {
            $this->commentService->edit($commentId, $userId, $newText);
        } catch (\RuntimeException $e) {
            $status = str_contains($e->getMessage(), 'Permission') ? 403 : 404;
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => $e->getMessage(), 'code' => 'comment_error']]),
                $status,
            );
        } catch (\Throwable $e) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'Erro ao editar comentário.', 'code' => 'server_error']]),
                500,
            );
        }

        return new \WP_REST_Response(
            ResponseFactory::success($this->commentRepo->findByIdWithAuthor($commentId)),
            200,
        );
    }

    public function delete(\WP_REST_Request $request): \WP_REST_Response
    {
        $commentId = (int) $request->get_param('id');
        $userId    = get_current_user_id();

        try {
            $comment = $this->commentRepo->findById($commentId);

            if ($comment === null) {
                return new \WP_REST_Response(
                    ResponseFactory::error([['message' => 'Comment not found.', 'code' => 'not_found']]),
                    404,
                );
            }

            if ((int) $comment->user_id !== $userId) {
                return new \WP_REST_Response(
                    ResponseFactory::error([['message' => 'Permission denied.', 'code' => 'forbidden']]),
                    403,
                );
            }

            $this->commentService->delete($commentId, $userId);
        } catch (\Throwable $e) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'Erro ao deletar comentário.', 'code' => 'server_error']]),
                500,
            );
        }

        return new \WP_REST_Response(
            ResponseFactory::success(['deleted' => true, 'id' => $commentId]),
            200,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function createArgs(): array
    {
        return [
            'object_type' => [
                'required'          => true,
                'sanitize_callback' => 'sanitize_key',
            ],
            'object_id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
            'comment_text' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_string($value) && trim($value) !== '',
                'sanitize_callback' => 'sanitize_textarea_field',
            ],
            'parent_id' => [
                'required'          => false,
                'validate_callback' => static fn ($value) => $value === null || (is_numeric($value) && (int) $value > 0),
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function updateArgs(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
            'comment_text' => [
                'required'          => true,
                'validate_callback' => static fn ($value) => is_string($value) && trim($value) !== '',
                'sanitize_callback' => 'sanitize_textarea_field',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function idArgs(): array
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

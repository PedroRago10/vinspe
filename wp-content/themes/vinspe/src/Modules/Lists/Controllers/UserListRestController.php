<?php

declare(strict_types=1);

namespace Vinspe\Modules\Lists\Controllers;

use RuntimeException;
use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Lists\Repositories\UserListRepository;
use Vinspe\Modules\Lists\Services\UserListService;

/**
 * REST controller for user list management endpoints.
 *
 * Registers routes under the /wp-json/mvp/v1/ namespace and delegates
 * business logic to UserListService and UserListRepository.
 *
 * Requirements:
 *   5.7 — Public lists are indexed for discovery by other users.
 *   5.8 — Private lists are restricted exclusively to the owner (HTTP 403).
 *   9.1 — Endpoints under /wp-json/mvp/v1/ for all public entities.
 *   9.2 — Consistent JSON envelope: data, meta, errors.
 */
final class UserListRestController
{
    private const NAMESPACE        = 'mvp/v1';
    private const MAX_PER_PAGE     = 100;
    private const DEFAULT_PER_PAGE = 20;

    public function __construct(
        private readonly UserListService    $listService,
        private readonly UserListRepository $listRepo,
        private readonly ResponseFactory    $responseFactory,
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
        // GET /mvp/v1/lists — public listing of public lists
        register_rest_route(
            self::NAMESPACE,
            '/lists',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'listLists'],
                    'permission_callback' => '__return_true',
                    'args'                => $this->paginationArgs(),
                ],
                // POST /mvp/v1/lists — authenticated, creates a list
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'createList'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->createListArgs(),
                ],
            ],
        );

        // GET /mvp/v1/lists/{id} — public for public lists; 403 if private and not owner
        // PUT /mvp/v1/lists/{id} — authenticated, updates list
        // DELETE /mvp/v1/lists/{id} — authenticated, deletes list
        register_rest_route(
            self::NAMESPACE,
            '/lists/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'getList'],
                    'permission_callback' => '__return_true',
                    'args'                => $this->idArg(),
                ],
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'updateList'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => array_merge(
                        $this->idArg(),
                        $this->updateListArgs(),
                    ),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'deleteList'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->idArg(),
                ],
            ],
        );

        // POST /mvp/v1/lists/{id}/items — authenticated, adds item to list
        register_rest_route(
            self::NAMESPACE,
            '/lists/(?P<id>\d+)/items',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'addItem'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => array_merge(
                    $this->idArg(),
                    $this->addItemArgs(),
                ),
            ],
        );
    }

    /**
     * Alias kept for compatibility with Bootstrap::boot().
     */
    public function register(): void
    {
        $this->registerRoutes();
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    /**
     * Require the current request to be authenticated.
     *
     * Returns true when the user is logged in, WP_Error 401 otherwise.
     *
     * Requirement 9.10 — Authenticated endpoints require a valid user session.
     */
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

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * GET /mvp/v1/lists
     *
     * Returns a paginated list of all public lists.
     *
     * Requirements: 5.7, 9.2, 9.3
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function listLists(\WP_REST_Request $request): \WP_REST_Response
    {
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $result = $this->listRepo->findAll($page, $perPage);

        $body = ResponseFactory::paginated(
            $result->getItems(),
            $result->getPage(),
            $result->getPerPage(),
            $result->getTotal(),
        );

        return new \WP_REST_Response($body, 200);
    }

    /**
     * GET /mvp/v1/lists/{id}
     *
     * Returns a single list by its numeric ID.
     *
     * - Public lists are accessible to everyone.
     * - Private lists return HTTP 403 for non-owners.
     * - Returns HTTP 404 when the list does not exist.
     *
     * Requirements: 5.7, 5.8, 9.2, 9.6
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function getList(\WP_REST_Request $request): \WP_REST_Response
    {
        $id   = (int) $request->get_param('id');
        $list = $this->listService->getById($id);

        if ($list === null) {
            $body = ResponseFactory::error(
                [['message' => 'Lista não encontrada.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        // Requirement 5.8 — Private lists are restricted to the owner.
        if ($list->visibility === 'private') {
            $currentUserId = get_current_user_id();

            if ($currentUserId === 0 || $currentUserId !== (int) $list->user_id) {
                $body = ResponseFactory::error(
                    [['message' => 'Acesso negado.', 'code' => 'forbidden']],
                );

                return new \WP_REST_Response($body, 403);
            }
        }

        $body = ResponseFactory::success($list);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/lists
     *
     * Creates a new list for the authenticated user.
     *
     * Returns HTTP 201 on success.
     *
     * Requirements: 5.1, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function createList(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId      = get_current_user_id();
        $title       = sanitize_text_field((string) $request->get_param('title'));
        $description = $request->get_param('description') !== null
            ? sanitize_textarea_field((string) $request->get_param('description'))
            : null;
        $visibility  = in_array($request->get_param('visibility'), ['public', 'private'], true)
            ? (string) $request->get_param('visibility')
            : 'public';

        $listId = $this->listService->create($userId, $title, $description, $visibility);

        $list = $this->listService->getById($listId);

        $body = ResponseFactory::success($list);

        return new \WP_REST_Response($body, 201);
    }

    /**
     * PUT /mvp/v1/lists/{id}
     *
     * Updates an existing list (title, description, visibility).
     *
     * Returns HTTP 403 when the authenticated user is not the owner.
     * Returns HTTP 404 when the list does not exist.
     *
     * Requirements: 5.8, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function updateList(\WP_REST_Request $request): \WP_REST_Response
    {
        $id     = (int) $request->get_param('id');
        $userId = get_current_user_id();
        $list   = $this->listService->getById($id);

        if ($list === null) {
            $body = ResponseFactory::error(
                [['message' => 'Lista não encontrada.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        // Requirement 5.8 — Only the owner may update the list.
        if ((int) $list->user_id !== $userId) {
            $body = ResponseFactory::error(
                [['message' => 'Acesso negado.', 'code' => 'forbidden']],
            );

            return new \WP_REST_Response($body, 403);
        }

        // Build updated object preserving existing values for omitted fields.
        $updated     = clone $list;
        $updated->id = $id;

        if ($request->get_param('title') !== null) {
            $updated->title = sanitize_text_field((string) $request->get_param('title'));
        }

        if ($request->get_param('description') !== null) {
            $updated->description = sanitize_textarea_field((string) $request->get_param('description'));
        }

        if (
            $request->get_param('visibility') !== null
            && in_array($request->get_param('visibility'), ['public', 'private'], true)
        ) {
            $updated->visibility = (string) $request->get_param('visibility');
        }

        $this->listRepo->save($updated);

        $refreshed = $this->listService->getById($id);

        $body = ResponseFactory::success($refreshed);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * DELETE /mvp/v1/lists/{id}
     *
     * Deletes a list and all its items.
     *
     * Returns HTTP 403 when the authenticated user is not the owner.
     * Returns HTTP 404 when the list does not exist.
     *
     * Requirements: 5.8, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function deleteList(\WP_REST_Request $request): \WP_REST_Response
    {
        $id     = (int) $request->get_param('id');
        $userId = get_current_user_id();

        $list = $this->listService->getById($id);

        if ($list === null) {
            $body = ResponseFactory::error(
                [['message' => 'Lista não encontrada.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        try {
            $this->listService->delete($id, $userId);
        } catch (RuntimeException $e) {
            // assertOwnership throws RuntimeException when user is not the owner.
            $body = ResponseFactory::error(
                [['message' => 'Acesso negado.', 'code' => 'forbidden']],
            );

            return new \WP_REST_Response($body, 403);
        }

        $body = ResponseFactory::success(null);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/lists/{id}/items
     *
     * Adds a music video to a list.
     *
     * Returns HTTP 201 on success.
     * Returns HTTP 403 when the authenticated user is not the owner.
     * Returns HTTP 404 when the list does not exist.
     * Returns HTTP 409 when the music video is already in the list.
     *
     * Requirements: 5.2, 5.3, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function addItem(\WP_REST_Request $request): \WP_REST_Response
    {
        $listId       = (int) $request->get_param('id');
        $musicVideoId = (int) $request->get_param('music_video_id');
        $userId       = get_current_user_id();

        $list = $this->listService->getById($listId);

        if ($list === null) {
            $body = ResponseFactory::error(
                [['message' => 'Lista não encontrada.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        // Ownership check — only the owner may add items.
        if ((int) $list->user_id !== $userId) {
            $body = ResponseFactory::error(
                [['message' => 'Acesso negado.', 'code' => 'forbidden']],
            );

            return new \WP_REST_Response($body, 403);
        }

        try {
            $itemId = $this->listService->addItem($listId, $musicVideoId, $userId);
        } catch (RuntimeException $e) {
            // UserListItemRepository::insert() throws RuntimeException on duplicate.
            $body = ResponseFactory::error(
                [['message' => $e->getMessage(), 'code' => 'duplicate_item']],
            );

            return new \WP_REST_Response($body, 409);
        }

        $body = ResponseFactory::success(['item_id' => $itemId]);

        return new \WP_REST_Response($body, 201);
    }

    // -------------------------------------------------------------------------
    // Argument schemas
    // -------------------------------------------------------------------------

    /**
     * Common pagination argument schema.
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
                'description'       => 'Número da página (base 1).',
            ],
            'per_page' => [
                'required'          => false,
                'default'           => self::DEFAULT_PER_PAGE,
                'validate_callback' => static fn ($v) => is_numeric($v)
                    && (int) $v >= 1
                    && (int) $v <= self::MAX_PER_PAGE,
                'sanitize_callback' => 'absint',
                'description'       => 'Itens por página (1–100).',
            ],
        ];
    }

    /**
     * Argument schema for the {id} path parameter.
     *
     * @return array<string, array<string, mixed>>
     */
    private function idArg(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'ID da lista.',
            ],
        ];
    }

    /**
     * Argument schema for POST /lists (create).
     *
     * @return array<string, array<string, mixed>>
     */
    private function createListArgs(): array
    {
        return [
            'title' => [
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => 'Título da lista.',
            ],
            'description' => [
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => 'Descrição opcional da lista.',
            ],
            'visibility' => [
                'required'          => false,
                'default'           => 'public',
                'type'              => 'string',
                'validate_callback' => static fn ($v) => in_array($v, ['public', 'private'], true),
                'description'       => "Visibilidade: 'public' ou 'private'.",
            ],
        ];
    }

    /**
     * Argument schema for PUT /lists/{id} (update).
     *
     * All fields are optional — only provided fields are updated.
     *
     * @return array<string, array<string, mixed>>
     */
    private function updateListArgs(): array
    {
        return [
            'title' => [
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => 'Novo título da lista.',
            ],
            'description' => [
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => 'Nova descrição da lista.',
            ],
            'visibility' => [
                'required'          => false,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => in_array($v, ['public', 'private'], true),
                'description'       => "Nova visibilidade: 'public' ou 'private'.",
            ],
        ];
    }

    /**
     * Argument schema for POST /lists/{id}/items (add item).
     *
     * @return array<string, array<string, mixed>>
     */
    private function addItemArgs(): array
    {
        return [
            'music_video_id' => [
                'required'          => true,
                'type'              => 'integer',
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'ID do music video a adicionar à lista.',
            ],
        ];
    }
}

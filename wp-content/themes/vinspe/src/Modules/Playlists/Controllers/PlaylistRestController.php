<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Controllers;

use RuntimeException;
use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Playlists\Repositories\PlaylistRepository;
use Vinspe\Modules\Playlists\Services\PlaylistService;

/**
 * REST controller for playlist management endpoints.
 *
 * Registers routes under the /wp-json/mvp/v1/ namespace and delegates
 * business logic to PlaylistService and PlaylistRepository.
 *
 * Requirements:
 *   5.7 — Public playlists are indexed for discovery by other users.
 *   5.8 — Private playlists are restricted exclusively to the owner (HTTP 403).
 *   9.1 — Endpoints under /wp-json/mvp/v1/ for all public entities.
 *   9.2 — Consistent JSON envelope: data, meta, errors.
 */
final class PlaylistRestController
{
    private const NAMESPACE      = 'mvp/v1';
    private const MAX_PER_PAGE   = 100;
    private const DEFAULT_PER_PAGE = 20;

    public function __construct(
        private readonly PlaylistService    $playlistService,
        private readonly PlaylistRepository $playlistRepo,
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
        // GET /mvp/v1/playlists — public listing of public playlists
        register_rest_route(
            self::NAMESPACE,
            '/playlists',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'listPlaylists'],
                    'permission_callback' => '__return_true',
                    'args'                => $this->paginationArgs(),
                ],
                // POST /mvp/v1/playlists — authenticated, creates a playlist
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'createPlaylist'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->createPlaylistArgs(),
                ],
            ],
        );

        // GET /mvp/v1/playlists/{id} — public for public playlists; 403 if private and not owner
        // PUT /mvp/v1/playlists/{id} — authenticated, updates playlist
        // DELETE /mvp/v1/playlists/{id} — authenticated, deletes playlist
        register_rest_route(
            self::NAMESPACE,
            '/playlists/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'getPlaylist'],
                    'permission_callback' => '__return_true',
                    'args'                => $this->idArg(),
                ],
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'updatePlaylist'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => array_merge(
                        $this->idArg(),
                        $this->updatePlaylistArgs(),
                    ),
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'deletePlaylist'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->idArg(),
                ],
            ],
        );

        // POST /mvp/v1/playlists/{id}/items — authenticated, adds item to playlist
        register_rest_route(
            self::NAMESPACE,
            '/playlists/(?P<id>\d+)/items',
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
     * GET /mvp/v1/playlists
     *
     * Returns a paginated list of all public playlists.
     *
     * Requirements: 5.7, 9.2, 9.3
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function listPlaylists(\WP_REST_Request $request): \WP_REST_Response
    {
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $result = $this->playlistRepo->findAll($page, $perPage);

        $body = ResponseFactory::paginated(
            $result->getItems(),
            $result->getPage(),
            $result->getPerPage(),
            $result->getTotal(),
        );

        return new \WP_REST_Response($body, 200);
    }

    /**
     * GET /mvp/v1/playlists/{id}
     *
     * Returns a single playlist by its numeric ID.
     *
     * - Public playlists are accessible to everyone.
     * - Private playlists return HTTP 403 for non-owners.
     * - Returns HTTP 404 when the playlist does not exist.
     *
     * Requirements: 5.7, 5.8, 9.2, 9.6
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function getPlaylist(\WP_REST_Request $request): \WP_REST_Response
    {
        $id       = (int) $request->get_param('id');
        $playlist = $this->playlistService->getById($id);

        if ($playlist === null) {
            $body = ResponseFactory::error(
                [['message' => 'Playlist not found.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        // Requirement 5.8 — Private playlists are restricted to the owner.
        if ($playlist->visibility === 'private') {
            $currentUserId = get_current_user_id();

            if ($currentUserId === 0 || $currentUserId !== (int) $playlist->user_id) {
                $body = ResponseFactory::error(
                    [['message' => 'Access denied.', 'code' => 'forbidden']],
                );

                return new \WP_REST_Response($body, 403);
            }
        }

        $body = ResponseFactory::success($playlist);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/playlists
     *
     * Creates a new playlist for the authenticated user.
     *
     * Returns HTTP 201 on success.
     *
     * Requirements: 5.1, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function createPlaylist(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId      = get_current_user_id();
        $title       = sanitize_text_field((string) $request->get_param('title'));
        $description = $request->get_param('description') !== null
            ? sanitize_textarea_field((string) $request->get_param('description'))
            : null;
        $visibility  = in_array($request->get_param('visibility'), ['public', 'private'], true)
            ? (string) $request->get_param('visibility')
            : 'public';

        $playlistId = $this->playlistService->create($userId, $title, $description, $visibility);

        $playlist = $this->playlistService->getById($playlistId);

        $body = ResponseFactory::success($playlist);

        return new \WP_REST_Response($body, 201);
    }

    /**
     * PUT /mvp/v1/playlists/{id}
     *
     * Updates an existing playlist (title, description, visibility).
     *
     * Returns HTTP 403 when the authenticated user is not the owner.
     * Returns HTTP 404 when the playlist does not exist.
     *
     * Requirements: 5.8, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function updatePlaylist(\WP_REST_Request $request): \WP_REST_Response
    {
        $id       = (int) $request->get_param('id');
        $userId   = get_current_user_id();
        $playlist = $this->playlistService->getById($id);

        if ($playlist === null) {
            $body = ResponseFactory::error(
                [['message' => 'Playlist not found.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        // Requirement 5.8 — Only the owner may update the playlist.
        if ((int) $playlist->user_id !== $userId) {
            $body = ResponseFactory::error(
                [['message' => 'Access denied.', 'code' => 'forbidden']],
            );

            return new \WP_REST_Response($body, 403);
        }

        // Build updated object preserving existing values for omitted fields.
        $updated              = clone $playlist;
        $updated->id          = $id;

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

        $this->playlistRepo->save($updated);

        $refreshed = $this->playlistService->getById($id);

        $body = ResponseFactory::success($refreshed);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * DELETE /mvp/v1/playlists/{id}
     *
     * Deletes a playlist and all its items.
     *
     * Returns HTTP 403 when the authenticated user is not the owner.
     * Returns HTTP 404 when the playlist does not exist.
     *
     * Requirements: 5.8, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function deletePlaylist(\WP_REST_Request $request): \WP_REST_Response
    {
        $id     = (int) $request->get_param('id');
        $userId = get_current_user_id();

        $playlist = $this->playlistService->getById($id);

        if ($playlist === null) {
            $body = ResponseFactory::error(
                [['message' => 'Playlist not found.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        try {
            $this->playlistService->delete($id, $userId);
        } catch (RuntimeException $e) {
            // assertOwnership throws RuntimeException when user is not the owner.
            $body = ResponseFactory::error(
                [['message' => 'Access denied.', 'code' => 'forbidden']],
            );

            return new \WP_REST_Response($body, 403);
        }

        $body = ResponseFactory::success(null);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/playlists/{id}/items
     *
     * Adds a music video to a playlist.
     *
     * Returns HTTP 201 on success.
     * Returns HTTP 403 when the authenticated user is not the owner.
     * Returns HTTP 404 when the playlist does not exist.
     * Returns HTTP 409 when the music video is already in the playlist.
     *
     * Requirements: 5.2, 5.3, 9.1, 9.2
     *
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function addItem(\WP_REST_Request $request): \WP_REST_Response
    {
        $playlistId   = (int) $request->get_param('id');
        $musicVideoId = (int) $request->get_param('music_video_id');
        $userId       = get_current_user_id();

        $playlist = $this->playlistService->getById($playlistId);

        if ($playlist === null) {
            $body = ResponseFactory::error(
                [['message' => 'Playlist not found.', 'code' => 'not_found']],
            );

            return new \WP_REST_Response($body, 404);
        }

        // Ownership check — only the owner may add items.
        if ((int) $playlist->user_id !== $userId) {
            $body = ResponseFactory::error(
                [['message' => 'Access denied.', 'code' => 'forbidden']],
            );

            return new \WP_REST_Response($body, 403);
        }

        try {
            $itemId = $this->playlistService->addItem($playlistId, $musicVideoId, $userId);
        } catch (RuntimeException $e) {
            // PlaylistItemRepository::insert() throws RuntimeException on duplicate.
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
                'description'       => 'Playlist ID.',
            ],
        ];
    }

    /**
     * Argument schema for POST /playlists (create).
     *
     * @return array<string, array<string, mixed>>
     */
    private function createPlaylistArgs(): array
    {
        return [
            'title' => [
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => 'Playlist title.',
            ],
            'description' => [
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => 'Optional playlist description.',
            ],
            'visibility' => [
                'required'          => false,
                'default'           => 'public',
                'type'              => 'string',
                'validate_callback' => static fn ($v) => in_array($v, ['public', 'private'], true),
                'description'       => "Visibility: 'public' or 'private'.",
            ],
        ];
    }

    /**
     * Argument schema for PUT /playlists/{id} (update).
     *
     * All fields are optional — only provided fields are updated.
     *
     * @return array<string, array<string, mixed>>
     */
    private function updatePlaylistArgs(): array
    {
        return [
            'title' => [
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => 'New playlist title.',
            ],
            'description' => [
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => 'New playlist description.',
            ],
            'visibility' => [
                'required'          => false,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => in_array($v, ['public', 'private'], true),
                'description'       => "New visibility: 'public' or 'private'.",
            ],
        ];
    }

    /**
     * Argument schema for POST /playlists/{id}/items (add item).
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
                'description'       => 'Music video ID to add to the playlist.',
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\UGC\Services\ContributionService;
use Vinspe\Modules\UGC\Services\ModerationService;

/**
 * REST controller for UGC contribution and moderation endpoints.
 *
 * Registers the following routes under /wp-json/mvp/v1/:
 *
 *   POST   /contributions                    — authenticated users (submit contribution)
 *   GET    /contributions                    — moderators only (pending queue)
 *   POST   /contributions/{id}/approve       — moderators only
 *   POST   /contributions/{id}/reject        — moderators only
 *
 * Requirements: 6.1, 6.2, 6.3, 6.4, 9.1
 */
final class ContributionRestController
{
    private const NAMESPACE       = 'mvp/v1';
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE     = 100;

    /** Capability checked for moderator-only endpoints. */
    private const MODERATOR_CAP = 'manage_contributions';

    public function __construct(
        private readonly ContributionService $contributionService,
        private readonly ModerationService   $moderationService,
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
        // POST /mvp/v1/contributions — authenticated users submit a contribution.
        // Requirement 6.1
        register_rest_route(
            self::NAMESPACE,
            '/contributions',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'submitContribution'],
                    'permission_callback' => [$this, 'requireAuthenticated'],
                    'args'                => $this->submitArgs(),
                ],
                // GET /mvp/v1/contributions — moderators list pending contributions.
                // Requirement 6.2
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'listPending'],
                    'permission_callback' => [$this, 'requireModerator'],
                    'args'                => $this->paginationArgs(),
                ],
            ],
        );

        // POST /mvp/v1/contributions/{id}/approve — moderators approve a contribution.
        // Requirement 6.3
        register_rest_route(
            self::NAMESPACE,
            '/contributions/(?P<id>\d+)/approve',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'approveContribution'],
                'permission_callback' => [$this, 'requireModerator'],
                'args'                => $this->idArg(),
            ],
        );

        // POST /mvp/v1/contributions/{id}/reject — moderators reject a contribution.
        // Requirement 6.4
        register_rest_route(
            self::NAMESPACE,
            '/contributions/(?P<id>\d+)/reject',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'rejectContribution'],
                'permission_callback' => [$this, 'requireModerator'],
                'args'                => array_merge($this->idArg(), $this->rejectArgs()),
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
     * Allow only logged-in users.
     *
     * Requirement 6.1 — contributions require an authenticated user.
     *
     * @return bool|\WP_Error
     */
    public function requireAuthenticated(): bool|\WP_Error
    {
        if (!is_user_logged_in()) {
            return new \WP_Error(
                'rest_forbidden',
                __('You must be logged in to submit a contribution.', 'vinspe'),
                ['status' => 401],
            );
        }

        return true;
    }

    /**
     * Allow only users with the moderator capability.
     *
     * Accepts either the built-in `moderate_comments` cap or the custom
     * `manage_contributions` cap so that a dedicated moderator role can be
     * created without granting full comment moderation access.
     *
     * Requirement 6.2 — moderation queue accessible only to Moderators.
     *
     * @return bool|\WP_Error
     */
    public function requireModerator(): bool|\WP_Error
    {
        if (!is_user_logged_in()) {
            return new \WP_Error(
                'rest_forbidden',
                __('Authentication required.', 'vinspe'),
                ['status' => 401],
            );
        }

        if (
            !current_user_can('moderate_comments')
            && !current_user_can(self::MODERATOR_CAP)
        ) {
            return new \WP_Error(
                'rest_forbidden',
                __('You do not have permission to access the moderation queue.', 'vinspe'),
                ['status' => 403],
            );
        }

        return true;
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    /**
     * POST /mvp/v1/contributions
     *
     * Authenticated users submit a new UGC contribution.
     * Returns HTTP 201 with the new contribution ID on success.
     *
     * Requirement 6.1
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitContribution(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId     = get_current_user_id();
        $objectType = sanitize_text_field((string) $request->get_param('object_type'));
        $objectId   = $request->get_param('object_id') !== null
            ? absint($request->get_param('object_id'))
            : null;
        $payload    = (array) $request->get_param('payload');

        try {
            $contributionId = $this->contributionService->submit(
                $userId,
                $objectType,
                $objectId ?: null,
                $payload,
            );
        } catch (\RuntimeException $e) {
            $body = ResponseFactory::error(
                [['message' => $e->getMessage(), 'code' => 'submission_failed']],
            );

            return new \WP_REST_Response($body, 500);
        }

        $body = ResponseFactory::success(['id' => $contributionId]);

        return new \WP_REST_Response($body, 201);
    }

    /**
     * GET /mvp/v1/contributions
     *
     * Returns a paginated list of pending contributions for the moderation queue.
     *
     * Requirement 6.2
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function listPending(\WP_REST_Request $request): \WP_REST_Response
    {
        $page    = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage = min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );

        $result = $this->getPendingContributions($page, $perPage);

        $body = ResponseFactory::paginated(
            $result->getItems(),
            $result->getPage(),
            $result->getPerPage(),
            $result->getTotal(),
        );

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/contributions/{id}/approve
     *
     * Moderator approves a pending contribution.
     * Returns HTTP 200 on success.
     *
     * Requirement 6.3
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function approveContribution(\WP_REST_Request $request): \WP_REST_Response
    {
        $contributionId = absint($request->get_param('id'));
        $moderatorId    = get_current_user_id();

        try {
            $this->moderationService->approve($contributionId, $moderatorId);
        } catch (\RuntimeException $e) {
            $body = ResponseFactory::error(
                [['message' => $e->getMessage(), 'code' => 'approval_failed']],
            );

            return new \WP_REST_Response($body, 404);
        }

        $body = ResponseFactory::success(['approved' => true]);

        return new \WP_REST_Response($body, 200);
    }

    /**
     * POST /mvp/v1/contributions/{id}/reject
     *
     * Moderator rejects a pending contribution with a reason.
     * Returns HTTP 200 on success.
     *
     * Requirement 6.4
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function rejectContribution(\WP_REST_Request $request): \WP_REST_Response
    {
        $contributionId = absint($request->get_param('id'));
        $moderatorId    = get_current_user_id();
        $reason         = sanitize_textarea_field((string) ($request->get_param('reason') ?? ''));

        try {
            $this->moderationService->reject($contributionId, $moderatorId, $reason);
        } catch (\RuntimeException $e) {
            $body = ResponseFactory::error(
                [['message' => $e->getMessage(), 'code' => 'rejection_failed']],
            );

            return new \WP_REST_Response($body, 404);
        }

        $body = ResponseFactory::success(['rejected' => true]);

        return new \WP_REST_Response($body, 200);
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    /**
     * Retrieve pending contributions.
     *
     * Delegates to ContributionService::getPending() which wraps
     * ContributionRepository::findPending().
     *
     * @param int $page
     * @param int $perPage
     * @return \Vinspe\Support\PaginatedResult
     */
    private function getPendingContributions(int $page, int $perPage): \Vinspe\Support\PaginatedResult
    {
        return $this->contributionService->getPending($page, $perPage);
    }

    // -------------------------------------------------------------------------
    // Argument schemas
    // -------------------------------------------------------------------------

    /**
     * Argument schema for POST /contributions.
     *
     * @return array<string, array<string, mixed>>
     */
    private function submitArgs(): array
    {
        return [
            'object_type' => [
                'required'          => true,
                'type'              => 'string',
                'validate_callback' => static fn ($v) => in_array(
                    $v,
                    ['music_video', 'artist', 'director', 'studio'],
                    true,
                ),
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => 'Entity type: music_video, artist, director or studio.',
            ],
            'object_id' => [
                'required'          => false,
                'type'              => 'integer',
                'validate_callback' => static fn ($v) => $v === null || (is_numeric($v) && (int) $v > 0),
                'sanitize_callback' => static fn ($v) => $v !== null ? absint($v) : null,
                'description'       => 'ID of the existing entity to edit; omit for new-entity proposals.',
            ],
            'payload' => [
                'required'          => true,
                'type'              => 'object',
                'description'       => 'Proposed data for the entity (key/value pairs).',
            ],
        ];
    }

    /**
     * Argument schema for the {id} URL parameter.
     *
     * @return array<string, array<string, mixed>>
     */
    private function idArg(): array
    {
        return [
            'id' => [
                'required'          => true,
                'type'              => 'integer',
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
                'description'       => 'Contribution ID.',
            ],
        ];
    }

    /**
     * Argument schema for POST /contributions/{id}/reject.
     *
     * @return array<string, array<string, mixed>>
     */
    private function rejectArgs(): array
    {
        return [
            'reason' => [
                'required'          => false,
                'type'              => 'string',
                'default'           => '',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => 'Human-readable reason for the rejection.',
            ],
        ];
    }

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
                'type'              => 'integer',
                'default'           => 1,
                'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v >= 1,
                'sanitize_callback' => 'absint',
                'description'       => 'Page number (1-based).',
            ],
            'per_page' => [
                'required'          => false,
                'type'              => 'integer',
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

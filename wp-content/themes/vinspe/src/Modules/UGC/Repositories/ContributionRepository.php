<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Persistence layer for UGC contributions stored in `mv_contributions`.
 *
 * All queries use $wpdb->prepare() to prevent SQL injection.
 * Requirements: 6.1, 6.2, 6.5
 */
class ContributionRepository
{
    public function __construct(private readonly \wpdb $wpdb) {}

    // -------------------------------------------------------------------------
    // Reads
    // -------------------------------------------------------------------------

    /**
     * Find a single contribution by its primary key.
     *
     * @param int $id Contribution ID.
     * @return object|null Row object or null when not found.
     */
    public function findById(int $id): ?object
    {
        $table = $this->wpdb->prefix . 'mv_contributions';

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE id = %d LIMIT 1",
                $id
            )
        );

        return $row ?: null;
    }

    /**
     * Return a paginated list of contributions with status = 'pending',
     * ordered by created_at ASC (oldest first for the moderation queue).
     *
     * Requirement 6.2 — moderation queue accessible to Moderators.
     *
     * @param int $page    1-based page number.
     * @param int $perPage Items per page.
     * @return PaginatedResult
     */
    public function findPending(int $page = 1, int $perPage = 20): PaginatedResult
    {
        $table  = $this->wpdb->prefix . 'mv_contributions';
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE status = %s",
                'pending'
            )
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE status = %s ORDER BY created_at ASC LIMIT %d OFFSET %d",
                'pending',
                $perPage,
                $offset
            )
        );

        return new PaginatedResult(
            items:   $rows ?? [],
            total:   $total,
            page:    $page,
            perPage: $perPage,
        );
    }

    /**
     * Return a paginated list of contributions submitted by a specific user.
     *
     * Requirement 6.6 — user profile shows contribution history with status.
     *
     * @param int $userId  WordPress user ID.
     * @param int $page    1-based page number.
     * @param int $perPage Items per page.
     * @return PaginatedResult
     */
    public function findByUser(int $userId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $table  = $this->wpdb->prefix . 'mv_contributions';
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE user_id = %d",
                $userId
            )
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE user_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $userId,
                $perPage,
                $offset
            )
        );

        return new PaginatedResult(
            items:   $rows ?? [],
            total:   $total,
            page:    $page,
            perPage: $perPage,
        );
    }

    // -------------------------------------------------------------------------
    // Writes
    // -------------------------------------------------------------------------

    /**
     * Insert a new contribution and return its auto-increment ID.
     *
     * Requirement 6.1 — store contribution with user_id, object_type,
     * object_id (nullable for new-entity proposals), payload JSON and
     * initial status = 'pending'.
     *
     * @param int         $userId     WordPress user ID of the contributor.
     * @param string      $objectType One of: music_video, artist, director, studio.
     * @param int|null    $objectId   Existing entity ID; null for new-entity proposals.
     * @param array<mixed> $payload   Proposed data, serialised as JSON.
     * @return int Inserted row ID.
     * @throws \RuntimeException When the insert fails.
     */
    public function insert(
        int $userId,
        string $objectType,
        ?int $objectId,
        array $payload
    ): int {
        $table = $this->wpdb->prefix . 'mv_contributions';

        $result = $this->wpdb->insert(
            $table,
            [
                'user_id'     => $userId,
                'object_type' => $objectType,
                'object_id'   => $objectId,   // null is stored as SQL NULL
                'payload'     => wp_json_encode($payload),
                'status'      => 'pending',
                'created_at'  => current_time('mysql', true),
            ],
            ['%d', '%s', '%d', '%s', '%s', '%s']
        );

        if ($result === false) {
            throw new \RuntimeException(
                'ContributionRepository::insert failed: ' . $this->wpdb->last_error
            );
        }

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Update the status of a contribution (approve or reject).
     *
     * Sets reviewed_at = NOW() and optionally records the moderator ID and
     * rejection reason.
     *
     * Requirements 6.3, 6.4 — approve/reject workflow with reason storage.
     *
     * @param int         $id              Contribution ID.
     * @param string      $status          New status: 'approved' or 'rejected'.
     * @param int|null    $moderatorId     WordPress user ID of the moderator.
     * @param string|null $rejectionReason Human-readable reason (for rejections).
     * @return bool True on success, false when no rows were updated.
     */
    public function updateStatus(
        int $id,
        string $status,
        ?int $moderatorId = null,
        ?string $rejectionReason = null
    ): bool {
        $table = $this->wpdb->prefix . 'mv_contributions';

        $data   = ['status' => $status, 'reviewed_at' => current_time('mysql', true)];
        $format = ['%s', '%s'];

        if ($moderatorId !== null) {
            $data['moderator_id'] = $moderatorId;
            $format[]             = '%d';
        }

        if ($rejectionReason !== null) {
            $data['rejection_reason'] = $rejectionReason;
            $format[]                 = '%s';
        }

        $rows = $this->wpdb->update(
            $table,
            $data,
            ['id' => $id],
            $format,
            ['%d']
        );

        return $rows !== false && $rows > 0;
    }

    /**
     * Attach the created entity ID to a contribution that started as a
     * new-entity proposal.
     *
     * Requirement 6.1 allows object_id to be null for creations; after a
     * moderator approves and the entity is created, keeping this backlink makes
     * the audit trail traceable.
     */
    public function assignObjectId(int $id, int $objectId): bool
    {
        $table = $this->wpdb->prefix . 'mv_contributions';

        $rows = $this->wpdb->update(
            $table,
            ['object_id' => $objectId],
            ['id' => $id],
            ['%d'],
            ['%d']
        );

        return $rows !== false;
    }
}

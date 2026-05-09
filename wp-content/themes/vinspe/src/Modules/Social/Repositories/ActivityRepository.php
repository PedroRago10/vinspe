<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Manages activity events stored in mv_activity and the social feed
 * built by joining mv_activity with mv_follows.
 *
 * Requirements: 4.3, 4.4, 4.5, 12.4
 */
class ActivityRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function activityTable(): string
    {
        return $this->wpdb->prefix . 'mv_activity';
    }

    private function followsTable(): string
    {
        return $this->wpdb->prefix . 'mv_follows';
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Record a new activity event and return its auto-increment ID.
     *
     * Returns 0 on failure.
     *
     * Requirement 4.5
     */
    public function insert(
        int $actorId,
        string $actionType,
        string $objectType,
        int $objectId,
        ?int $targetId = null,
    ): int {
        $result = $this->wpdb->insert(
            $this->activityTable(),
            [
                'actor_id'    => $actorId,
                'action_type' => $actionType,
                'object_type' => $objectType,
                'object_id'   => $objectId,
                'target_id'   => $targetId,
                'created_at'  => current_time('mysql', true),
            ],
            ['%d', '%s', '%s', '%d', $targetId !== null ? '%d' : 'NULL', '%s'],
        );

        if ($result === false) {
            return 0;
        }

        return (int) $this->wpdb->insert_id;
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Return a paginated list of activity events produced by a specific actor,
     * ordered chronologically descending.
     */
    public function findByActor(
        int $actorId,
        int $page = 1,
        int $perPage = 20,
    ): PaginatedResult {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);
        $offset  = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE actor_id = %d',
                $this->activityTable(),
                $actorId,
            )
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                'SELECT * FROM %i
                 WHERE actor_id = %d
                 ORDER BY created_at DESC
                 LIMIT %d OFFSET %d',
                $this->activityTable(),
                $actorId,
                $perPage,
                $offset,
            )
        );

        return new PaginatedResult(
            items:   $rows ?: [],
            total:   $total,
            page:    $page,
            perPage: $perPage,
        );
    }

    /**
     * Return a paginated activity feed for $userId containing events from all
     * users that $userId follows, ordered chronologically descending.
     *
     * Uses a JOIN between mv_activity and mv_follows so only followed actors
     * appear in the feed.
     *
     * Requirement 4.3, 4.4
     */
    public function findFeedForUser(
        int $userId,
        int $page = 1,
        int $perPage = 20,
    ): PaginatedResult {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);
        $offset  = ($page - 1) * $perPage;

        $activityTable = $this->activityTable();
        $followsTable  = $this->followsTable();

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*)
                 FROM %i AS a
                 INNER JOIN %i AS f
                         ON f.followed_id = a.actor_id
                        AND f.follower_id = %d',
                $activityTable,
                $followsTable,
                $userId,
            )
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                'SELECT a.*
                 FROM %i AS a
                 INNER JOIN %i AS f
                         ON f.followed_id = a.actor_id
                        AND f.follower_id = %d
                 ORDER BY a.created_at DESC
                 LIMIT %d OFFSET %d',
                $activityTable,
                $followsTable,
                $userId,
                $perPage,
                $offset,
            )
        );

        return new PaginatedResult(
            items:   $rows ?: [],
            total:   $total,
            page:    $page,
            perPage: $perPage,
        );
    }
}

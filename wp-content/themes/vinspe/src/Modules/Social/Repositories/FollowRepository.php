<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Repositories;

/**
 * Manages follow relationships between users stored in mv_follows.
 *
 * Requirements: 4.1, 4.2
 */
class FollowRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_follows';
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert a follow relationship.
     *
     * Returns false when the relationship already exists (duplicate key).
     *
     * Requirement 4.1
     */
    public function insert(int $followerId, int $followedId): bool
    {
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                'INSERT IGNORE INTO %i (follower_id, followed_id, created_at)
                 VALUES (%d, %d, NOW())',
                $this->table(),
                $followerId,
                $followedId,
            )
        );

        return $result !== false && (int) $result > 0;
    }

    /**
     * Remove a follow relationship.
     *
     * Returns true when a row was actually deleted.
     *
     * Requirement 4.2
     */
    public function delete(int $followerId, int $followedId): bool
    {
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                'DELETE FROM %i WHERE follower_id = %d AND followed_id = %d',
                $this->table(),
                $followerId,
                $followedId,
            )
        );

        return $result !== false && (int) $result > 0;
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Count the number of users following $userId.
     */
    public function countFollowers(int $userId): int
    {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE followed_id = %d',
                $this->table(),
                $userId,
            )
        );

        return (int) $count;
    }

    /**
     * Count the number of users that $userId is following.
     */
    public function countFollowing(int $userId): int
    {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE follower_id = %d',
                $this->table(),
                $userId,
            )
        );

        return (int) $count;
    }

    /**
     * Check whether $followerId already follows $followedId.
     */
    public function existsFollow(int $followerId, int $followedId): bool
    {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE follower_id = %d AND followed_id = %d',
                $this->table(),
                $followerId,
                $followedId,
            )
        );

        return (int) $count > 0;
    }
}

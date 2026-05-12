<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Repositories;

/**
 * Manages likes on Music_Videos, Reviews and Playlists stored in mv_likes.
 *
 * Requirements: 4.6, 4.7, 4.9
 */
class LikeRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_likes';
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert a like for the given user/object combination.
     *
     * Returns false when the like already exists (duplicate key — IGNORE).
     *
     * Requirement 4.6
     */
    public function insert(int $userId, string $objectType, int $objectId): bool
    {
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                'INSERT IGNORE INTO `%i` (user_id, object_type, object_id, created_at)
                 VALUES (%d, %s, %d, NOW())',
                $this->table(),
                $userId,
                $objectType,
                $objectId,
            )
        );

        return $result !== false && (int) $result > 0;
    }

    /**
     * Remove a like for the given user/object combination.
     *
     * Returns true when a row was actually deleted.
     *
     * Requirement 4.7
     */
    public function delete(int $userId, string $objectType, int $objectId): bool
    {
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                'DELETE FROM `%i` WHERE user_id = %d AND object_type = %s AND object_id = %d',
                $this->table(),
                $userId,
                $objectType,
                $objectId,
            )
        );

        return $result !== false && (int) $result > 0;
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Count the total number of likes for a given object.
     *
     * Requirement 4.9
     */
    public function countByObject(string $objectType, int $objectId): int
    {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*) FROM `%i` WHERE object_type = %s AND object_id = %d',
                $this->table(),
                $objectType,
                $objectId,
            )
        );

        return (int) $count;
    }

    /**
     * Check whether $userId has already liked the given object.
     */
    public function existsLike(int $userId, string $objectType, int $objectId): bool
    {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SELECT COUNT(*) FROM `%i`
                 WHERE user_id = %d AND object_type = %s AND object_id = %d',
                $this->table(),
                $userId,
                $objectType,
                $objectId,
            )
        );

        return (int) $count > 0;
    }
}

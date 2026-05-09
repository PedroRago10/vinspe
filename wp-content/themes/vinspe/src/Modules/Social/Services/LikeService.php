<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Services;

use Vinspe\Modules\Social\Repositories\LikeRepository;

/**
 * Handles like/unlike operations on Music_Videos, Reviews and Lists.
 *
 * Increments/decrements the denormalized like_count column on the target
 * object table whenever a like is added or removed.
 *
 * Requirements: 4.6, 4.7, 4.8
 */
class LikeService
{
    /** Maps object_type values to their respective table names. */
    private const TABLE_MAP = [
        'music_video' => 'mv_music_videos',
        'review'      => 'mv_reviews',
        'list'        => 'mv_lists',
        'playlist'    => 'mv_lists',
    ];

    public function __construct(
        private readonly LikeRepository $likeRepo,
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Like an object on behalf of a user.
     *
     * Inserts a row in mv_likes via INSERT IGNORE, so duplicate likes are
     * silently discarded. When a new like is actually inserted the denormalized
     * like_count on the target table is incremented by 1.
     *
     * Returns true when the like was inserted, false when it already existed.
     *
     * Requirements: 4.6, 4.8
     */
    public function like(int $userId, string $objectType, int $objectId): bool
    {
        $inserted = $this->likeRepo->insert($userId, $objectType, $objectId);

        if ($inserted) {
            $this->incrementLikeCount($objectType, $objectId);
        }

        return $inserted;
    }

    /**
     * Remove a like on behalf of a user.
     *
     * Deletes the row from mv_likes. When a row was actually deleted the
     * denormalized like_count on the target table is decremented by 1,
     * floored at 0 to prevent negative values.
     *
     * Returns true when the unlike was successful (row existed and was removed),
     * false when the user had not liked the object.
     *
     * Requirements: 4.7, 4.8
     */
    public function unlike(int $userId, string $objectType, int $objectId): bool
    {
        $deleted = $this->likeRepo->delete($userId, $objectType, $objectId);

        if ($deleted) {
            $this->decrementLikeCount($objectType, $objectId);
        }

        return $deleted;
    }

    /**
     * Check whether a user has already liked a given object.
     *
     * Delegates directly to the repository.
     */
    public function hasLiked(int $userId, string $objectType, int $objectId): bool
    {
        return $this->likeRepo->existsLike($userId, $objectType, $objectId);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Increment like_count by 1 on the target object table.
     *
     * Requirement 4.8
     */
    private function incrementLikeCount(string $objectType, int $objectId): void
    {
        $table = $this->resolveTable($objectType);

        if ($table === null) {
            return;
        }

        $this->wpdb->query(
            $this->wpdb->prepare(
                'UPDATE %i SET like_count = like_count + 1 WHERE id = %d',
                $this->wpdb->prefix . $table,
                $objectId,
            )
        );
    }

    /**
     * Decrement like_count by 1 on the target object table, floored at 0.
     *
     * Uses GREATEST(like_count - 1, 0) to prevent the counter from going
     * negative due to any data inconsistency.
     *
     * Requirement 4.8
     */
    private function decrementLikeCount(string $objectType, int $objectId): void
    {
        $table = $this->resolveTable($objectType);

        if ($table === null) {
            return;
        }

        $this->wpdb->query(
            $this->wpdb->prepare(
                'UPDATE %i SET like_count = GREATEST(like_count - 1, 0) WHERE id = %d',
                $this->wpdb->prefix . $table,
                $objectId,
            )
        );
    }

    /**
     * Resolve the bare table name (without prefix) for a given object type.
     *
     * Returns null for unknown object types so callers can skip the update
     * gracefully.
     */
    private function resolveTable(string $objectType): ?string
    {
        return self::TABLE_MAP[$objectType] ?? null;
    }
}

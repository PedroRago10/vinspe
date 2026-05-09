<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Services;

use Vinspe\Modules\Social\Repositories\ActivityRepository;
use Vinspe\Modules\Social\Repositories\FollowRepository;

/**
 * Orchestrates follow/unfollow operations between users.
 *
 * Responsibilities:
 *  - Persist follow relationships via FollowRepository.
 *  - Record activity feed events via ActivityRepository.
 *  - Fire WordPress hooks so other modules can react (e.g. FeedService).
 *
 * Requirements: 4.1, 4.2
 */
class FollowService
{
    public function __construct(
        private readonly FollowRepository  $followRepo,
        private readonly ActivityRepository $activityRepo,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Make $followerId follow $followedId.
     *
     * Inserts a row in mv_follows and, on success, records an activity event
     * in mv_activity and fires the `mvp/followed_user` WordPress action.
     *
     * Returns true when the relationship was created, false when it already
     * existed (idempotent — no error is thrown).
     *
     * Requirement 4.1
     */
    public function follow(int $followerId, int $followedId): bool
    {
        $inserted = $this->followRepo->insert($followerId, $followedId);

        if (!$inserted) {
            // Relationship already exists — nothing to do.
            return false;
        }

        // Record the activity event so the feed can surface it.
        // action_type = 'followed_user', object_type = 'user', object_id = followedId,
        // target_id   = followedId  (the user being followed).
        $this->activityRepo->insert(
            actorId:    $followerId,
            actionType: 'followed_user',
            objectType: 'user',
            objectId:   $followedId,
            targetId:   $followedId,
        );

        // Allow other modules (e.g. notification system) to react.
        do_action('mvp/followed_user', $followerId, $followedId);

        return true;
    }

    /**
     * Make $followerId unfollow $followedId.
     *
     * Removes the row from mv_follows.
     *
     * Returns true when a row was deleted, false when the relationship did not
     * exist (idempotent — no error is thrown).
     *
     * Requirement 4.2
     */
    public function unfollow(int $followerId, int $followedId): bool
    {
        return $this->followRepo->delete($followerId, $followedId);
    }

    /**
     * Check whether $followerId is currently following $followedId.
     *
     * Delegates entirely to FollowRepository::existsFollow().
     */
    public function isFollowing(int $followerId, int $followedId): bool
    {
        return $this->followRepo->existsFollow($followerId, $followedId);
    }
}

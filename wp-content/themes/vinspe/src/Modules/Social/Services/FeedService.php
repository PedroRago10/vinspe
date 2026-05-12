<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Services;

use Vinspe\Modules\Social\Repositories\ActivityRepository;
use Vinspe\Modules\Social\Repositories\FollowRepository;
use Vinspe\Support\CacheManager;
use Vinspe\Support\PaginatedResult;

/**
 * Manages the activity feed: publishing events and retrieving paginated feeds.
 *
 * Responsibilities:
 *  - Persist activity events to mv_activity via ActivityRepository.
 *  - Register WordPress action hooks so domain events (review published,
 *    playlist add, favorited, followed user) are automatically recorded.
 *  - Expose a paginated feed for a given user (events from followed actors).
 *  - Cache feed results for users with more than 500 follows (TTL 5 min).
 *
 * Requirements: 4.3, 4.4, 4.5, 11.1, 11.2, 11.7
 */
class FeedService
{
    /** Cache group for activity feed results. */
    private const CACHE_GROUP = 'mvp_feed';

    /** TTL in seconds for cached feed pages (5 minutes). */
    private const CACHE_TTL = 300;

    /**
     * Minimum number of follows required to activate feed caching.
     * Users with a large social graph benefit most from caching.
     *
     * Requirement 11.1 — Cache-first reads for high-traffic users.
     */
    private const CACHE_FOLLOW_THRESHOLD = 500;

    public function __construct(
        private readonly ActivityRepository $activityRepo,
        private readonly FollowRepository   $followRepo,
        private readonly CacheManager       $cache,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Record a new activity event and return the new activity ID.
     *
     * Delegates persistence entirely to ActivityRepository::insert().
     * Returns 0 when the insert fails.
     *
     * Requirement 4.5
     */
    public function publish(
        int $actorId,
        string $actionType,
        string $objectType,
        int $objectId,
        ?int $targetId = null,
    ): int {
        return $this->activityRepo->insert(
            actorId:    $actorId,
            actionType: $actionType,
            objectType: $objectType,
            objectId:   $objectId,
            targetId:   $targetId,
        );
    }

    /**
     * Return a paginated activity feed for $userId.
     *
     * The feed contains events produced by all users that $userId follows,
     * ordered chronologically descending (newest first), with 20 items per
     * page by default.
     *
     * For users with more than {@see self::CACHE_FOLLOW_THRESHOLD} follows the
     * result is served from the object cache (TTL 5 min) to reduce DB load.
     * Cache operations degrade gracefully — a cache failure falls back to a
     * direct DB query without throwing.
     *
     * Requirements: 4.3, 4.4, 11.1, 11.7
     */
    public function getFeedForUser(
        int $userId,
        int $page = 1,
        int $perPage = 20,
    ): PaginatedResult {
        // Only cache feeds for users with a large social graph (Req. 11.1).
        try {
            $followingCount = $this->followRepo->countFollowing($userId);
        } catch (\Throwable) {
            // Graceful degradation: if follow count cannot be determined,
            // skip caching and query the DB directly (Req. 11.7).
            return $this->activityRepo->findFeedForUser($userId, $page, $perPage);
        }

        if ($followingCount <= self::CACHE_FOLLOW_THRESHOLD) {
            return $this->activityRepo->findFeedForUser($userId, $page, $perPage);
        }

        $cacheKey = sprintf('feed:%d:p:%d:pp:%d', $userId, $page, $perPage);

        return $this->cache->remember(
            $cacheKey,
            self::CACHE_GROUP,
            self::CACHE_TTL,
            fn (): PaginatedResult => $this->activityRepo->findFeedForUser($userId, $page, $perPage),
        );
    }

    /**
     * Invalidate the cached feed pages for a given user.
     *
     * Called after a new activity event is published so that the user's
     * followers see fresh data on their next request.
     *
     * Requirement 11.2 — Automatic cache invalidation on data changes.
     *
     * @param int $userId The actor whose feed cache should be flushed.
     */
    public function invalidateFeedCache(int $userId): void
    {
        try {
            $this->cache->flushGroup(self::CACHE_GROUP);
        } catch (\Throwable) {
            // Graceful degradation: log but do not throw (Req. 11.7).
            error_log(sprintf(
                '[FeedService] Failed to flush feed cache for user #%d.',
                $userId,
            ));
        }
    }

    /**
     * Register WordPress action hooks that automatically publish feed events
     * when domain actions occur elsewhere in the platform.
     *
     * Hook signatures (must match the do_action() calls in other services):
     *
     *   mvp/review_published  ($userId, $mvId)
     *   mvp/playlist_add      ($playlistId, $mvId, $userId)
     *   mvp/favorited         ($userId, $mvId)
     *   mvp/followed_user     ($followerId, $followedId)
     *
     * Requirement 4.4
     */
    public function registerHooks(): void
    {
        // A user published a review for a music video.
        add_action(
            'mvp/review_published',
            function (int $userId, int $mvId): void {
                $this->publish(
                    actorId:    $userId,
                    actionType: 'review_published',
                    objectType: 'review',
                    objectId:   $mvId,
                );
            },
            10,
            2,
        );

        // A music video was added to a playlist.
        add_action(
            'mvp/playlist_add',
            function (int $playlistId, int $mvId, int $userId): void {
                $this->publish(
                    actorId:    $userId,
                    actionType: 'playlist_add',
                    objectType: 'music_video',
                    objectId:   $mvId,
                    targetId:   $playlistId,
                );
            },
            10,
            3,
        );

        // A user marked a music video as favourite.
        add_action(
            'mvp/favorited',
            function (int $userId, int $mvId): void {
                $this->publish(
                    actorId:    $userId,
                    actionType: 'favorited',
                    objectType: 'music_video',
                    objectId:   $mvId,
                );
            },
            10,
            2,
        );

        // A user followed another user.
        add_action(
            'mvp/followed_user',
            function (int $followerId, int $followedId): void {
                $this->publish(
                    actorId:    $followerId,
                    actionType: 'followed_user',
                    objectType: 'user',
                    objectId:   $followedId,
                    targetId:   $followedId,
                );
            },
            10,
            2,
        );
    }
}

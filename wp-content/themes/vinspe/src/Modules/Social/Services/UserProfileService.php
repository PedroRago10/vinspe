<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Services;

use Vinspe\Modules\Reviews\Repositories\ReviewRepository;
use Vinspe\Modules\Social\Repositories\FollowRepository;

/**
 * Aggregates public profile data for a given user from multiple repositories.
 *
 * Responsibilities:
 *  - Combine follower/following counts from FollowRepository.
 *  - Fetch total review count from ReviewRepository.
 *  - Attach the WordPress user object via get_userdata().
 *
 * Requirements: 4.12
 */
class UserProfileService
{
    public function __construct(
        private readonly FollowRepository $followRepo,
        private readonly ReviewRepository $reviewRepo,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Return an aggregated profile array for the given user.
     *
     * Keys returned:
     *   'user_id'         => int          — the requested user ID
     *   'follower_count'  => int          — number of users following this user
     *   'following_count' => int          — number of users this user follows
     *   'review_count'    => int          — total reviews submitted by this user
     *   'wp_user'         => \WP_User|false — WordPress user object (false if not found)
     *
     * Requirement 4.12
     *
     * @return array{
     *     user_id: int,
     *     follower_count: int,
     *     following_count: int,
     *     review_count: int,
     *     wp_user: \WP_User|false,
     * }
     */
    public function getProfile(int $userId): array
    {
        return [
            'user_id'         => $userId,
            'follower_count'  => $this->followRepo->countFollowers($userId),
            'following_count' => $this->followRepo->countFollowing($userId),
            'review_count'    => $this->reviewRepo->countByUser($userId),
            'wp_user'         => get_userdata($userId),
        ];
    }
}

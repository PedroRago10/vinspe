<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Services;

use Vinspe\Modules\Playlists\Repositories\FavoriteRepository;
use Vinspe\Support\PaginatedResult;

/**
 * Service for managing user favorites (mv_favorites table).
 *
 * Orchestrates FavoriteRepository and fires WordPress action hooks after
 * successful write operations so that other modules (e.g. Social/FeedService)
 * can react to favorite events.
 *
 * Requirement 5.5 — When a user marks a Music_Video as favorite, the Platform
 *                   SHALL store the favorite in mv_favorites with user_id,
 *                   music_video_id and timestamp.
 * Requirement 5.6 — The Platform SHALL display the user's favorites list
 *                   ordered by date of addition descending, paginated at 20
 *                   items per page.
 */
final class FavoriteService
{
    public function __construct(
        private readonly FavoriteRepository $favoriteRepo,
    ) {}

    /**
     * Add a music video to the user's favorites.
     *
     * Delegates the INSERT IGNORE to FavoriteRepository::insert(). When the
     * record is new (inserted = true) the WordPress hook 'mvp/favorited' is
     * fired so that FeedService and other listeners can react.
     *
     * Returns true when the favorite was added, false when it already existed.
     *
     * Requirement 5.5 — Favorite stored in mv_favorites; hook fired on success.
     *
     * @param int $userId WP user ID.
     * @param int $mvId   Music video primary key.
     *
     * @return bool True when a new favorite was created, false when already favorited.
     */
    public function addFavorite(int $userId, int $mvId): bool
    {
        $inserted = $this->favoriteRepo->insert($userId, $mvId);

        if ($inserted) {
            /**
             * Fired after a user successfully favorites a music video.
             *
             * @param int $userId WP user ID.
             * @param int $mvId   Music video primary key.
             */
            do_action('mvp/favorited', $userId, $mvId);
        }

        return $inserted;
    }

    /**
     * Remove a music video from the user's favorites.
     *
     * Delegates directly to FavoriteRepository::delete().
     *
     * Requirement 5.5 — Favorites stored in mv_favorites.
     *
     * @param int $userId WP user ID.
     * @param int $mvId   Music video primary key.
     *
     * @return bool True when the favorite was removed, false when it did not exist.
     */
    public function removeFavorite(int $userId, int $mvId): bool
    {
        return $this->favoriteRepo->delete($userId, $mvId);
    }

    /**
     * Return a paginated list of the user's favorites ordered by added_at DESC.
     *
     * Delegates directly to FavoriteRepository::findByUser().
     *
     * Requirement 5.6 — Favorites list ordered by date of addition descending,
     * paginated at 20 items per page.
     *
     * @param int $userId  WP user ID.
     * @param int $page    1-based page number (default 1).
     * @param int $perPage Number of items per page (default 20).
     *
     * @return PaginatedResult
     */
    public function getFavorites(int $userId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        return $this->favoriteRepo->findByUser($userId, $page, $perPage);
    }

    public function countForMusicVideo(int $mvId): int
    {
        return $this->favoriteRepo->countByMusicVideo($mvId);
    }
}

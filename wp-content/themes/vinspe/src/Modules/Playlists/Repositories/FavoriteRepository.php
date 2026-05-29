<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Repository for the mv_favorites custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 *
 * Requirement 5.5 — Favorites stored in mv_favorites with user_id,
 *                   music_video_id and timestamp.
 * Requirement 5.6 — Favorites list ordered by added_at DESC with pagination
 *                   of 20 items per page.
 * Requirement 12.4 — Prepared statements for all custom SQL.
 */
final class FavoriteRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Table helper
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_favorites';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Check whether a user has already favorited a music video.
     *
     * Requirement 5.5 — Favorites stored in mv_favorites.
     *
     * @param int $userId       WP user ID.
     * @param int $musicVideoId Music video primary key.
     *
     * @return bool True when the favorite record exists.
     */
    public function exists(int $userId, int $musicVideoId): bool
    {
        $table = $this->table();

        $count = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}`
                 WHERE user_id = %d AND music_video_id = %d",
                $userId,
                $musicVideoId,
            ),
        );

        return $count > 0;
    }

    public function countByMusicVideo(int $musicVideoId): int
    {
        $table = $this->table();

        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE music_video_id = %d",
                $musicVideoId,
            ),
        );
    }

    /**
     * Return a paginated list of favorites for a user, ordered by added_at DESC.
     *
     * Requirement 5.6 — Favorites list ordered by date of addition descending,
     * paginated at 20 items per page.
     *
     * @param int $userId  WP user ID.
     * @param int $page    1-based page number.
     * @param int $perPage Number of items per page (default 20).
     *
     * @return PaginatedResult
     */
    public function findByUser(int $userId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $table  = $this->table();
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE user_id = %d",
                $userId,
            ),
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}`
                 WHERE user_id = %d
                 ORDER BY added_at DESC
                 LIMIT %d OFFSET %d",
                $userId,
                $perPage,
                $offset,
            ),
        );

        return new PaginatedResult(
            items: $rows ?? [],
            total: $total,
            page: $page,
            perPage: $perPage,
        );
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert a favorite record using INSERT IGNORE to handle duplicates silently.
     *
     * Returns true when a new row was inserted, false when the record already
     * existed (INSERT IGNORE suppresses the duplicate-key error).
     *
     * Requirement 5.5 — Favorites stored in mv_favorites with user_id,
     * music_video_id and timestamp.
     *
     * @param int $userId       WP user ID.
     * @param int $musicVideoId Music video primary key.
     *
     * @return bool True when a new row was inserted, false when already exists.
     */
    public function insert(int $userId, int $musicVideoId): bool
    {
        $table = $this->table();

        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                "INSERT IGNORE INTO `{$table}` (user_id, music_video_id) VALUES (%d, %d)",
                $userId,
                $musicVideoId,
            ),
        );

        // $result is the number of affected rows; 0 means the row already existed.
        return $result !== false && (int) $result > 0;
    }

    /**
     * Delete a favorite record.
     *
     * Returns true when a row was removed, false when the record did not exist.
     *
     * Requirement 5.5 — Favorites stored in mv_favorites.
     *
     * @param int $userId       WP user ID.
     * @param int $musicVideoId Music video primary key.
     *
     * @return bool True when a row was deleted.
     */
    public function delete(int $userId, int $musicVideoId): bool
    {
        $table = $this->table();

        $affected = $this->wpdb->delete(
            $table,
            [
                'user_id'        => $userId,
                'music_video_id' => $musicVideoId,
            ],
            ['%d', '%d'],
        );

        return $affected !== false && $affected > 0;
    }
}

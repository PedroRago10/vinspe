<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Repository for the mv_playlists custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * Requirement 5.1, 5.7, 5.8, 12.4 — Playlist storage, visibility rules and
 * prepared statements for all custom SQL.
 */
final class PlaylistRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Table helper
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_playlists';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Find a single playlist by its primary key.
     *
     * Returns null when the record does not exist.
     *
     * Requirement 5.1 — Playlist stored in mv_playlists.
     */
    public function findById(int $id): ?object
    {
        $table = $this->table();

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE id = %d LIMIT 1",
                $id,
            ),
        );

        return $row ?: null;
    }

    /**
     * Return a paginated list of public playlists belonging to a specific user.
     *
     * Requirement 5.7 — Public playlists are indexed for discovery.
     * Requirement 5.8 — Private playlists are restricted to the owner.
     *
     * @param int $userId  The WP user ID of the playlist owner.
     * @param int $page    1-based page number.
     * @param int $perPage Number of items per page.
     */
    public function findPublicByUser(int $userId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $table  = $this->table();
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE user_id = %d AND visibility = 'public'",
                $userId,
            ),
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}`
                 WHERE user_id = %d AND visibility = 'public'
                 ORDER BY created_at DESC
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

    /**
     * Return a paginated list of all public playlists across all users.
     *
     * Requirement 5.7 — Public playlists are indexed for discovery.
     *
     * @param int $page    1-based page number.
     * @param int $perPage Number of items per page.
     */
    public function findAll(int $page = 1, int $perPage = 20): PaginatedResult
    {
        $table  = $this->table();
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            "SELECT COUNT(*) FROM `{$table}` WHERE visibility = 'public'",
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}`
                 WHERE visibility = 'public'
                 ORDER BY created_at DESC
                 LIMIT %d OFFSET %d",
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
     * Insert or update a playlist record.
     *
     * When $playlist->id is set and greater than 0 an UPDATE is performed;
     * otherwise an INSERT is executed and the new auto-increment ID is returned.
     *
     * Requirement 5.1 — Playlist stored with user_id, title, description,
     * visibility, thumbnail and timestamps.
     *
     * @param object $playlist A plain object or DTO with playlist fields.
     *
     * @return int The ID of the inserted or updated record.
     */
    public function save(object $playlist): int
    {
        $table = $this->table();

        $data = [
            'user_id'       => (int) ($playlist->user_id ?? 0),
            'title'         => (string) ($playlist->title ?? ''),
            'description'   => isset($playlist->description) ? (string) $playlist->description : null,
            'visibility'    => in_array($playlist->visibility ?? '', ['public', 'private'], true)
                                   ? $playlist->visibility
                                   : 'public',
            'thumbnail_url' => isset($playlist->thumbnail_url) ? (string) $playlist->thumbnail_url : null,
        ];

        $formats = ['%d', '%s', '%s', '%s', '%s'];

        if (!empty($playlist->id) && (int) $playlist->id > 0) {
            $this->wpdb->update(
                $table,
                $data,
                ['id' => (int) $playlist->id],
                $formats,
                ['%d'],
            );

            return (int) $playlist->id;
        }

        $this->wpdb->insert($table, $data, $formats);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Delete a playlist by its primary key.
     *
     * Cascading deletes on mv_playlist_items are handled by the FK constraint
     * defined in the DDL (ON DELETE CASCADE).
     *
     * @param int $id The playlist primary key.
     *
     * @return bool True when a row was deleted, false when not found.
     */
    public function delete(int $id): bool
    {
        $table = $this->table();

        $affected = $this->wpdb->delete(
            $table,
            ['id' => $id],
            ['%d'],
        );

        return $affected !== false && $affected > 0;
    }
}

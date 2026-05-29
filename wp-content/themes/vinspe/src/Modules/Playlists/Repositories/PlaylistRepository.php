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
     * Return a paginated list of playlists owned by a specific user.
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
     * @param int    $page    1-based page number.
     * @param int    $perPage Number of items per page.
     * @param string $order   'recent' (created_at DESC) or 'popular' (item_count DESC).
     */
    public function findAll(int $page = 1, int $perPage = 20, string $order = 'recent'): PaginatedResult
    {
        $table  = $this->table();
        $offset = ($page - 1) * $perPage;
        $orderSql = $order === 'popular' ? 'item_count DESC, created_at DESC' : 'created_at DESC';

        $total = (int) $this->wpdb->get_var(
            "SELECT COUNT(*) FROM `{$table}` WHERE visibility = 'public'",
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT p.*, u.display_name AS author_name, u.user_login AS author_slug,
                        um.meta_value AS author_avatar_url
                 FROM `{$table}` p
                 INNER JOIN {$this->wpdb->users} u ON u.ID = p.user_id
                 LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
                 WHERE p.visibility = 'public'
                 ORDER BY p.{$orderSql}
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

    /**
     * Find a single playlist by its slug.
     */
    public function findBySlug(string $slug): ?object
    {
        $table = $this->table();

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT p.*, u.display_name AS author_name, u.user_login AS author_slug,
                        um.meta_value AS author_avatar_url
                 FROM `{$table}` p
                 INNER JOIN {$this->wpdb->users} u ON u.ID = p.user_id
                 LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
                 WHERE p.slug = %s LIMIT 1",
                $slug,
            ),
        );

        return $row ?: null;
    }

    /**
     * Return public playlists from users that $followerId follows (social feed).
     *
     * @param int    $followerId WP user ID of the logged-in user.
     * @param int    $page       1-based page number.
     * @param int    $perPage    Items per page.
     */
    public function findSocialFeed(int $followerId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $table     = $this->table();
        $follows   = $this->wpdb->prefix . 'mv_follows';
        $offset    = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` p
                 INNER JOIN `{$follows}` f ON f.followed_id = p.user_id AND f.follower_id = %d
                 WHERE p.visibility = 'public'",
                $followerId,
            ),
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT p.*, u.display_name AS author_name, u.user_login AS author_slug,
                        um.meta_value AS author_avatar_url
                 FROM `{$table}` p
                 INNER JOIN `{$follows}` f ON f.followed_id = p.user_id AND f.follower_id = %d
                 INNER JOIN {$this->wpdb->users} u ON u.ID = p.user_id
                 LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
                 WHERE p.visibility = 'public'
                 ORDER BY p.updated_at DESC
                 LIMIT %d OFFSET %d",
                $followerId,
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
     * Generate a unique slug from a title.
     */
    public function generateSlug(string $title, int $excludeId = 0): string
    {
        $base = sanitize_title($title);
        if ($base === '') $base = 'lista';
        $slug = $base;
        $i    = 2;
        $table = $this->table();
        while (true) {
            $existing = (int) $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT id FROM `{$table}` WHERE slug = %s AND id != %d LIMIT 1",
                    $slug,
                    $excludeId,
                ),
            );
            if ($existing === 0) break;
            $slug = $base . '-' . $i++;
        }
        return $slug;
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
            'slug'          => (string) ($playlist->slug ?? ''),
            'description'   => isset($playlist->description) ? (string) $playlist->description : null,
            'visibility'    => in_array($playlist->visibility ?? '', ['public', 'private'], true)
                                   ? $playlist->visibility
                                   : 'public',
            'thumbnail_url' => isset($playlist->thumbnail_url) ? (string) $playlist->thumbnail_url : null,
        ];

        $formats = ['%d', '%s', '%s', '%s', '%s', '%s'];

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

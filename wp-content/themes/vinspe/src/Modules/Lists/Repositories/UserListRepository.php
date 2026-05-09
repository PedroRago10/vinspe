<?php

declare(strict_types=1);

namespace Vinspe\Modules\Lists\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Repository for the mv_lists custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * Requirement 5.1, 5.7, 5.8, 12.4 — List storage, visibility rules and
 * prepared statements for all custom SQL.
 */
final class UserListRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Table helper
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_lists';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Find a single list by its primary key.
     *
     * Returns null when the record does not exist.
     *
     * Requirement 5.1 — List stored in mv_lists.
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
     * Return a paginated list of public lists belonging to a specific user.
     *
     * Requirement 5.7 — Public lists are indexed for discovery.
     * Requirement 5.8 — Private lists are restricted to the owner.
     *
     * @param int $userId  The WP user ID of the list owner.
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
     * Return a paginated list of all public lists across all users.
     *
     * Requirement 5.7 — Public lists are indexed for discovery.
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
     * Insert or update a list record.
     *
     * When $list->id is set and greater than 0 an UPDATE is performed;
     * otherwise an INSERT is executed and the new auto-increment ID is returned.
     *
     * Requirement 5.1 — List stored with user_id, title, description,
     * visibility, thumbnail and timestamps.
     *
     * @param object $list A plain object or DTO with list fields.
     *
     * @return int The ID of the inserted or updated record.
     */
    public function save(object $list): int
    {
        $table = $this->table();

        $data = [
            'user_id'       => (int) ($list->user_id ?? 0),
            'title'         => (string) ($list->title ?? ''),
            'description'   => isset($list->description) ? (string) $list->description : null,
            'visibility'    => in_array($list->visibility ?? '', ['public', 'private'], true)
                                   ? $list->visibility
                                   : 'public',
            'thumbnail_url' => isset($list->thumbnail_url) ? (string) $list->thumbnail_url : null,
        ];

        $formats = ['%d', '%s', '%s', '%s', '%s'];

        if (!empty($list->id) && (int) $list->id > 0) {
            $this->wpdb->update(
                $table,
                $data,
                ['id' => (int) $list->id],
                $formats,
                ['%d'],
            );

            return (int) $list->id;
        }

        $this->wpdb->insert($table, $data, $formats);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Delete a list by its primary key.
     *
     * Cascading deletes on mv_list_items are handled by the FK constraint
     * defined in the DDL (ON DELETE CASCADE).
     *
     * @param int $id The list primary key.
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

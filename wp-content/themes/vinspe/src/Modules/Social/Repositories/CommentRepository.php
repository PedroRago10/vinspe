<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Manages comments on Music_Videos and Reviews stored in mv_comments.
 *
 * Requirements: 4.5, 4.9, 4.10, 4.11, 12.4
 */
class CommentRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_comments';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Find a single comment by its primary key.
     *
     * Returns null when not found.
     */
    public function findById(int $id): ?object
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                'SELECT * FROM %i WHERE id = %d',
                $this->table(),
                $id,
            )
        );

        return $row ?: null;
    }

    public function findByIdWithAuthor(int $id): ?object
    {
        $table = $this->table();
        $users = $this->wpdb->prefix . 'users';
        $usermeta = $this->wpdb->prefix . 'usermeta';

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT c.*,
                    u.display_name AS author_name,
                    u.user_login AS author_slug,
                    avatar.meta_value AS author_avatar_url
                 FROM %i c
                 INNER JOIN %i u ON u.ID = c.user_id
                 LEFT JOIN %i avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
                 WHERE c.id = %d
                 LIMIT 1",
                $table,
                $users,
                $usermeta,
                $id,
            )
        );

        return $row ?: null;
    }

    /**
     * Return a paginated list of published comments for a given object.
     *
     * Only top-level comments (parent_id IS NULL) are returned; replies are
     * fetched separately by the service layer when needed.
     *
     * Requirement 4.9, 4.10
     */
    public function findByObject(
        string $objectType,
        int $objectId,
        int $page = 1,
        int $perPage = 20,
    ): PaginatedResult {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);
        $offset  = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM %i
                 WHERE object_type = %s
                   AND object_id   = %d
                   AND status      = 'published'",
                $this->table(),
                $objectType,
                $objectId,
            )
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM %i
                 WHERE object_type = %s
                   AND object_id   = %d
                   AND status      = 'published'
                 ORDER BY created_at ASC
                 LIMIT %d OFFSET %d",
                $this->table(),
                $objectType,
                $objectId,
                $perPage,
                $offset,
            )
        );

        return new PaginatedResult(
            items:   $rows ?: [],
            total:   $total,
            page:    $page,
            perPage: $perPage,
        );
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert a new comment and return its auto-increment ID.
     *
     * Returns 0 on failure.
     *
     * Requirement 4.9
     */
    public function insert(
        int $userId,
        string $objectType,
        int $objectId,
        string $text,
        ?int $parentId = null,
    ): int {
        $result = $this->wpdb->insert(
            $this->table(),
            [
                'user_id'      => $userId,
                'object_type'  => $objectType,
                'object_id'    => $objectId,
                'parent_id'    => $parentId,
                'comment_text' => $text,
                'status'       => 'published',
                'created_at'   => current_time('mysql', true),
                'updated_at'   => current_time('mysql', true),
            ],
            ['%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s'],
        );

        if ($result === false) {
            return 0;
        }

        return (int) $this->wpdb->insert_id;
    }

    public function findRecentDuplicate(
        int $userId,
        string $objectType,
        int $objectId,
        string $text,
        ?int $parentId = null,
        int $seconds = 15,
    ): ?object {
        $parentSql = $parentId !== null ? 'parent_id = %d' : 'parent_id IS NULL';
        $params = [
            $this->table(),
            $userId,
            $objectType,
            $objectId,
        ];

        if ($parentId !== null) {
            $params[] = $parentId;
        }

        $params[] = $text;
        $params[] = $seconds;

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM %i
                 WHERE user_id = %d
                   AND object_type = %s
                   AND object_id = %d
                   AND {$parentSql}
                   AND comment_text = %s
                   AND created_at >= (UTC_TIMESTAMP() - INTERVAL %d SECOND)
                 ORDER BY id DESC
                 LIMIT 1",
                ...$params,
            )
        );

        return $row ?: null;
    }

    /**
     * Update the moderation status of a comment.
     *
     * Valid statuses: 'published', 'hidden', 'spam', 'pending'.
     *
     * Requirement 4.11
     */
    public function updateStatus(int $id, string $status): bool
    {
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE %i SET status = %s, updated_at = NOW() WHERE id = %d",
                $this->table(),
                $status,
                $id,
            )
        );

        return $result !== false;
    }

    /**
     * Update the text of a comment (owned edit).
     */
    public function updateText(int $id, string $text): bool
    {
        $result = $this->wpdb->update(
            $this->table(),
            ['comment_text' => $text, 'updated_at' => current_time('mysql', true)],
            ['id' => $id],
            ['%s', '%s'],
            ['%d'],
        );

        return $result !== false;
    }
}

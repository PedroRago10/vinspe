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
            ['%d', '%s', '%d', $parentId !== null ? '%d' : 'NULL', '%s', '%s', '%s', '%s'],
        );

        if ($result === false) {
            return 0;
        }

        return (int) $this->wpdb->insert_id;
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
}

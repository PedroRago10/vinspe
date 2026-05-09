<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Repositories;

use Vinspe\Contracts\RepositoryInterface;
use Vinspe\Modules\Content\Models\DirectorDTO;
use Vinspe\Support\PaginatedResult;
use Vinspe\Support\ValidationException;

/**
 * Repository for the mv_director CPT.
 *
 * All queries target wp_posts with post_type = 'mv_director'.
 * Slug uniqueness is enforced both by the database (wp_posts.post_name
 * is unique per post_type via WordPress internals) and by an explicit
 * check in save() before insert/update.
 *
 * Requirements:
 *   1.2  — Directors stored as CPTs with unique, immutable slugs.
 *   1.9  — Uniqueness of entities enforced by slug.
 *   12.4 — All inputs sanitized; prepared statements used for every query.
 *   13.3 — Repository is the sole database access layer.
 */
final class DirectorRepository implements RepositoryInterface
{
    private const POST_TYPE = 'mv_director';

    public function __construct(private readonly \wpdb $wpdb) {}

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Find a director by its wp_posts primary key.
     *
     * @param int $id The post ID.
     *
     * @return DirectorDTO|null
     */
    public function findById(int $id): ?DirectorDTO
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->wpdb->posts}`
             WHERE ID = %d
               AND post_type = %s
             LIMIT 1",
            $id,
            self::POST_TYPE,
        );

        $row = $this->wpdb->get_row($sql);

        return $row !== null ? DirectorDTO::fromRow($row) : null;
    }

    /**
     * Find a director by its URL slug (post_name).
     *
     * @param string $slug The post_name value.
     *
     * @return DirectorDTO|null
     */
    public function findBySlug(string $slug): ?DirectorDTO
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->wpdb->posts}`
             WHERE post_name = %s
               AND post_type = %s
             LIMIT 1",
            $slug,
            self::POST_TYPE,
        );

        $row = $this->wpdb->get_row($sql);

        return $row !== null ? DirectorDTO::fromRow($row) : null;
    }

    /**
     * Return a paginated list of directors.
     *
     * Supported criteria keys:
     *   - 'search' (string)  — partial match on post_title
     *   - 'status' (string)  — post_status value (default: 'publish')
     *
     * @param array<string, mixed> $criteria
     * @param int                  $page
     * @param int                  $perPage
     *
     * @return PaginatedResult
     */
    public function findAll(array $criteria = [], int $page = 1, int $perPage = 20): PaginatedResult
    {
        $page    = max(1, $page);
        $perPage = min(100, max(1, $perPage));
        $offset  = ($page - 1) * $perPage;

        $status = isset($criteria['status']) ? (string) $criteria['status'] : 'publish';
        $where  = $this->wpdb->prepare(
            'post_type = %s AND post_status = %s',
            self::POST_TYPE,
            $status,
        );

        if (!empty($criteria['search'])) {
            $like   = '%' . $this->wpdb->esc_like((string) $criteria['search']) . '%';
            $where .= $this->wpdb->prepare(' AND post_title LIKE %s', $like);
        }

        $total = (int) $this->wpdb->get_var(
            "SELECT COUNT(*) FROM `{$this->wpdb->posts}` WHERE {$where}",
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$this->wpdb->posts}`
                 WHERE {$where}
                 ORDER BY post_title ASC
                 LIMIT %d OFFSET %d",
                $perPage,
                $offset,
            ),
        );

        $items = array_map(
            static fn (object $row): DirectorDTO => DirectorDTO::fromRow($row),
            $rows ?? [],
        );

        return new PaginatedResult($items, $total, $page, $perPage);
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert or update a director post.
     *
     * When $model->id === 0 a new post is inserted; otherwise the existing
     * post is updated.  Slug uniqueness is validated before the operation:
     * if another post with the same post_name already exists a
     * ValidationException is thrown.
     *
     * @param DirectorDTO $model
     *
     * @return int The post ID of the inserted or updated record.
     *
     * @throws ValidationException When the slug is already taken by another post.
     * @throws \RuntimeException   When wp_insert_post / wp_update_post returns a WP_Error.
     */
    public function save(object $model): int
    {
        /** @var DirectorDTO $model */
        $this->assertSlugUnique($model->slug, $model->id);

        $postData = [
            'post_type'   => self::POST_TYPE,
            'post_title'  => sanitize_text_field($model->name),
            'post_name'   => sanitize_title($model->slug),
            'post_status' => 'publish',
        ];

        if ($model->id > 0) {
            $postData['ID'] = $model->id;
            $result = wp_update_post($postData, true);
        } else {
            $result = wp_insert_post($postData, true);
        }

        if (is_wp_error($result)) {
            throw new \RuntimeException(
                'Failed to save director: ' . $result->get_error_message(),
            );
        }

        return (int) $result;
    }

    /**
     * Delete a director post permanently.
     *
     * @param int $id The post ID.
     *
     * @return bool True on success, false when the post was not found.
     */
    public function delete(int $id): bool
    {
        $post = get_post($id);

        if ($post === null || $post->post_type !== self::POST_TYPE) {
            return false;
        }

        $deleted = wp_delete_post($id, true);

        return $deleted !== false && $deleted !== null;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Assert that no other post of this type already uses the given slug.
     *
     * @param string $slug      The desired slug.
     * @param int    $excludeId Post ID to exclude from the check (0 for new posts).
     *
     * @throws ValidationException
     */
    private function assertSlugUnique(string $slug, int $excludeId = 0): void
    {
        $sql = $this->wpdb->prepare(
            "SELECT ID FROM `{$this->wpdb->posts}`
             WHERE post_name = %s
               AND post_type = %s
               AND ID != %d
             LIMIT 1",
            $slug,
            self::POST_TYPE,
            $excludeId,
        );

        $existing = $this->wpdb->get_var($sql);

        if ($existing !== null) {
            throw ValidationException::forField(
                'slug',
                "A director with the slug \"{$slug}\" already exists.",
            );
        }
    }
}

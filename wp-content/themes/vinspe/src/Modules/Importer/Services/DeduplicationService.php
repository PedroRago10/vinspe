<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Services;

use Vinspe\Modules\Importer\Repositories\IMVDbMapRepository;

/**
 * Deduplication service for the Importer module.
 *
 * Provides three lookup strategies used by ImportJobService before inserting
 * or updating a Music_Video:
 *
 *  1. isDuplicate()      — fast check via mv_imvdb_map (primary dedup path).
 *  2. getInternalId()    — resolve IMVDb ID → internal mv_music_videos.id.
 *  3. findEntityBySlug() — fallback slug-based lookup in wp_posts.
 *
 * All database access is delegated to IMVDbMapRepository or $wpdb directly
 * (for the wp_posts query, which belongs to the WordPress core layer).
 *
 * Requirement 2.2 — deduplication based on IMVDb unique identifier.
 * Requirement 2.3 — update only syncable fields when a duplicate is found.
 * Requirement 13.2 — business logic in Service classes, not in Controllers.
 * Requirement 13.3 — Repository as the sole DB access layer.
 */
class DeduplicationService
{
    public function __construct(
        private readonly IMVDbMapRepository $mapRepo,
        private readonly \wpdb              $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Return true when the given IMVDb ID already has a mapping in mv_imvdb_map.
     *
     * This is the primary deduplication check: if a mapping exists the video
     * was previously imported and should be updated rather than inserted.
     *
     * Requirement 2.2 — deduplication based on IMVDb unique identifier.
     *
     * @param int $imvdbId The IMVDb video identifier.
     */
    public function isDuplicate(int $imvdbId): bool
    {
        return $this->mapRepo->existsByImvdbId($imvdbId);
    }

    /**
     * Return the internal mv_music_videos.id for the given IMVDb ID, or null
     * when no mapping exists.
     *
     * Requirement 2.9 — traceability via mv_imvdb_map.
     *
     * @param int $imvdbId The IMVDb video identifier.
     */
    public function getInternalId(int $imvdbId): ?int
    {
        return $this->mapRepo->findInternalId($imvdbId);
    }

    /**
     * Find a WordPress post by its slug and post type, returning the post ID or
     * null when no matching post exists.
     *
     * Used as a fallback deduplication strategy when an IMVDb mapping is absent
     * but a post with the same slug may already exist (e.g. manually created
     * before the importer ran).
     *
     * The query targets wp_posts.post_name (the slug column) and is protected
     * against SQL injection via $wpdb->prepare().
     *
     * Requirement 2.2 — deduplication before inserting any record.
     * Requirement 12.4 — prepared statements for all custom SQL queries.
     *
     * @param string $slug     The URL slug to look up (wp_posts.post_name).
     * @param string $postType The CPT name, e.g. 'music_video', 'mv_artist'.
     *
     * @return int|null The wp_posts.ID of the matching post, or null.
     */
    public function findEntityBySlug(string $slug, string $postType): ?int
    {
        $postsTable = $this->wpdb->posts;

        $value = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT ID FROM `{$postsTable}`
                 WHERE post_name  = %s
                   AND post_type  = %s
                 LIMIT 1",
                $slug,
                $postType,
            ),
        );

        return $value !== null ? (int) $value : null;
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Repositories;

use Vinspe\Modules\Content\Models\RelationshipDTO;

/**
 * Repository for the mv_relationships custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * The audit log for entity dissociation is handled by the Service layer,
 * not here — this repository is responsible only for data access.
 *
 * Requirements:
 *   1.4  — Store relationships between Music_Video, Artist, Director and Studio
 *           in mv_relationships, not in post_meta.
 *   1.8  — When an entity is deleted, preserve associated Music_Videos and
 *           record the dissociation in the audit log (log handled by Service).
 *   12.4 — Sanitize and validate all inputs; use prepared statements.
 *   13.3 — Repository is the sole database access layer.
 */
class RelationshipRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_relationships';
    }

    // -------------------------------------------------------------------------
    // Read
    // -------------------------------------------------------------------------

    /**
     * Return all relationships for a given Music Video, ordered by entity_type
     * then sort_order (matches the composite index idx_mv_type).
     *
     * Requirement 1.4
     *
     * @param int $mvId The music_video_id (FK to mv_music_videos.id).
     *
     * @return RelationshipDTO[]
     */
    public function findByMusicVideo(int $mvId): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE music_video_id = %d
             ORDER BY entity_type ASC, sort_order ASC",
            $mvId,
        );

        $rows = $this->wpdb->get_results($sql);

        return array_map(
            static fn (object $row): RelationshipDTO => RelationshipDTO::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Return all relationships for a given entity post (Artist, Director or
     * Studio) filtered by entity type.
     *
     * Requirement 1.4
     *
     * @param int    $entityPostId The post_id of the entity (FK to wp_posts.ID).
     * @param string $entityType   One of: 'artist', 'director', 'studio', 'featured_artist'.
     *
     * @return RelationshipDTO[]
     */
    public function findByEntity(int $entityPostId, string $entityType): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE entity_post_id = %d
               AND entity_type    = %s",
            $entityPostId,
            $entityType,
        );

        $rows = $this->wpdb->get_results($sql);

        return array_map(
            static fn (object $row): RelationshipDTO => RelationshipDTO::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Check whether a specific relationship already exists.
     *
     * @param int    $mvId         The music_video_id.
     * @param int    $entityPostId The entity post_id.
     * @param string $entityType   The entity type.
     *
     * @return bool True if the relationship exists, false otherwise.
     */
    public function existsRelationship(int $mvId, int $entityPostId, string $entityType): bool
    {
        $sql = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$this->table}`
             WHERE music_video_id = %d
               AND entity_post_id = %d
               AND entity_type    = %s
             LIMIT 1",
            $mvId,
            $entityPostId,
            $entityType,
        );

        return (int) $this->wpdb->get_var($sql) > 0;
    }

    // -------------------------------------------------------------------------
    // Write
    // -------------------------------------------------------------------------

    /**
     * Insert a new relationship using INSERT IGNORE to handle the unique
     * constraint (music_video_id, entity_post_id, entity_type) gracefully.
     *
     * Returns the new auto-increment ID on success, or 0 if the row already
     * existed (duplicate silently ignored).
     *
     * Requirement 1.4
     *
     * @param int         $mvId         The music_video_id.
     * @param int         $entityPostId The entity post_id.
     * @param string      $entityType   One of: 'artist', 'director', 'studio', 'featured_artist'.
     * @param string|null $roleNotes    Optional role annotation (e.g. "feat.", "co-director").
     * @param int         $sortOrder    Display order within the entity_type group (default 0).
     *
     * @return int New row ID, or 0 if the relationship already existed.
     */
    public function insert(
        int $mvId,
        int $entityPostId,
        string $entityType,
        ?string $roleNotes = null,
        int $sortOrder = 0,
    ): int {
        $sql = $this->wpdb->prepare(
            "INSERT IGNORE INTO `{$this->table}`
                (music_video_id, entity_post_id, entity_type, role_notes, sort_order)
             VALUES (%d, %d, %s, %s, %d)",
            $mvId,
            $entityPostId,
            $entityType,
            $roleNotes,
            $sortOrder,
        );

        $this->wpdb->query($sql);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Delete a specific relationship by its three-column natural key.
     *
     * NOTE: The audit log entry for this dissociation MUST be written by the
     * calling Service layer (e.g. MusicVideoService::dissociateEntity), not
     * here, to keep the repository free of cross-cutting concerns.
     *
     * Requirement 1.8
     *
     * @param int    $mvId         The music_video_id.
     * @param int    $entityPostId The entity post_id.
     * @param string $entityType   The entity type.
     *
     * @return bool True if at least one row was deleted, false otherwise.
     */
    public function delete(int $mvId, int $entityPostId, string $entityType): bool
    {
        $sql = $this->wpdb->prepare(
            "DELETE FROM `{$this->table}`
             WHERE music_video_id = %d
               AND entity_post_id = %d
               AND entity_type    = %s",
            $mvId,
            $entityPostId,
            $entityType,
        );

        $affected = $this->wpdb->query($sql);

        return $affected !== false && $affected > 0;
    }
}

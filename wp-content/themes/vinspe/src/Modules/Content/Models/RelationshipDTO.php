<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Models;

/**
 * Data Transfer Object for a Music Video ↔ Entity relationship row
 * from the mv_relationships custom table.
 *
 * Requirement 1.4 — The Platform SHALL store relationships between
 * Music_Video, Artist, Director and Studio in a Custom_Table
 * (mv_relationships), not in post_meta.
 */
final class RelationshipDTO
{
    public function __construct(
        public readonly int     $id,
        public readonly int     $musicVideoId,
        public readonly int     $entityPostId,
        public readonly string  $entityType,    // 'artist' | 'director' | 'studio' | 'featured_artist'
        public readonly ?string $roleNotes,
        public readonly int     $sortOrder,
        public readonly string  $createdAt,     // DATETIME string 'YYYY-MM-DD HH:MM:SS'
    ) {}

    /**
     * Hydrate a DTO from a raw database row (stdClass or associative array).
     *
     * @param object|array<string,mixed> $row
     */
    public static function fromRow(object|array $row): self
    {
        if (is_array($row)) {
            $row = (object) $row;
        }

        return new self(
            id:           (int) $row->id,
            musicVideoId: (int) $row->music_video_id,
            entityPostId: (int) $row->entity_post_id,
            entityType:   (string) $row->entity_type,
            roleNotes:    isset($row->role_notes) && $row->role_notes !== null
                              ? (string) $row->role_notes
                              : null,
            sortOrder:    (int) $row->sort_order,
            createdAt:    (string) $row->created_at,
        );
    }
}

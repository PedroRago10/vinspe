<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Models;

/**
 * Data Transfer Object for a Director entity (CPT mv_director).
 *
 * Immutable value object hydrated from a wp_posts row.
 *
 * Requirements:
 *   1.2 — Directors stored as CPTs with unique, immutable slugs.
 *   1.9 — Uniqueness of entities enforced by slug.
 */
final class DirectorDTO
{
    public function __construct(
        public readonly int     $id,
        public readonly int     $postId,
        public readonly string  $slug,
        public readonly string  $name,
        public readonly string  $createdAt,
    ) {}

    /**
     * Hydrate a DTO from a raw wp_posts row (stdClass or associative array).
     *
     * @param object|array<string,mixed> $row
     */
    public static function fromRow(object|array $row): self
    {
        if (is_array($row)) {
            $row = (object) $row;
        }

        return new self(
            id:        (int) $row->ID,
            postId:    (int) $row->ID,
            slug:      (string) $row->post_name,
            name:      (string) $row->post_title,
            createdAt: (string) $row->post_date,
        );
    }
}

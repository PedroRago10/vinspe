<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Models;

/**
 * Data Transfer Object for an Ad Creative row from mv_ad_creatives.
 *
 * Requirement 8.2 — The Platform SHALL store ad creatives in Custom_Table
 * (mv_ad_creatives) with: campaign_id, Ad_Position, type, content,
 * impression_limit, click_limit and timestamps.
 */
final class AdCreativeDTO
{
    public function __construct(
        public readonly int        $id,
        public readonly int        $campaignId,
        public readonly AdPosition $position,
        public readonly string     $creativeType,   // 'image' | 'html'
        public readonly string     $content,        // URL or HTML snippet
        public readonly ?string    $destinationUrl,
        public readonly ?int       $impressionLimit,
        public readonly ?int       $clickLimit,
        public readonly int        $impressionCount,
        public readonly int        $clickCount,
        public readonly string     $status,         // 'active' | 'paused' | 'exhausted'
        public readonly string     $createdAt,
        public readonly string     $updatedAt,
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
            id:              (int) $row->id,
            campaignId:      (int) $row->campaign_id,
            position:        AdPosition::from((string) $row->position),
            creativeType:    (string) $row->creative_type,
            content:         (string) $row->content,
            destinationUrl:  isset($row->destination_url) ? (string) $row->destination_url : null,
            impressionLimit: isset($row->impression_limit) ? (int) $row->impression_limit : null,
            clickLimit:      isset($row->click_limit) ? (int) $row->click_limit : null,
            impressionCount: (int) $row->impression_count,
            clickCount:      (int) $row->click_count,
            status:          (string) $row->status,
            createdAt:       (string) $row->created_at,
            updatedAt:       (string) $row->updated_at,
        );
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Models;

/**
 * Data Transfer Object for an Ad Creative row from mv_ad_creatives.
 *
 * Requirement 8.2 — The Platform SHALL store ad creatives with: campaign_id,
 * Ad_Position, type, content, impression_limit, click_limit and timestamps.
 *
 * Added: video_url and skip_after_seconds for pre_roll type creatives.
 */
final class AdCreativeDTO
{
    public function __construct(
        public readonly int        $id,
        public readonly int        $campaignId,
        public readonly AdPosition $position,
        public readonly string     $creativeType,       // 'image' | 'html' | 'video'
        public readonly string     $content,            // image URL, HTML snippet, or thumbnail URL
        public readonly ?string    $destinationUrl,
        public readonly ?string    $videoUrl,           // MP4/WebM URL or YouTube/Vimeo URL for pre_roll
        public readonly int        $skipAfterSeconds,   // seconds before skip button shows (0 = unskippable)
        public readonly ?int       $impressionLimit,
        public readonly ?int       $clickLimit,
        public readonly int        $impressionCount,
        public readonly int        $clickCount,
        public readonly string     $status,             // 'active' | 'paused' | 'exhausted'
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
            id:                 (int) $row->id,
            campaignId:         (int) $row->campaign_id,
            position:           AdPosition::from((string) $row->position),
            creativeType:       (string) $row->creative_type,
            content:            (string) $row->content,
            destinationUrl:     isset($row->destination_url) && $row->destination_url !== '' ? (string) $row->destination_url : null,
            videoUrl:           isset($row->video_url) && $row->video_url !== '' ? (string) $row->video_url : null,
            skipAfterSeconds:   isset($row->skip_after_seconds) ? (int) $row->skip_after_seconds : 5,
            impressionLimit:    isset($row->impression_limit) ? (int) $row->impression_limit : null,
            clickLimit:         isset($row->click_limit) ? (int) $row->click_limit : null,
            impressionCount:    (int) $row->impression_count,
            clickCount:         (int) $row->click_count,
            status:             (string) $row->status,
            createdAt:          (string) $row->created_at,
            updatedAt:          (string) $row->updated_at,
        );
    }
}

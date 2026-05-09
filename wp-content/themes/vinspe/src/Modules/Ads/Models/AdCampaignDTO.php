<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Models;

/**
 * Data Transfer Object for an Ad Campaign row from mv_ad_campaigns.
 *
 * Requirement 8.1 — The Platform SHALL store Ad_Campaigns in Custom_Table
 * (mv_ad_campaigns) with: title, advertiser, start_date, end_date, status,
 * budget and timestamps.
 */
final class AdCampaignDTO
{
    public function __construct(
        public readonly int     $id,
        public readonly string  $title,
        public readonly string  $advertiser,
        public readonly string  $startDate,   // DATE string 'YYYY-MM-DD'
        public readonly string  $endDate,     // DATE string 'YYYY-MM-DD'
        public readonly string  $status,      // 'active' | 'paused' | 'ended'
        public readonly ?float  $budget,
        public readonly string  $createdAt,
        public readonly string  $updatedAt,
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
            id:          (int) $row->id,
            title:       (string) $row->title,
            advertiser:  (string) $row->advertiser,
            startDate:   (string) $row->start_date,
            endDate:     (string) $row->end_date,
            status:      (string) $row->status,
            budget:      isset($row->budget) ? (float) $row->budget : null,
            createdAt:   (string) $row->created_at,
            updatedAt:   (string) $row->updated_at,
        );
    }
}

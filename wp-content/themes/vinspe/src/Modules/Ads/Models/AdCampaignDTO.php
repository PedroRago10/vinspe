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
        public readonly string  $startDate,
        public readonly string  $endDate,
        public readonly string  $status,
        public readonly ?float  $budget,
        public readonly ?string $notes,
        public readonly string  $createdAt,
        public readonly string  $updatedAt,
    ) {}

    public static function fromRow(object|array $row): self
    {
        if (is_array($row)) {
            $row = (object) $row;
        }

        return new self(
            id:         (int) $row->id,
            title:      (string) $row->title,
            advertiser: (string) $row->advertiser,
            startDate:  (string) $row->start_date,
            endDate:    (string) $row->end_date,
            status:     (string) $row->status,
            budget:     isset($row->budget) ? (float) $row->budget : null,
            notes:      isset($row->notes) && $row->notes !== '' ? (string) $row->notes : null,
            createdAt:  (string) $row->created_at,
            updatedAt:  (string) $row->updated_at,
        );
    }
}

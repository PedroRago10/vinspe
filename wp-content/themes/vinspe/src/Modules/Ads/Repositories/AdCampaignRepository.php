<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Repositories;

use Vinspe\Modules\Ads\Models\AdCampaignDTO;

/**
 * Repository for the mv_ad_campaigns table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 *
 * Requirements:
 *   8.1 — Store Ad_Campaigns in mv_ad_campaigns.
 *   8.8 — Expire campaigns whose end_date has passed.
 *   12.4 — Sanitize and validate all inputs; use prepared statements.
 *   13.3 — Repository is the sole database access layer.
 */
final class AdCampaignRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_ad_campaigns';
    }

    /**
     * Find a single campaign by its primary key.
     *
     * @param int $id Campaign ID.
     *
     * @return AdCampaignDTO|null The campaign DTO, or null if not found.
     */
    public function findById(int $id): ?AdCampaignDTO
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1",
            $id,
        );

        $row = $this->wpdb->get_row($sql);

        return $row !== null ? AdCampaignDTO::fromRow($row) : null;
    }

    /**
     * Return all campaigns that are currently active and within their date window.
     *
     * Requirement 8.4 — Select active Ad_Creatives for each Ad_Position.
     *
     * @return AdCampaignDTO[]
     */
    public function findActive(): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE status = %s
               AND start_date <= NOW()
               AND end_date   >= NOW()
             ORDER BY id ASC",
            'active',
        );

        $rows = $this->wpdb->get_results($sql);

        return array_map(
            static fn (object $row): AdCampaignDTO => AdCampaignDTO::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Return all campaigns that are still marked active but whose end_date
     * has already passed (candidates for automatic expiration).
     *
     * Requirement 8.8 — When end_date is reached, end all creatives automatically.
     *
     * @return AdCampaignDTO[]
     */
    public function findExpired(): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE status = %s
               AND end_date < CURDATE()
             ORDER BY end_date ASC",
            'active',
        );

        $rows = $this->wpdb->get_results($sql);

        return array_map(
            static fn (object $row): AdCampaignDTO => AdCampaignDTO::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Update the status of a campaign.
     *
     * Valid status values: 'active', 'paused', 'ended'.
     *
     * @param int    $id     Campaign ID.
     * @param string $status New status value.
     *
     * @return bool True on success, false on failure or no rows affected.
     */
    public function updateStatus(int $id, string $status): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['status' => $status],
            ['id'     => $id],
            ['%s'],
            ['%d'],
        );

        return $result !== false;
    }
}

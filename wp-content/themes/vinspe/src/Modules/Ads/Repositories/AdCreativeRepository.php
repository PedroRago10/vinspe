<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Repositories;

use Vinspe\Modules\Ads\Models\AdCreativeDTO;

/**
 * Repository for the mv_ad_creatives table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 *
 * Requirements:
 *   8.2 — Store ad creatives in mv_ad_creatives.
 *   8.4 — Select active creative for each position, prioritising lowest delivery ratio.
 *   8.7 — Pause creative automatically when impression_limit is reached.
 *   8.8 — Pause all creatives when their campaign expires.
 *   12.4 — Prepared statements for all custom SQL.
 *   13.3 — Repository is the sole database access layer.
 */
class AdCreativeRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_ad_creatives';
    }

    /**
     * Find a single creative by its primary key.
     *
     * @param int $id Creative ID.
     *
     * @return AdCreativeDTO|null The creative DTO, or null if not found.
     */
    public function findById(int $id): ?AdCreativeDTO
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1",
            $id,
        );

        $row = $this->wpdb->get_row($sql);

        return $row !== null ? AdCreativeDTO::fromRow($row) : null;
    }

    /**
     * Return all active creatives for a given ad position, ordered by delivery
     * ratio ascending (lowest delivery first) so under-delivered creatives are
     * served first.
     *
     * Delivery ratio = impression_count / NULLIF(impression_limit, 0).
     * Creatives with no impression_limit (NULL) are treated as ratio 0 (always
     * eligible) and sorted first via NULLS FIRST semantics emulated with ISNULL.
     *
     * Requirement 8.4 — Prioritise campaigns with lowest delivery percentage.
     *
     * @param string $position One of the AdPosition enum values.
     *
     * @return AdCreativeDTO[]
     */
    public function findActiveForPosition(string $position): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT *
             FROM `{$this->table}`
             WHERE status   = %s
               AND position = %s
             ORDER BY
               ISNULL(impression_limit) DESC,
               (impression_count / NULLIF(impression_limit, 0)) ASC",
            'active',
            $position,
        );

        $rows = $this->wpdb->get_results($sql);

        return array_map(
            static fn (object $row): AdCreativeDTO => AdCreativeDTO::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Atomically increment the impression counter for a creative.
     *
     * Requirement 8.5 — Register each ad impression.
     *
     * @param int $id Creative ID.
     *
     * @return bool True on success.
     */
    public function incrementImpressionCount(int $id): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}`
             SET impression_count = impression_count + 1
             WHERE id = %d",
            $id,
        );

        return $this->wpdb->query($sql) !== false;
    }

    /**
     * Atomically increment the click counter for a creative.
     *
     * Requirement 8.6 — Register each ad click.
     *
     * @param int $id Creative ID.
     *
     * @return bool True on success.
     */
    public function incrementClickCount(int $id): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}`
             SET click_count = click_count + 1
             WHERE id = %d",
            $id,
        );

        return $this->wpdb->query($sql) !== false;
    }

    /**
     * Update the status of a single creative.
     *
     * Valid status values: 'active', 'paused', 'exhausted'.
     *
     * Requirement 8.7 — Pause creative when impression_limit is reached.
     *
     * @param int    $id     Creative ID.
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

    /**
     * Pause all active creatives belonging to a given campaign.
     *
     * Requirement 8.8 — When a campaign's end_date is reached, end all its creatives.
     *
     * @param int $campaignId Campaign ID.
     *
     * @return bool True on success.
     */
    public function pauseAllForCampaign(int $campaignId): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}`
             SET status = %s
             WHERE campaign_id = %d
               AND status      = %s",
            'paused',
            $campaignId,
            'active',
        );

        return $this->wpdb->query($sql) !== false;
    }
}

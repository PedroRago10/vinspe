<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Repositories;

use Vinspe\Modules\Ads\Models\AdCreativeDTO;

/**
 * Repository for the mv_ad_creatives table.
 */
class AdCreativeRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_ad_creatives';
    }

    public function findById(int $id): ?AdCreativeDTO
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1", $id)
        );
        return $row !== null ? AdCreativeDTO::fromRow($row) : null;
    }

    /** @return AdCreativeDTO[] */
    public function findActiveForPosition(string $position): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE status = %s AND position = %s
             ORDER BY ISNULL(impression_limit) DESC,
                      (impression_count / NULLIF(impression_limit, 0)) ASC",
            'active',
            $position,
        );
        $rows = $this->wpdb->get_results($sql);
        return array_map(static fn ($r) => AdCreativeDTO::fromRow($r), $rows ?? []);
    }

    /** @return AdCreativeDTO[] */
    public function findAll(?int $campaignId = null): array
    {
        if ($campaignId !== null) {
            $sql = $this->wpdb->prepare(
                "SELECT * FROM `{$this->table}` WHERE campaign_id = %d ORDER BY id DESC",
                $campaignId,
            );
        } else {
            $sql = "SELECT * FROM `{$this->table}` ORDER BY id DESC";
        }
        $rows = $this->wpdb->get_results($sql);
        return array_map(static fn ($r) => AdCreativeDTO::fromRow($r), $rows ?? []);
    }

    public function incrementImpressionCount(int $id): bool
    {
        return $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE `{$this->table}` SET impression_count = impression_count + 1 WHERE id = %d", $id
            )
        ) !== false;
    }

    public function incrementClickCount(int $id): bool
    {
        return $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE `{$this->table}` SET click_count = click_count + 1 WHERE id = %d", $id
            )
        ) !== false;
    }

    public function updateStatus(int $id, string $status): bool
    {
        return $this->wpdb->update($this->table, ['status' => $status], ['id' => $id], ['%s'], ['%d']) !== false;
    }

    public function pauseAllForCampaign(int $campaignId): bool
    {
        return $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE `{$this->table}` SET status = %s WHERE campaign_id = %d AND status = %s",
                'paused', $campaignId, 'active'
            )
        ) !== false;
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        $this->wpdb->insert($this->table, $data);
        return (int) $this->wpdb->insert_id;
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): bool
    {
        return $this->wpdb->update($this->table, $data, ['id' => $id]) !== false;
    }

    public function delete(int $id): bool
    {
        return $this->wpdb->delete($this->table, ['id' => $id]) !== false;
    }
}

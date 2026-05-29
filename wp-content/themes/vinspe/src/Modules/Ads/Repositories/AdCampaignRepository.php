<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Repositories;

use Vinspe\Modules\Ads\Models\AdCampaignDTO;

/**
 * Repository for the mv_ad_campaigns table.
 */
final class AdCampaignRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_ad_campaigns';
    }

    public function findById(int $id): ?AdCampaignDTO
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1", $id)
        );
        return $row !== null ? AdCampaignDTO::fromRow($row) : null;
    }

    /** @return AdCampaignDTO[] */
    public function findAll(): array
    {
        $rows = $this->wpdb->get_results("SELECT * FROM `{$this->table}` ORDER BY id DESC");
        return array_map(static fn ($r) => AdCampaignDTO::fromRow($r), $rows ?? []);
    }

    /** @return AdCampaignDTO[] */
    public function findActive(): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE status = %s AND start_date <= NOW() AND end_date >= NOW() ORDER BY id ASC",
            'active',
        );
        $rows = $this->wpdb->get_results($sql);
        return array_map(static fn ($r) => AdCampaignDTO::fromRow($r), $rows ?? []);
    }

    /** @return AdCampaignDTO[] */
    public function findExpired(): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE status = %s AND end_date < CURDATE() ORDER BY end_date ASC",
            'active',
        );
        $rows = $this->wpdb->get_results($sql);
        return array_map(static fn ($r) => AdCampaignDTO::fromRow($r), $rows ?? []);
    }

    public function updateStatus(int $id, string $status): bool
    {
        return $this->wpdb->update($this->table, ['status' => $status], ['id' => $id], ['%s'], ['%d']) !== false;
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

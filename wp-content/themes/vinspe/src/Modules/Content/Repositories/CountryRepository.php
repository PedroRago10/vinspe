<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Repositories;

use Vinspe\Modules\Content\Models\CountryDTO;

/**
 * Repository for the mv_countries custom table.
 *
 * Countries are static reference data (ISO 3166-1 alpha-2) seeded once
 * during installation.  This repository provides read-only access.
 *
 * Requirements:
 *   1.5  — Countries stored in Custom_Table with ISO 3166-1 alpha-2 as PK.
 *   12.4 — All inputs sanitized; prepared statements used for every query.
 *   13.3 — Repository is the sole database access layer.
 */
final class CountryRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_countries';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Return all countries ordered by their Portuguese name.
     *
     * @return CountryDTO[]
     */
    public function findAll(): array
    {
        $rows = $this->wpdb->get_results(
            "SELECT * FROM `{$this->table}` ORDER BY name_pt_br ASC",
        );

        return array_map(
            static fn (object $row): CountryDTO => CountryDTO::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Find a single country by its ISO 3166-1 alpha-2 code.
     *
     * @param string $code Two-letter country code (e.g. 'BR', 'US').
     *
     * @return CountryDTO|null
     */
    public function findByCode(string $code): ?CountryDTO
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE code = %s LIMIT 1",
            strtoupper($code),
        );

        $row = $this->wpdb->get_row($sql);

        return $row !== null ? CountryDTO::fromRow($row) : null;
    }
}

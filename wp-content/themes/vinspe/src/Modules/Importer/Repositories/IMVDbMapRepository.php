<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Repositories;

/**
 * Repository for the mv_imvdb_map table.
 *
 * Maintains the bidirectional mapping between IMVDb external identifiers and
 * internal mv_music_videos IDs, enabling deduplication and traceability.
 *
 * All queries use $wpdb->prepare() — Requirement 12.4.
 * Requirement 2.2, 2.9, 13.3
 */
class IMVDbMapRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $wpdb->prefix . 'mv_imvdb_map';
    }

    // -------------------------------------------------------------------------
    // Read
    // -------------------------------------------------------------------------

    /**
     * Check whether a mapping already exists for the given IMVDb ID.
     *
     * Used by DeduplicationService before inserting a new Music_Video.
     *
     * Requirement 2.2 — deduplication based on IMVDb unique identifier.
     */
    public function existsByImvdbId(int $imvdbId): bool
    {
        $count = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$this->table}` WHERE imvdb_id = %d",
                $imvdbId,
            ),
        );

        return $count > 0;
    }

    /**
     * Return the internal mv_music_videos.id for a given IMVDb ID, or null
     * when no mapping exists.
     *
     * Requirement 2.9 — traceability via mv_imvdb_map.
     */
    public function findInternalId(int $imvdbId): ?int
    {
        $value = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT internal_mv_id FROM `{$this->table}` WHERE imvdb_id = %d",
                $imvdbId,
            ),
        );

        return $value !== null ? (int) $value : null;
    }

    /**
     * Return the IMVDb ID for a given internal mv_music_videos.id, or null
     * when no mapping exists.
     *
     * Useful for reverse lookups (e.g. building sync payloads).
     *
     * Requirement 2.9 — traceability via mv_imvdb_map.
     */
    public function findImvdbId(int $internalMvId): ?int
    {
        $value = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT imvdb_id FROM `{$this->table}` WHERE internal_mv_id = %d",
                $internalMvId,
            ),
        );

        return $value !== null ? (int) $value : null;
    }

    // -------------------------------------------------------------------------
    // Write
    // -------------------------------------------------------------------------

    /**
     * Insert a new IMVDb ↔ internal ID mapping.
     *
     * If the imvdb_id already exists the row is silently ignored (INSERT IGNORE)
     * to avoid duplicate-key errors in concurrent scenarios.
     *
     * @param int $imvdbId      The IMVDb video identifier.
     * @param int $internalMvId The mv_music_videos.id of the newly created record.
     *
     * @return bool True when a row was inserted, false when it already existed or
     *              on a database error.
     *
     * Requirement 2.9 — store mapping in mv_imvdb_map.
     */
    public function insert(int $imvdbId, int $internalMvId): bool
    {
        // Use INSERT IGNORE so concurrent workers don't raise a duplicate-key error.
        $sql = $this->wpdb->prepare(
            "INSERT IGNORE INTO `{$this->table}` (imvdb_id, internal_mv_id) VALUES (%d, %d)",
            $imvdbId,
            $internalMvId,
        );

        $result = $this->wpdb->query($sql);

        // query() returns the number of affected rows (int) or false on error.
        return $result !== false && (int) $result > 0;
    }

    /**
     * Update the last_synced_at timestamp for an existing mapping.
     *
     * Called after a successful incremental sync to record when the record was
     * last refreshed from the IMVDb API.
     *
     * Requirement 2.8 — incremental sync tracking.
     */
    public function touchSyncedAt(int $imvdbId, string $syncedAt): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['last_synced_at' => $syncedAt],
            ['imvdb_id'       => $imvdbId],
            ['%s'],
            ['%d'],
        );

        return $result !== false;
    }
}

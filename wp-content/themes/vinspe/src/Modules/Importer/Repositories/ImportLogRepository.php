<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Repositories;

use Vinspe\Modules\Importer\Models\ImportLog;

/**
 * Repository for the mv_import_logs table.
 *
 * Append-only audit log: each import operation (inserted, updated, skipped,
 * error) is recorded here with its IMVDb identifier and an optional detail
 * message.
 *
 * All queries use $wpdb->prepare() — Requirement 12.4.
 * Requirement 2.4, 13.3
 */
class ImportLogRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $wpdb->prefix . 'mv_import_logs';
    }

    // -------------------------------------------------------------------------
    // Read
    // -------------------------------------------------------------------------

    /**
     * Find a single log entry by its primary key.
     */
    public function findById(int $id): ?ImportLog
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$this->table}` WHERE id = %d",
                $id,
            ),
        );

        return $row !== null ? ImportLog::fromRow($row) : null;
    }

    /**
     * Return all log entries for a given job, ordered chronologically.
     *
     * @return ImportLog[]
     */
    public function findByJob(int $jobId): array
    {
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$this->table}`
                 WHERE job_id = %d
                 ORDER BY id ASC",
                $jobId,
            ),
        );

        return array_map(
            static fn(object $row): ImportLog => ImportLog::fromRow($row),
            $rows ?? [],
        );
    }

    /**
     * Count log entries grouped by action for a given job.
     *
     * Returns an associative array: ['inserted' => N, 'updated' => N, …]
     *
     * @return array<string, int>
     */
    public function countByAction(int $jobId): array
    {
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT action, COUNT(*) AS cnt
                 FROM `{$this->table}`
                 WHERE job_id = %d
                 GROUP BY action",
                $jobId,
            ),
        );

        $counts = [];
        foreach ($rows ?? [] as $row) {
            $counts[$row->action] = (int) $row->cnt;
        }

        return $counts;
    }

    // -------------------------------------------------------------------------
    // Write
    // -------------------------------------------------------------------------

    /**
     * Append a new log entry and return its ID.
     *
     * @param int         $jobId   The parent Import_Job ID.
     * @param int         $imvdbId The IMVDb video identifier being processed.
     * @param string      $action  One of: 'inserted', 'updated', 'skipped', 'error'.
     * @param string|null $detail  Optional human-readable detail / error message.
     *
     * @return int The new log entry ID, or 0 on failure.
     *
     * Requirement 2.4 — log each operation with timestamp, imvdb_id, action, detail.
     */
    public function insert(
        int     $jobId,
        int     $imvdbId,
        string  $action,
        ?string $detail = null,
    ): int {
        $data   = [
            'job_id'   => $jobId,
            'imvdb_id' => $imvdbId,
            'action'   => $action,
        ];
        $format = ['%d', '%d', '%s'];

        if ($detail !== null) {
            $data['detail'] = $detail;
            $format[]       = '%s';
        }

        $result = $this->wpdb->insert($this->table, $data, $format);

        return $result !== false ? (int) $this->wpdb->insert_id : 0;
    }
}

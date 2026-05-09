<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Repositories;

use Vinspe\Modules\Importer\Models\ImportJob;

/**
 * Repository for the mv_import_jobs table.
 *
 * Handles job queue management: claiming the next queued job with a
 * pessimistic lock (FOR UPDATE), updating status and progress totals.
 *
 * All queries use $wpdb->prepare() — Requirement 12.4.
 * Requirement 2.4, 2.7, 2.8, 2.9, 13.3
 */
class ImportJobRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $wpdb->prefix . 'mv_import_jobs';
    }

    // -------------------------------------------------------------------------
    // Read
    // -------------------------------------------------------------------------

    /**
     * Find a job by its primary key.
     */
    public function findById(int $id): ?ImportJob
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$this->table}` WHERE id = %d",
                $id,
            ),
        );

        return $row !== null ? ImportJob::fromRow($row) : null;
    }

    /**
     * Claim the next queued job using a SELECT … FOR UPDATE inside the caller's
     * transaction.
     *
     * The caller is responsible for wrapping this in a transaction:
     *
     *   $wpdb->query('START TRANSACTION');
     *   $job = $repo->findNextQueued();
     *   if ($job) { $repo->updateStatus($job->id, 'running', current_time('mysql')); }
     *   $wpdb->query('COMMIT');
     *
     * Returns null when the queue is empty.
     *
     * Requirement 2.1 — job queue processing.
     */
    public function findNextQueued(): ?ImportJob
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$this->table}`
                 WHERE status = %s
                 ORDER BY created_at ASC
                 LIMIT 1
                 FOR UPDATE",
                'queued',
            ),
        );

        return $row !== null ? ImportJob::fromRow($row) : null;
    }

    /**
     * Return the most recently completed or failed job (for the admin dashboard).
     *
     * Requirement 2.7 — display status of the last Import_Job.
     */
    public function findLastFinished(): ?ImportJob
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$this->table}`
                 WHERE status IN (%s, %s)
                 ORDER BY completed_at DESC
                 LIMIT 1",
                'completed',
                'failed',
            ),
        );

        return $row !== null ? ImportJob::fromRow($row) : null;
    }

    // -------------------------------------------------------------------------
    // Write
    // -------------------------------------------------------------------------

    /**
     * Update the status (and optionally the started_at / completed_at timestamps)
     * of a job.
     *
     * @param string      $status      One of: 'queued', 'running', 'completed', 'failed'.
     * @param string|null $startedAt   MySQL DATETIME string, e.g. current_time('mysql').
     * @param string|null $completedAt MySQL DATETIME string.
     *
     * Requirement 2.7 — job status tracking.
     */
    public function updateStatus(
        int     $id,
        string  $status,
        ?string $startedAt   = null,
        ?string $completedAt = null,
    ): bool {
        $data   = ['status' => $status];
        $format = ['%s'];

        if ($startedAt !== null) {
            $data['started_at'] = $startedAt;
            $format[]           = '%s';
        }

        if ($completedAt !== null) {
            $data['completed_at'] = $completedAt;
            $format[]             = '%s';
        }

        $result = $this->wpdb->update(
            $this->table,
            $data,
            ['id' => $id],
            $format,
            ['%d'],
        );

        return $result !== false;
    }

    /**
     * Overwrite the progress counters for a job.
     *
     * Typically called once at the end of processing to persist the final totals,
     * but may also be called incrementally during processing.
     *
     * Requirement 2.7 — total processed / inserted / updated / skipped / errors.
     */
    public function updateTotals(
        int $id,
        int $inserted,
        int $updated,
        int $skipped,
        int $errors,
    ): bool {
        $result = $this->wpdb->update(
            $this->table,
            [
                'total_inserted' => $inserted,
                'total_updated'  => $updated,
                'total_skipped'  => $skipped,
                'total_errors'   => $errors,
            ],
            ['id' => $id],
            ['%d', '%d', '%d', '%d'],
            ['%d'],
        );

        return $result !== false;
    }

    /**
     * Insert a new job record and return its ID.
     *
     * @param string               $jobType     One of: 'manual', 'scheduled_full', 'scheduled_incremental'.
     * @param array<string, mixed>|null $queryParams Search parameters (will be JSON-encoded).
     * @param string|null          $lastSyncTs  ISO datetime for incremental sync.
     * @param int|null             $createdBy   WP user ID of the initiator.
     *
     * @return int The new job ID, or 0 on failure.
     */
    public function insert(
        string  $jobType,
        ?array  $queryParams = null,
        ?string $lastSyncTs  = null,
        ?int    $createdBy   = null,
    ): int {
        $data   = ['job_type' => $jobType, 'status' => 'queued'];
        $format = ['%s', '%s'];

        if ($queryParams !== null) {
            $data['query_params'] = wp_json_encode($queryParams);
            $format[]             = '%s';
        }

        if ($lastSyncTs !== null) {
            $data['last_sync_ts'] = $lastSyncTs;
            $format[]             = '%s';
        }

        if ($createdBy !== null) {
            $data['created_by'] = $createdBy;
            $format[]           = '%d';
        }

        $result = $this->wpdb->insert($this->table, $data, $format);

        return $result !== false ? (int) $this->wpdb->insert_id : 0;
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Models;

/**
 * DTO representing a row from mv_import_jobs.
 *
 * Immutable value object — no persistence logic.
 * Requirement 2.4, 2.7, 2.8, 2.9
 */
final class ImportJob
{
    public function __construct(
        public readonly int     $id,
        public readonly string  $jobType,       // 'manual' | 'scheduled_full' | 'scheduled_incremental'
        public readonly string  $status,        // 'queued' | 'running' | 'completed' | 'failed'
        public readonly ?array  $queryParams,
        public readonly ?string $lastSyncTs,
        public readonly int     $totalQueued,
        public readonly int     $totalInserted,
        public readonly int     $totalUpdated,
        public readonly int     $totalSkipped,
        public readonly int     $totalErrors,
        public readonly ?string $startedAt,
        public readonly ?string $completedAt,
        public readonly ?int    $createdBy,
        public readonly string  $createdAt,
    ) {}

    /**
     * Hydrate from a wpdb row (stdClass).
     */
    public static function fromRow(object $row): self
    {
        return new self(
            id:            (int) $row->id,
            jobType:       $row->job_type,
            status:        $row->status,
            queryParams:   isset($row->query_params) ? json_decode($row->query_params, true) : null,
            lastSyncTs:    $row->last_sync_ts ?? null,
            totalQueued:   (int) $row->total_queued,
            totalInserted: (int) $row->total_inserted,
            totalUpdated:  (int) $row->total_updated,
            totalSkipped:  (int) $row->total_skipped,
            totalErrors:   (int) $row->total_errors,
            startedAt:     $row->started_at ?? null,
            completedAt:   $row->completed_at ?? null,
            createdBy:     isset($row->created_by) ? (int) $row->created_by : null,
            createdAt:     $row->created_at,
        );
    }
}

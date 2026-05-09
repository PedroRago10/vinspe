<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Models;

/**
 * DTO representing a row from mv_import_logs.
 *
 * Immutable value object — no persistence logic.
 * Requirement 2.4
 */
final class ImportLog
{
    public function __construct(
        public readonly int     $id,
        public readonly int     $jobId,
        public readonly int     $imvdbId,
        public readonly string  $action,    // 'inserted' | 'updated' | 'skipped' | 'error'
        public readonly ?string $detail,
        public readonly string  $createdAt,
    ) {}

    /**
     * Hydrate from a wpdb row (stdClass).
     */
    public static function fromRow(object $row): self
    {
        return new self(
            id:        (int) $row->id,
            jobId:     (int) $row->job_id,
            imvdbId:   (int) $row->imvdb_id,
            action:    $row->action,
            detail:    $row->detail ?? null,
            createdAt: $row->created_at,
        );
    }
}

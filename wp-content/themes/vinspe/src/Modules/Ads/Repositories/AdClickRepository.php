<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Repositories;

/**
 * Repository for the mv_ad_clicks table.
 *
 * Append-only: only insert operations are supported.
 * All queries use $wpdb->insert() for SQL injection prevention.
 *
 * Requirements:
 *   8.6 — Register each ad click in mv_ad_clicks with: creative_id,
 *          user_id (null for anonymous), session_id, timestamp and destination URL.
 *   12.4 — Prepared statements for all custom SQL.
 *   13.3 — Repository is the sole database access layer.
 */
class AdClickRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_ad_clicks';
    }

    /**
     * Insert a new click record and return the new row ID.
     *
     * @param int         $creativeId     The creative that was clicked.
     * @param int|null    $userId         Logged-in user ID, or null for anonymous visitors.
     * @param string      $sessionId      Browser/session identifier (max 64 chars).
     * @param string      $destinationUrl URL the user was redirected to after clicking.
     *
     * @return int The auto-increment ID of the inserted row, or 0 on failure.
     */
    public function insert(
        int     $creativeId,
        ?int    $userId,
        string  $sessionId,
        string  $destinationUrl,
    ): int {
        $data   = [
            'creative_id'     => $creativeId,
            'user_id'         => $userId,
            'session_id'      => $sessionId,
            'destination_url' => $destinationUrl,
        ];

        $formats = ['%d', '%d', '%s', '%s'];

        // When user_id is null, wpdb->insert handles it as SQL NULL.
        if ($userId === null) {
            $formats[1] = '%s'; // wpdb treats null with %s as NULL
        }

        $result = $this->wpdb->insert($this->table, $data, $formats);

        if ($result === false) {
            return 0;
        }

        return (int) $this->wpdb->insert_id;
    }
}

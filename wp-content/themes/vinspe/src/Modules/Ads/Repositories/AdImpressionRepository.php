<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Repositories;

/**
 * Repository for the mv_ad_impressions table.
 *
 * Append-only: only insert operations are supported.
 * All queries use $wpdb->prepare() / $wpdb->insert() for SQL injection prevention.
 *
 * Requirements:
 *   8.5 — Register each ad impression in mv_ad_impressions with: creative_id,
 *          user_id (null for anonymous), session_id, timestamp and page URL.
 *   12.4 — Prepared statements for all custom SQL.
 *   13.3 — Repository is the sole database access layer.
 */
class AdImpressionRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_ad_impressions';
    }

    /**
     * Insert a new impression record and return the new row ID.
     *
     * @param int         $creativeId The creative that was displayed.
     * @param int|null    $userId     Logged-in user ID, or null for anonymous visitors.
     * @param string      $sessionId  Browser/session identifier (max 64 chars).
     * @param string      $pageUrl    URL of the page where the impression occurred.
     *
     * @return int The auto-increment ID of the inserted row, or 0 on failure.
     */
    public function insert(
        int     $creativeId,
        ?int    $userId,
        string  $sessionId,
        string  $pageUrl,
    ): int {
        $data   = [
            'creative_id' => $creativeId,
            'user_id'     => $userId,
            'session_id'  => $sessionId,
            'page_url'    => $pageUrl,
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

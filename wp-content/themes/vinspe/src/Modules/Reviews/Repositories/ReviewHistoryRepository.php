<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Repositories;

/**
 * Repository for the mv_reviews_history custom table.
 *
 * Stores immutable snapshots of review rows before each edit, providing
 * a full audit trail of changes.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 *
 * Requirements:
 *   3.8  — Record previous version in mv_reviews_history before update.
 *   12.4 — Sanitize and validate all inputs; use prepared statements.
 *   13.3 — Repository is the sole database access layer.
 */
final class ReviewHistoryRepository
{
    private string $table;
    private string $reviewsTable;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table        = $this->wpdb->prefix . 'mv_reviews_history';
        $this->reviewsTable = $this->wpdb->prefix . 'mv_reviews';
    }

    /**
     * Read the current state of a review row and insert it as a snapshot
     * into mv_reviews_history.
     *
     * This method is called by ReviewRepository::update() before any
     * modification is applied, ensuring the history table always reflects
     * the state immediately prior to each edit.
     *
     * Requirement 3.8 — Record previous version before update.
     *
     * @param int $reviewId The ID of the review to snapshot.
     *
     * @return bool True when the snapshot was written successfully,
     *              false when the review was not found or the insert failed.
     */
    public function snapshot(int $reviewId): bool
    {
        // Fetch the current review row.
        $sql = $this->wpdb->prepare(
            "SELECT
                id,
                user_id,
                music_video_id,
                rating,
                rating_direction,
                rating_photography,
                rating_music,
                rating_editing,
                rating_creativity,
                review_text
             FROM `{$this->reviewsTable}`
             WHERE id = %d
             LIMIT 1",
            $reviewId,
        );

        $row = $this->wpdb->get_row($sql, ARRAY_A);

        if ($row === null) {
            return false;
        }

        // Insert the snapshot into the history table.
        $result = $this->wpdb->insert(
            $this->table,
            [
                'review_id'          => (int) $row['id'],
                'user_id'            => (int) $row['user_id'],
                'music_video_id'     => (int) $row['music_video_id'],
                'rating'             => (float) $row['rating'],
                'rating_direction'   => $row['rating_direction']   !== null ? (float) $row['rating_direction']   : null,
                'rating_photography' => $row['rating_photography'] !== null ? (float) $row['rating_photography'] : null,
                'rating_music'       => $row['rating_music']       !== null ? (float) $row['rating_music']       : null,
                'rating_editing'     => $row['rating_editing']     !== null ? (float) $row['rating_editing']     : null,
                'rating_creativity'  => $row['rating_creativity']  !== null ? (float) $row['rating_creativity']  : null,
                'review_text'        => $row['review_text'],
                // snapshot_at defaults to CURRENT_TIMESTAMP in the DDL.
            ],
            [
                '%d', // review_id
                '%d', // user_id
                '%d', // music_video_id
                '%f', // rating
                $row['rating_direction']   !== null ? '%f' : null,
                $row['rating_photography'] !== null ? '%f' : null,
                $row['rating_music']       !== null ? '%f' : null,
                $row['rating_editing']     !== null ? '%f' : null,
                $row['rating_creativity']  !== null ? '%f' : null,
                $row['review_text']        !== null ? '%s' : null,
            ],
        );

        return $result !== false && $result > 0;
    }

    /**
     * Return all history snapshots for a given review, ordered by snapshot
     * date ascending (oldest first).
     *
     * @param int $reviewId The review ID to look up.
     *
     * @return list<object> Array of raw stdClass rows from mv_reviews_history.
     */
    public function findByReview(int $reviewId): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE review_id = %d
             ORDER BY snapshot_at ASC",
            $reviewId,
        );

        return $this->wpdb->get_results($sql) ?? [];
    }
}

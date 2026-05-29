<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Repositories;

use RuntimeException;

/**
 * Repository for the mv_playlist_items custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * Requirement 5.2, 5.3, 5.4, 12.4 — Playlist item storage, uniqueness
 * enforcement, reordering and prepared statements for all custom SQL.
 */
final class PlaylistItemRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Table helper
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_playlist_items';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Return all items of a playlist ordered by position ascending.
     *
     * Requirement 5.2 — Items stored with playlist_id, music_video_id,
     * position and added_at; returned ordered by position.
     *
     * @param int $playlistId The playlist primary key.
     *
     * @return list<object>
     */
    public function findByPlaylist(int $playlistId): array
    {
        $table = $this->table();

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}`
                 WHERE playlist_id = %d
                 ORDER BY position ASC",
                $playlistId,
            ),
        );

        return $rows ?? [];
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert a music video into a playlist.
     *
     * Checks uniqueness of (playlist_id, music_video_id) before inserting and
     * throws a RuntimeException when the combination already exists.
     *
     * The new item is appended at the end (position = max(position) + 1).
     *
     * Requirement 5.2 — Items stored in mv_playlist_items.
     * Requirement 5.3 — Duplicate music video in the same playlist is rejected.
     *
     * @param int $playlistId   The playlist primary key.
     * @param int $musicVideoId The music video primary key.
     *
     * @return int The ID of the newly inserted row.
     *
     * @throws RuntimeException When the music video is already in the playlist.
     */
    public function insert(int $playlistId, int $musicVideoId): int
    {
        $table = $this->table();

        // Uniqueness check — requirement 5.3
        $exists = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}`
                 WHERE playlist_id = %d AND music_video_id = %d",
                $playlistId,
                $musicVideoId,
            ),
        );

        if ($exists > 0) {
            throw new RuntimeException(
                sprintf(
                    'Music video %d is already in playlist %d.',
                    $musicVideoId,
                    $playlistId,
                ),
            );
        }

        // Determine next position
        $maxPosition = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COALESCE(MAX(position), -1) FROM `{$table}` WHERE playlist_id = %d",
                $playlistId,
            ),
        );

        $this->wpdb->insert(
            $table,
            [
                'playlist_id'    => $playlistId,
                'music_video_id' => $musicVideoId,
                'position'       => $maxPosition + 1,
            ],
            ['%d', '%d', '%d'],
        );

        $newId = (int) $this->wpdb->insert_id;

        // Mantém item_count desnormalizado em mv_playlists
        $playlistTable = $this->wpdb->prefix . 'mv_playlists';
        $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE `{$playlistTable}` SET item_count = (SELECT COUNT(*) FROM `{$table}` WHERE playlist_id = %d) WHERE id = %d",
                $playlistId,
                $playlistId,
            ),
        );

        return $newId;
    }

    /**
     * Remove a music video from a playlist.
     *
     * @param int $playlistId   The playlist primary key.
     * @param int $musicVideoId The music video primary key.
     *
     * @return bool True when a row was deleted, false when not found.
     */
    public function delete(int $playlistId, int $musicVideoId): bool
    {
        $table = $this->table();

        $affected = $this->wpdb->delete(
            $table,
            [
                'playlist_id'    => $playlistId,
                'music_video_id' => $musicVideoId,
            ],
            ['%d', '%d'],
        );

        if ($affected !== false && $affected > 0) {
            $playlistTable = $this->wpdb->prefix . 'mv_playlists';
            $this->wpdb->query(
                $this->wpdb->prepare(
                    "UPDATE `{$playlistTable}` SET item_count = GREATEST(0, (SELECT COUNT(*) FROM `{$table}` WHERE playlist_id = %d)) WHERE id = %d",
                    $playlistId,
                    $playlistId,
                ),
            );
            return true;
        }

        return false;
    }

    /**
     * Reorder playlist items by updating the position field for each entry.
     *
     * $orderedMvIds must contain the music_video_id values in the desired order.
     * Each entry receives a 0-based position equal to its index in the array.
     *
     * The update is performed inside a transaction so that a partial failure
     * does not leave the playlist in an inconsistent state.
     *
     * Requirement 5.4 — Users can reorder playlist items; position field is
     * updated accordingly.
     *
     * @param int        $playlistId   The playlist primary key.
     * @param list<int>  $orderedMvIds Music video IDs in the desired order.
     *
     * @return bool True when all positions were updated successfully.
     */
    public function updatePositions(int $playlistId, array $orderedMvIds): bool
    {
        if (empty($orderedMvIds)) {
            return true;
        }

        $table = $this->table();

        $this->wpdb->query('START TRANSACTION');

        foreach ($orderedMvIds as $position => $musicVideoId) {
            $result = $this->wpdb->query(
                $this->wpdb->prepare(
                    "UPDATE `{$table}`
                     SET position = %d
                     WHERE playlist_id = %d AND music_video_id = %d",
                    $position,
                    $playlistId,
                    (int) $musicVideoId,
                ),
            );

            if ($result === false) {
                $this->wpdb->query('ROLLBACK');

                return false;
            }
        }

        $this->wpdb->query('COMMIT');

        return true;
    }
}

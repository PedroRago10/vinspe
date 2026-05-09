<?php

declare(strict_types=1);

namespace Vinspe\Modules\Lists\Repositories;

use RuntimeException;

/**
 * Repository for the mv_list_items custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * Requirement 5.2, 5.3, 5.4, 12.4 — List item storage, uniqueness
 * enforcement, reordering and prepared statements for all custom SQL.
 */
final class UserListItemRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    // -------------------------------------------------------------------------
    // Table helper
    // -------------------------------------------------------------------------

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_list_items';
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Return all items of a list ordered by position ascending.
     *
     * Requirement 5.2 — Items stored with list_id, music_video_id,
     * position and added_at; returned ordered by position.
     *
     * @param int $listId The list primary key.
     *
     * @return list<object>
     */
    public function findByList(int $listId): array
    {
        $table = $this->table();

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}`
                 WHERE list_id = %d
                 ORDER BY position ASC",
                $listId,
            ),
        );

        return $rows ?? [];
    }

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Insert a music video into a list.
     *
     * Checks uniqueness of (list_id, music_video_id) before inserting and
     * throws a RuntimeException when the combination already exists.
     *
     * The new item is appended at the end (position = max(position) + 1).
     *
     * Requirement 5.2 — Items stored in mv_list_items.
     * Requirement 5.3 — Duplicate music video in the same list is rejected.
     *
     * @param int $listId       The list primary key.
     * @param int $musicVideoId The music video primary key.
     *
     * @return int The ID of the newly inserted row.
     *
     * @throws RuntimeException When the music video is already in the list.
     */
    public function insert(int $listId, int $musicVideoId): int
    {
        $table = $this->table();

        // Uniqueness check — requirement 5.3
        $exists = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}`
                 WHERE list_id = %d AND music_video_id = %d",
                $listId,
                $musicVideoId,
            ),
        );

        if ($exists > 0) {
            throw new RuntimeException(
                sprintf(
                    'Music video %d is already in list %d.',
                    $musicVideoId,
                    $listId,
                ),
            );
        }

        // Determine next position
        $maxPosition = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COALESCE(MAX(position), -1) FROM `{$table}` WHERE list_id = %d",
                $listId,
            ),
        );

        $this->wpdb->insert(
            $table,
            [
                'list_id'        => $listId,
                'music_video_id' => $musicVideoId,
                'position'       => $maxPosition + 1,
            ],
            ['%d', '%d', '%d'],
        );

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Remove a music video from a list.
     *
     * @param int $listId       The list primary key.
     * @param int $musicVideoId The music video primary key.
     *
     * @return bool True when a row was deleted, false when not found.
     */
    public function delete(int $listId, int $musicVideoId): bool
    {
        $table = $this->table();

        $affected = $this->wpdb->delete(
            $table,
            [
                'list_id'        => $listId,
                'music_video_id' => $musicVideoId,
            ],
            ['%d', '%d'],
        );

        return $affected !== false && $affected > 0;
    }

    /**
     * Reorder list items by updating the position field for each entry.
     *
     * $orderedMvIds must contain the music_video_id values in the desired order.
     * Each entry receives a 0-based position equal to its index in the array.
     *
     * The update is performed inside a transaction so that a partial failure
     * does not leave the list in an inconsistent state.
     *
     * Requirement 5.4 — Users can reorder list items; position field is
     * updated accordingly.
     *
     * @param int        $listId       The list primary key.
     * @param list<int>  $orderedMvIds Music video IDs in the desired order.
     *
     * @return bool True when all positions were updated successfully.
     */
    public function updatePositions(int $listId, array $orderedMvIds): bool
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
                     WHERE list_id = %d AND music_video_id = %d",
                    $position,
                    $listId,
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

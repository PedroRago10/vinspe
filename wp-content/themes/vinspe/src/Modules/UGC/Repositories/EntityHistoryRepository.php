<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC\Repositories;

/**
 * Persistence layer for entity edit history stored in `mv_entity_history`.
 *
 * Records a JSON snapshot of an entity's state before a UGC contribution
 * is applied, enabling full audit trail and rollback capability.
 *
 * All queries use $wpdb->prepare() to prevent SQL injection.
 * Requirement: 6.5
 */
class EntityHistoryRepository
{
    public function __construct(private readonly \wpdb $wpdb) {}

    /**
     * Insert a history snapshot for an entity.
     *
     * Called before applying an approved UGC contribution so that the
     * previous state is preserved in `mv_entity_history`.
     *
     * Requirement 6.5 — store previous entity versions before applying UGC.
     *
     * @param string       $objectType     One of: music_video, artist, director, studio.
     * @param int          $objectId       Internal ID of the entity being edited.
     * @param int|null     $contributionId ID of the contribution that triggered the edit; null for admin edits.
     * @param array<mixed> $snapshot       Full entity state at the time of the snapshot, serialised as JSON.
     * @param int|null     $createdBy      WordPress user ID of the actor; null for system operations.
     * @return int Inserted row ID.
     * @throws \RuntimeException When the insert fails.
     */
    public function insert(
        string $objectType,
        int $objectId,
        ?int $contributionId,
        array $snapshot,
        ?int $createdBy
    ): int {
        $table = $this->wpdb->prefix . 'mv_entity_history';

        $result = $this->wpdb->insert(
            $table,
            [
                'object_type'     => $objectType,
                'object_id'       => $objectId,
                'contribution_id' => $contributionId,   // null stored as SQL NULL
                'snapshot'        => wp_json_encode($snapshot),
                'created_by'      => $createdBy,        // null stored as SQL NULL
                'created_at'      => current_time('mysql', true),
            ],
            ['%s', '%d', '%d', '%s', '%d', '%s']
        );

        if ($result === false) {
            throw new \RuntimeException(
                'EntityHistoryRepository::insert failed: ' . $this->wpdb->last_error
            );
        }

        return (int) $this->wpdb->insert_id;
    }
}

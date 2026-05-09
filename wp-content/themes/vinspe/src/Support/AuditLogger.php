<?php

declare(strict_types=1);

namespace Vinspe\Support;

/**
 * Writes audit log entries to the mv_audit_log custom table.
 *
 * All sensitive administrative actions must be logged here:
 * UGC approval/rejection, entity deletion, permission changes,
 * ad campaign management and import job lifecycle events.
 *
 * Requirement 12.7 — Audit log for all sensitive admin actions.
 */
class AuditLogger
{
    /**
     * @param \wpdb $wpdb WordPress database object.
     */
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    /**
     * Write a single audit log entry.
     *
     * @param int                  $userId     The ID of the user performing the action (0 for system).
     * @param string               $action     Machine-readable action identifier (e.g. "ugc.approved").
     * @param string               $objectType The type of the affected object (e.g. "music_video").
     * @param int|null             $objectId   The ID of the affected object, or null for global actions.
     * @param array<string, mixed> $context    Additional context data serialised as JSON.
     */
    public function log(
        int $userId,
        string $action,
        string $objectType,
        ?int $objectId = null,
        array $context = [],
    ): void {
        $table = $this->wpdb->prefix . 'mv_audit_log';

        $this->wpdb->insert(
            $table,
            [
                'user_id'     => $userId,
                'action'      => $action,
                'object_type' => $objectType,
                'object_id'   => $objectId,
                'context'     => wp_json_encode($context),
                'created_at'  => current_time('mysql', true),
            ],
            ['%d', '%s', '%s', '%d', '%s', '%s'],
        );
    }

    /**
     * Convenience method for logging UGC approval.
     *
     * @param int                  $moderatorId  The moderator's user ID.
     * @param int                  $contributionId The contribution being approved.
     * @param array<string, mixed> $context      Additional context.
     */
    public function logUgcApproved(int $moderatorId, int $contributionId, array $context = []): void
    {
        $this->log($moderatorId, 'ugc.approved', 'contribution', $contributionId, $context);
    }

    /**
     * Convenience method for logging UGC rejection.
     *
     * @param int                  $moderatorId    The moderator's user ID.
     * @param int                  $contributionId The contribution being rejected.
     * @param string               $reason         The rejection reason.
     * @param array<string, mixed> $context        Additional context.
     */
    public function logUgcRejected(
        int $moderatorId,
        int $contributionId,
        string $reason,
        array $context = [],
    ): void {
        $this->log(
            $moderatorId,
            'ugc.rejected',
            'contribution',
            $contributionId,
            array_merge($context, ['reason' => $reason]),
        );
    }

    /**
     * Convenience method for logging entity deletion.
     *
     * @param int    $userId     The user performing the deletion.
     * @param string $entityType The type of entity deleted.
     * @param int    $entityId   The ID of the deleted entity.
     */
    public function logEntityDeleted(int $userId, string $entityType, int $entityId): void
    {
        $this->log($userId, 'entity.deleted', $entityType, $entityId);
    }

    /**
     * Convenience method for logging user permission changes.
     *
     * @param int                  $adminId  The admin performing the change.
     * @param int                  $targetId The user whose permissions changed.
     * @param array<string, mixed> $context  Old and new roles/capabilities.
     */
    public function logPermissionChanged(int $adminId, int $targetId, array $context = []): void
    {
        $this->log($adminId, 'user.permission_changed', 'user', $targetId, $context);
    }
}

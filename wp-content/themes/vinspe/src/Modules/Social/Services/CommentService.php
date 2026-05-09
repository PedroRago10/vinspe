<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Services;

use Vinspe\Modules\Social\Models\CommentInput;
use Vinspe\Modules\Social\Repositories\CommentRepository;
use Vinspe\Support\ValidationException;

/**
 * Orchestrates comment creation, deletion and spam moderation.
 *
 * Responsibilities:
 *  - Enforce the maximum nesting depth of 2 levels (comment + one reply).
 *  - Persist comments via CommentRepository.
 *  - Soft-delete comments by setting their status to 'hidden'.
 *  - Mark comments as spam and notify moderators via a WordPress action hook.
 *
 * Requirements: 4.9, 4.10, 4.11
 */
class CommentService
{
    public function __construct(
        private readonly CommentRepository $commentRepo,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Post a new comment on behalf of $userId.
     *
     * When $input->parentId is set the method validates that the parent comment
     * is itself a root comment (parent_id IS NULL). This enforces the maximum
     * nesting depth of 2 levels: a root comment and a single reply level.
     *
     * Throws ValidationException with field 'parent_id' when the depth limit
     * would be exceeded.
     *
     * Returns the auto-increment ID of the newly created comment.
     *
     * Requirements: 4.9, 4.10
     *
     * @throws ValidationException When the reply would exceed depth 2.
     * @throws \RuntimeException   When the parent comment does not exist.
     */
    public function post(CommentInput $input, int $userId): int
    {
        if ($input->parentId !== null) {
            $this->validateDepth($input->parentId);
        }

        $commentId = $this->commentRepo->insert(
            userId:     $userId,
            objectType: $input->objectType,
            objectId:   $input->objectId,
            text:       $input->text,
            parentId:   $input->parentId,
        );

        return $commentId;
    }

    /**
     * Soft-delete a comment by setting its status to 'hidden'.
     *
     * The comment record is preserved in the database for audit purposes;
     * it is simply hidden from public views.
     *
     * Returns true on success, false when the underlying update failed.
     *
     * Requirement 4.9
     */
    public function delete(int $commentId, int $userId): bool
    {
        return $this->commentRepo->updateStatus($commentId, 'hidden');
    }

    /**
     * Mark a comment as spam, hide it and notify moderators.
     *
     * Sets the comment status to 'spam' and fires the WordPress action
     * `mvp/comment_spam` so that any registered moderator notification
     * listeners can react (e.g. send an email, create a moderation queue
     * entry, etc.).
     *
     * Returns true on success, false when the underlying update failed.
     *
     * Requirement 4.11
     */
    public function markAsSpam(int $commentId): bool
    {
        $updated = $this->commentRepo->updateStatus($commentId, 'spam');

        if ($updated) {
            // Notify moderators via WordPress hook so that any registered
            // listener (email notification, moderation dashboard, etc.) can
            // react without coupling this service to a specific notification
            // implementation.
            do_action('mvp/comment_spam', $commentId);
        }

        return $updated;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Validate that replying to $parentId would not exceed depth 2.
     *
     * The rule is: a reply is only allowed when the parent comment is itself
     * a root comment (parent_id IS NULL). If the parent already has a parent,
     * the resulting depth would be 3, which is not allowed.
     *
     * Throws ValidationException with field 'parent_id' when the depth limit
     * would be exceeded.
     *
     * Throws \RuntimeException when the parent comment cannot be found.
     *
     * Requirement 4.10
     *
     * @throws ValidationException
     * @throws \RuntimeException
     */
    private function validateDepth(int $parentId): void
    {
        $parent = $this->commentRepo->findById($parentId);

        if ($parent === null) {
            throw new \RuntimeException(
                sprintf('Parent comment %d not found.', $parentId)
            );
        }

        // If the parent already has a parent, adding a reply would create
        // depth 3, which exceeds the maximum of 2.
        if ($parent->parent_id !== null) {
            throw ValidationException::forField(
                'parent_id',
                'Maximum comment nesting depth of 2 levels exceeded.'
            );
        }
    }
}

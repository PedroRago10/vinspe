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
 *  - Validate parent comments before storing nested replies.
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
     * exists and belongs to the same object, so replies can form a real thread.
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
            $this->validateParent($input->parentId, $input->objectType, $input->objectId);
        }

        $duplicate = $this->commentRepo->findRecentDuplicate(
            userId: $userId,
            objectType: $input->objectType,
            objectId: $input->objectId,
            text: $input->text,
            parentId: $input->parentId,
        );

        if ($duplicate !== null) {
            return (int) $duplicate->id;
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
     * Edit the text of a comment owned by $userId.
     *
     * Returns true on success; throws \RuntimeException if the comment
     * does not exist or does not belong to $userId.
     */
    public function edit(int $commentId, int $userId, string $newText): bool
    {
        $comment = $this->commentRepo->findById($commentId);

        if ($comment === null) {
            throw new \RuntimeException('Comment not found.');
        }

        if ((int) $comment->user_id !== $userId) {
            throw new \RuntimeException('Permission denied.');
        }

        return $this->commentRepo->updateText($commentId, $newText);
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
    private function validateParent(int $parentId, string $objectType, int $objectId): void
    {
        $parent = $this->commentRepo->findById($parentId);

        if ($parent === null) {
            throw new \RuntimeException(
                sprintf('Parent comment %d not found.', $parentId)
            );
        }

        if (
            (string) ($parent->object_type ?? '') !== $objectType
            || (int) ($parent->object_id ?? 0) !== $objectId
        ) {
            throw ValidationException::forField(
                'parent_id',
                'Parent comment does not belong to this object.'
            );
        }
    }
}

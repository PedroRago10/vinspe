<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC\Services;

use Vinspe\Modules\UGC\Repositories\ContributionRepository;
use Vinspe\Support\PaginatedResult;

/**
 * Business logic for UGC contribution submission and user-level queries.
 *
 * Orchestrates ContributionRepository and enforces the consecutive-rejection
 * rule defined in Requirement 6.7: when a user has 5 or more consecutive
 * rejected contributions the hook `mvp/user_flagged_for_review` is fired so
 * that moderators can take action.
 *
 * Requirements: 6.1, 6.7
 */
class ContributionService
{
    /**
     * Number of consecutive rejections that triggers the flag hook.
     */
    private const REJECTION_THRESHOLD = 5;

    public function __construct(
        private readonly ContributionRepository $contributionRepo,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Submit a new UGC contribution on behalf of a user.
     *
     * The contribution is stored with status = 'pending' and moderator_id = null
     * as required by Requirement 6.1.
     *
     * After a successful insert the method checks whether the user has reached
     * the consecutive-rejection threshold (Requirement 6.7). When the threshold
     * is met the WordPress action `mvp/user_flagged_for_review` is fired with
     * the user ID as its sole argument, allowing listeners to notify moderators.
     *
     * @param int          $userId     WordPress user ID of the contributor.
     * @param string       $objectType One of: music_video, artist, director, studio.
     * @param int|null     $objectId   Existing entity ID; null for new-entity proposals.
     * @param array<mixed> $payload    Proposed data to be stored as JSON.
     * @return int The auto-increment ID of the newly created contribution.
     * @throws \RuntimeException When the underlying insert fails.
     */
    public function submit(
        int $userId,
        string $objectType,
        ?int $objectId,
        array $payload
    ): int {
        $contributionId = $this->contributionRepo->insert(
            $userId,
            $objectType,
            $objectId,
            $payload,
        );

        // Requirement 6.7 — flag user when consecutive rejections >= threshold.
        $consecutiveRejections = $this->getConsecutiveRejections($userId);

        if ($consecutiveRejections >= self::REJECTION_THRESHOLD) {
            /**
             * Fires when a user has accumulated too many consecutive rejections.
             *
             * Listeners should notify moderators so they can review the user's
             * account and decide whether to restrict submission privileges.
             *
             * @param int $userId WordPress user ID of the flagged contributor.
             */
            do_action('mvp/user_flagged_for_review', $userId);
        }

        return $contributionId;
    }

    /**
     * Count how many consecutive 'rejected' contributions the user has,
     * counting from the most recent submission backwards.
     *
     * The count stops as soon as a non-rejected contribution is encountered,
     * so a single approved or pending contribution resets the streak to zero.
     *
     * @param int $userId WordPress user ID.
     * @return int Number of consecutive rejections (0 when none).
     */
    public function getConsecutiveRejections(int $userId): int
    {
        // Fetch the last N contributions ordered newest-first.
        // We only need REJECTION_THRESHOLD rows to determine whether the
        // threshold has been reached, so we cap the query at that limit.
        $result = $this->contributionRepo->findByUser(
            $userId,
            page:    1,
            perPage: self::REJECTION_THRESHOLD,
        );

        $count = 0;

        foreach ($result->getItems() as $contribution) {
            if (($contribution->status ?? '') === 'rejected') {
                $count++;
            } else {
                // Streak broken — stop counting.
                break;
            }
        }

        return $count;
    }

    /**
     * Return a paginated list of contributions submitted by a specific user.
     *
     * Delegates entirely to ContributionRepository::findByUser() so that
     * callers do not need to depend on the repository directly.
     *
     * Requirement 6.6 — user profile shows contribution history with status.
     *
     * @param int $userId  WordPress user ID.
     * @param int $page    1-based page number (default: 1).
     * @param int $perPage Items per page (default: 20).
     * @return PaginatedResult
     */
    public function getPendingForUser(
        int $userId,
        int $page = 1,
        int $perPage = 20,
    ): PaginatedResult {
        return $this->contributionRepo->findByUser($userId, $page, $perPage);
    }

    /**
     * Return a paginated list of all pending contributions (moderation queue).
     *
     * Delegates to ContributionRepository::findPending() which orders results
     * by created_at ASC (oldest first) so moderators process them in order.
     *
     * Requirement 6.2 — moderation queue accessible only to Moderators.
     *
     * @param int $page    1-based page number (default: 1).
     * @param int $perPage Items per page (default: 20).
     * @return PaginatedResult
     */
    public function getPending(int $page = 1, int $perPage = 20): PaginatedResult
    {
        return $this->contributionRepo->findPending($page, $perPage);
    }
}

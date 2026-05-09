<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC\Services;

use Vinspe\Modules\UGC\Repositories\ContributionRepository;
use Vinspe\Support\PaginatedResult;

/**
 * Calculates and exposes the reputation score for a user based on their
 * UGC contribution history.
 *
 * Score formula (Requirement 6.8):
 *   +10 per approved contribution
 *    -5 per rejected contribution
 *     0 for pending contributions
 *
 * The final score is clamped to a minimum of 0 (never negative).
 *
 * Requirements: 6.8
 */
class ReputationService
{
    /** Points awarded for each approved contribution. */
    private const POINTS_APPROVED = 10;

    /** Points deducted for each rejected contribution. */
    private const POINTS_REJECTED = 5;

    /**
     * Large page size used when fetching all contributions for score
     * calculation. Kept intentionally high to retrieve the full history
     * in a single query for users with typical contribution volumes.
     */
    private const SCORE_FETCH_PER_PAGE = 1000;

    public function __construct(
        private readonly ContributionRepository $contributionRepo,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Calculate the reputation score for a user.
     *
     * Fetches all contributions by the user and applies the scoring formula:
     *   +10 for each 'approved' contribution
     *    -5 for each 'rejected' contribution
     *     0 for 'pending' contributions
     *
     * The returned value is always >= 0.
     *
     * Requirement 6.8.
     *
     * @param int $userId WordPress user ID.
     * @return int Reputation score (minimum 0).
     */
    public function getScore(int $userId): int
    {
        $result = $this->contributionRepo->findByUser(
            $userId,
            page:    1,
            perPage: self::SCORE_FETCH_PER_PAGE,
        );

        $score = 0;

        foreach ($result->getItems() as $contribution) {
            $status = $contribution->status ?? '';

            if ($status === 'approved') {
                $score += self::POINTS_APPROVED;
            } elseif ($status === 'rejected') {
                $score -= self::POINTS_REJECTED;
            }
            // 'pending' contributions contribute 0 points — no action needed.
        }

        // Score is clamped to a minimum of 0.
        return max(0, $score);
    }

    /**
     * Return a paginated history of contributions for a user.
     *
     * Delegates entirely to ContributionRepository::findByUser() so that
     * callers can display the full contribution history with statuses on the
     * user profile page (Requirement 6.6).
     *
     * Requirement 6.8.
     *
     * @param int $userId  WordPress user ID.
     * @param int $page    1-based page number (default: 1).
     * @param int $perPage Items per page (default: 20).
     * @return PaginatedResult
     */
    public function getHistory(int $userId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        return $this->contributionRepo->findByUser($userId, $page, $perPage);
    }
}

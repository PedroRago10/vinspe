<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Services;

use Vinspe\Modules\Reviews\Models\ReviewDTO;
use Vinspe\Modules\Reviews\Models\ReviewInput;
use Vinspe\Modules\Reviews\Repositories\ReviewRepository;
use Vinspe\Modules\Reviews\Repositories\ReviewRepositoryInterface;
use Vinspe\Support\PaginatedResult;
use Vinspe\Support\ValidationException;

/**
 * Orchestrates all business logic for the Reviews domain.
 *
 * Responsibilities:
 *  - Validate input via ReviewValidator.
 *  - Enforce duplicate-submission rule (one review per user per music video).
 *  - Delegate persistence to ReviewRepository.
 *  - Trigger rating recalculation via RatingCalculator after every write.
 *  - Fire WordPress action hooks for external integrations.
 *
 * Requirements:
 *   3.3  — Store reviews in mv_reviews with all required fields.
 *   3.4  — Reject duplicate reviews (user + music_video uniqueness).
 *   3.5  — Recalculate and store avg_rating after insert/update.
 *   3.6  — Recalculate and store avg sub-ratings after insert/update.
 *   3.7  — Rankings calculable from denormalised averages.
 *   3.8  — Record previous version in history before update.
 *   3.10 — Expose total review count alongside averages.
 *   11.2 — Invalidate cache automatically when data changes.
 */
final class ReviewService
{
    public function __construct(
        private readonly ReviewRepositoryInterface $reviewRepo,
        private readonly ReviewValidator           $validator,
        private readonly RatingCalculator          $calculator,
    ) {}

    // -------------------------------------------------------------------------
    // Write operations
    // -------------------------------------------------------------------------

    /**
     * Submit a new review for a music video.
     *
     * Flow:
     *  1. Validate the input (rating range, sub-rating range, precision).
     *  2. Check for an existing review by the same user for the same video.
     *  3. Insert the new review row.
     *  4. Recalculate and persist denormalised rating averages.
     *  5. Fire the `mvp/review_published` action hook.
     *  6. Return the freshly inserted ReviewDTO.
     *
     * Requirements 3.3, 3.4, 3.5, 3.6, 11.2.
     *
     * @param ReviewInput $input  Validated input value object.
     * @param int         $userId WordPress user ID of the submitting user.
     *
     * @return ReviewDTO The newly created review.
     *
     * @throws ValidationException If input is invalid or a duplicate review exists.
     * @throws \RuntimeException   If the database insert fails.
     */
    public function submit(ReviewInput $input, int $userId): ReviewDTO
    {
        // 1. Validate rating and sub-ratings.
        $this->validator->validate($input);

        // 2. Enforce one-review-per-user-per-video rule (Requirement 3.4).
        $existing = $this->reviewRepo->findByUserAndMV($userId, $input->musicVideoId);

        if ($existing !== null) {
            throw ValidationException::forField(
                'review',
                'Você já avaliou este videoclipe. Edite sua avaliação existente.',
            );
        }

        // 3. Persist the new review.
        $reviewId = $this->reviewRepo->insert(
            $userId,
            $input->musicVideoId,
            $input->rating,
            $input->subRatings,
            $input->reviewText,
        );

        if ($reviewId === 0) {
            throw new \RuntimeException(
                'Falha ao inserir a review no banco de dados.',
            );
        }

        // 4. Recalculate denormalised averages (Requirements 3.5, 3.6).
        $this->calculator->recalculate($input->musicVideoId);

        // 5. Fire hook for external integrations (Requirement 11.2 / hook contract).
        do_action('mvp/review_published', $reviewId, $userId, $input->musicVideoId);

        // 6. Return the persisted DTO.
        $dto = $this->reviewRepo->findById($reviewId);

        if ($dto === null) {
            throw new \RuntimeException(
                "Review inserida (id={$reviewId}) não encontrada após inserção.",
            );
        }

        return $dto;
    }

    /**
     * Update an existing review owned by the given user.
     *
     * Flow:
     *  1. Fetch the review and verify ownership.
     *  2. Validate the new input.
     *  3. Persist the update (repository snapshots history before writing).
     *  4. Recalculate denormalised averages.
     *  5. Return the updated ReviewDTO.
     *
     * Requirements 3.5, 3.6, 3.8, 11.2.
     *
     * @param int         $reviewId Review primary key.
     * @param ReviewInput $input    New values for the review.
     * @param int         $userId   WordPress user ID performing the update.
     *
     * @return ReviewDTO The updated review.
     *
     * @throws ValidationException If input is invalid or the user does not own the review.
     * @throws \RuntimeException   If the review is not found or the update fails.
     */
    public function update(int $reviewId, ReviewInput $input, int $userId): ReviewDTO
    {
        // 1. Ownership check.
        $review = $this->fetchAndAssertOwnership($reviewId, $userId);

        // 2. Validate new input.
        $this->validator->validate($input);

        // 3. Persist update (ReviewRepository::update snapshots history — Requirement 3.8).
        $success = $this->reviewRepo->update(
            $reviewId,
            $input->rating,
            $input->subRatings,
            $input->reviewText,
        );

        if ($success === false) {
            throw new \RuntimeException(
                "Falha ao atualizar a review id={$reviewId}.",
            );
        }

        // 4. Recalculate denormalised averages (Requirements 3.5, 3.6).
        $this->calculator->recalculate($review->musicVideoId);

        // 5. Return the updated DTO.
        $updated = $this->reviewRepo->findById($reviewId);

        if ($updated === null) {
            throw new \RuntimeException(
                "Review id={$reviewId} não encontrada após atualização.",
            );
        }

        return $updated;
    }

    /**
     * Delete a review owned by the given user.
     *
     * Flow:
     *  1. Fetch the review and verify ownership.
     *  2. Delete the row.
     *  3. Recalculate denormalised averages for the affected music video.
     *
     * Requirement 11.2 — Invalidate cache when data changes.
     *
     * @param int $reviewId Review primary key.
     * @param int $userId   WordPress user ID performing the deletion.
     *
     * @throws ValidationException If the user does not own the review.
     * @throws \RuntimeException   If the review is not found or the deletion fails.
     */
    public function delete(int $reviewId, int $userId): void
    {
        // 1. Ownership check — also captures musicVideoId before deletion.
        $review = $this->fetchAndAssertOwnership($reviewId, $userId);

        $musicVideoId = $review->musicVideoId;

        // 2. Delete the row.
        $success = $this->reviewRepo->delete($reviewId);

        if ($success === false) {
            throw new \RuntimeException(
                "Falha ao excluir a review id={$reviewId}.",
            );
        }

        // 3. Recalculate denormalised averages (Requirements 3.5, 3.6).
        $this->calculator->recalculate($musicVideoId);
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Return a paginated list of published reviews for a music video.
     *
     * Requirement 3.10 — Display total review count alongside averages.
     *
     * @param int $mvId    Internal music video ID.
     * @param int $page    1-based page number (default: 1).
     * @param int $perPage Items per page (default: 20).
     *
     * @return PaginatedResult<ReviewDTO>
     */
    public function getForMusicVideo(int $mvId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        return $this->reviewRepo->getForMusicVideo($mvId, $page, $perPage);
    }

    /**
     * Return the review submitted by a specific user for a specific music video,
     * or null if the user has not yet reviewed it.
     *
     * @param int $mvId   Internal music video ID.
     * @param int $userId WordPress user ID.
     *
     * @return ReviewDTO|null
     */
    public function getUserReview(int $mvId, int $userId): ?ReviewDTO
    {
        return $this->reviewRepo->findByUserAndMV($userId, $mvId);
    }

    /**
     * Trigger a full recalculation of the denormalised rating averages for a
     * music video without requiring a review write operation.
     *
     * Useful for administrative repair tasks or after bulk imports.
     *
     * Requirements 3.5, 3.6.
     *
     * @param int $mvId Internal music video ID.
     */
    public function recalculateAverages(int $mvId): void
    {
        $this->calculator->recalculate($mvId);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Fetch a review by ID and assert that it belongs to the given user.
     *
     * @param int $reviewId Review primary key.
     * @param int $userId   Expected owner's WordPress user ID.
     *
     * @return ReviewDTO The fetched review.
     *
     * @throws \RuntimeException   If the review does not exist.
     * @throws ValidationException If the review belongs to a different user.
     */
    private function fetchAndAssertOwnership(int $reviewId, int $userId): ReviewDTO
    {
        $review = $this->reviewRepo->findById($reviewId);

        if ($review === null) {
            throw new \RuntimeException(
                "Review id={$reviewId} não encontrada.",
            );
        }

        if ($review->userId !== $userId) {
            throw ValidationException::forField(
                'review',
                'Você não tem permissão para modificar esta avaliação.',
            );
        }

        return $review;
    }
}

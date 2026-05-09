<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Repositories;

use Vinspe\Modules\Reviews\Models\ReviewDTO;
use Vinspe\Support\PaginatedResult;

/**
 * Contract for the Reviews repository.
 *
 * Extracted to allow unit testing of ReviewService and RatingCalculator
 * without depending on the concrete final ReviewRepository class.
 *
 * Requirements:
 *   3.3  — Store reviews in mv_reviews with all required fields.
 *   3.4  — Reject duplicate reviews (user + music_video uniqueness).
 *   3.5  — Recalculate and store avg_rating after insert/update.
 *   3.6  — Recalculate and store avg sub-ratings after insert/update.
 *   3.8  — Record previous version in mv_reviews_history before update.
 *   3.10 — Expose total review count alongside averages.
 */
interface ReviewRepositoryInterface
{
    /**
     * Find a single review by its primary key.
     */
    public function findById(int $id): ?ReviewDTO;

    /**
     * Find a review by user and music video IDs.
     * Used for duplicate-submission checks (Requirement 3.4).
     */
    public function findByUserAndMV(int $userId, int $musicVideoId): ?ReviewDTO;

    /**
     * Return a paginated list of published reviews for a music video.
     *
     * @return PaginatedResult<ReviewDTO>
     */
    public function getForMusicVideo(int $mvId, int $page = 1, int $perPage = 20): PaginatedResult;

    /**
     * Count the total number of reviews submitted by a user.
     */
    public function countByUser(int $userId): int;

    /**
     * Return aggregate statistics for all published reviews of a music video.
     *
     * @return array{
     *   avg_rating: float,
     *   rating_count: int,
     *   avg_direction: float|null,
     *   avg_photography: float|null,
     *   avg_music: float|null,
     *   avg_editing: float|null,
     *   avg_creativity: float|null,
     * }
     */
    public function getAggregates(int $mvId): array;

    /**
     * Insert a new review row and return the new primary key.
     *
     * @param array<string, float|null> $subRatings
     */
    public function insert(
        int $userId,
        int $musicVideoId,
        float $rating,
        array $subRatings,
        ?string $reviewText,
    ): int;

    /**
     * Update an existing review.
     * Before applying the update, a snapshot is written to mv_reviews_history.
     *
     * @param array<string, float|null> $subRatings
     */
    public function update(
        int $id,
        float $rating,
        array $subRatings,
        ?string $reviewText,
    ): bool;

    /**
     * Delete a review by its primary key.
     */
    public function delete(int $id): bool;

    /**
     * Atomically increment the like_count for a review.
     */
    public function incrementLikeCount(int $id): bool;
}

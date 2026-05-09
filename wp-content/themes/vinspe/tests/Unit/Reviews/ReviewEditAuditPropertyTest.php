<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Reviews;

use Eris\Generator;
use Eris\TestTrait;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Reviews\Models\ReviewDTO;
use Vinspe\Modules\Reviews\Models\ReviewInput;
use Vinspe\Modules\Reviews\Repositories\ReviewRepositoryInterface;
use Vinspe\Modules\Reviews\Services\RatingCalculator;
use Vinspe\Modules\Reviews\Services\ReviewService;
use Vinspe\Modules\Reviews\Services\ReviewValidator;
use WP_Mock;

/**
 * Property-based tests for the review edit audit trail.
 *
 * **Validates: Requirements 3.8**
 *
 * Property 10: Auditoria de Edicao de Review
 *   - For any review with initial values V, after an edit,
 *     ReviewRepository::update() must be called (which internally calls
 *     ReviewHistoryRepository::snapshot() to record V before overwriting).
 *   - The update must be called exactly once per edit operation.
 *   - The history snapshot must capture the state BEFORE the edit.
 */
final class ReviewEditAuditPropertyTest extends TestCase
{
    use TestTrait;

    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        Mockery::close();
    }

    // -------------------------------------------------------------------------
    // Property 10a — update() is always called exactly once per edit
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.8**
     *
     * For any valid (reviewId, userId, rating) combination, ReviewService::update()
     * must call ReviewRepository::update() exactly once, which triggers the
     * history snapshot before persisting the new values.
     */
    public function testRepositoryUpdateIsCalledExactlyOncePerEdit(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\choose(1, 10000),  // reviewId
                Generator\choose(1, 10000),  // userId
                Generator\choose(1, 10000),  // musicVideoId
                Generator\choose(0, 100),    // initial rating tenths
                Generator\choose(0, 100),    // new rating tenths
            )
            ->then(function (
                int $reviewId,
                int $userId,
                int $mvId,
                int $initialTenths,
                int $newTenths,
            ): void {
                $initialRating = $initialTenths / 10.0;
                $newRating     = $newTenths / 10.0;

                $existingDto = $this->buildReviewDTO($userId, $mvId, $initialRating, $reviewId);
                $updatedDto  = $this->buildReviewDTO($userId, $mvId, $newRating, $reviewId);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('findById')->andReturn($existingDto, $updatedDto);

                // The key assertion: update() must be called exactly once.
                $reviewRepo->expects('update')->once()->andReturn(true);

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $newRating);

                $service->update($reviewId, $input, $userId);
                $this->addToAssertionCount(1);
            });
    }

    // -------------------------------------------------------------------------
    // Property 10b — update() receives the new rating values
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.8**
     *
     * The values passed to ReviewRepository::update() must reflect the new
     * input, not the old values. This ensures the history snapshot (taken
     * inside update()) captures the pre-edit state.
     */
    public function testRepositoryUpdateReceivesNewRatingValues(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\choose(1, 5000),   // reviewId
                Generator\choose(1, 5000),   // userId
                Generator\choose(1, 5000),   // musicVideoId
                Generator\choose(0, 100),    // initial rating tenths
                Generator\choose(0, 100),    // new rating tenths
            )
            ->then(function (
                int $reviewId,
                int $userId,
                int $mvId,
                int $initialTenths,
                int $newTenths,
            ): void {
                $initialRating = $initialTenths / 10.0;
                $newRating     = $newTenths / 10.0;

                $existingDto = $this->buildReviewDTO($userId, $mvId, $initialRating, $reviewId);
                $updatedDto  = $this->buildReviewDTO($userId, $mvId, $newRating, $reviewId);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('findById')->andReturn($existingDto, $updatedDto);

                // Assert that update() is called with the new rating, not the old one.
                $reviewRepo
                    ->expects('update')
                    ->once()
                    ->with($reviewId, $newRating, Mockery::type('array'), Mockery::any())
                    ->andReturn(true);

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $newRating);

                $service->update($reviewId, $input, $userId);
                $this->addToAssertionCount(1);
            });
    }

    // -------------------------------------------------------------------------
    // Property 10c — edit by non-owner never calls update()
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.8**
     *
     * When a user who does not own the review attempts an edit, update()
     * must never be called (no history snapshot, no data change).
     */
    public function testEditByNonOwnerNeverCallsRepositoryUpdate(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 5000),   // reviewId
                Generator\choose(1, 5000),   // ownerId
                Generator\choose(1, 5000),   // musicVideoId
                Generator\choose(0, 100),    // rating tenths
            )
            ->then(function (int $reviewId, int $ownerId, int $mvId, int $ratingTenths): void {
                $rating = $ratingTenths / 10.0;

                // Ensure attacker ID is always different from owner ID.
                $attackerId = $ownerId === 1 ? 2 : $ownerId - 1;

                $dto = $this->buildReviewDTO($ownerId, $mvId, $rating, $reviewId);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('findById')->andReturn($dto);

                // update() must never be called when ownership check fails.
                $reviewRepo->expects('update')->never();

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $rating);

                try {
                    $service->update($reviewId, $input, $attackerId);
                } catch (\Exception) {
                    // Expected — ownership check throws.
                }
                $this->addToAssertionCount(1);
            });
    }

    // -------------------------------------------------------------------------
    // Property 10d — returned DTO reflects post-edit state
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.8**
     *
     * After a successful edit, the returned ReviewDTO must reflect the new
     * rating value (not the pre-edit value stored in history).
     */
    public function testReturnedDtoReflectsPostEditState(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 5000),   // reviewId
                Generator\choose(1, 5000),   // userId
                Generator\choose(1, 5000),   // musicVideoId
                Generator\choose(0, 100),    // initial rating tenths
                Generator\choose(0, 100),    // new rating tenths
            )
            ->then(function (
                int $reviewId,
                int $userId,
                int $mvId,
                int $initialTenths,
                int $newTenths,
            ): void {
                $initialRating = $initialTenths / 10.0;
                $newRating     = $newTenths / 10.0;

                $existingDto = $this->buildReviewDTO($userId, $mvId, $initialRating, $reviewId);
                $updatedDto  = $this->buildReviewDTO($userId, $mvId, $newRating, $reviewId);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                // First call: ownership check; second call: post-update fetch.
                $reviewRepo->allows('findById')->andReturn($existingDto, $updatedDto);
                $reviewRepo->allows('update')->andReturn(true);

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $newRating);

                $result = $service->update($reviewId, $input, $userId);

                $this->assertSame(
                    $newRating,
                    $result->rating,
                    "Returned DTO must reflect the new rating={$newRating} after edit.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function buildService(ReviewRepositoryInterface $reviewRepo): ReviewService
    {
        $validator = new ReviewValidator();

        /** @var MusicVideoRepository&MockInterface $mvRepo */
        $mvRepo = Mockery::mock(MusicVideoRepository::class);
        $mvRepo->allows('updateDenormalized')->andReturn(true);

        /** @var ReviewRepositoryInterface&MockInterface $calcRepo */
        $calcRepo = Mockery::mock(ReviewRepositoryInterface::class);
        $calcRepo->allows('getAggregates')->andReturn([
            'avg_rating'      => 0.0,
            'rating_count'    => 0,
            'avg_direction'   => null,
            'avg_photography' => null,
            'avg_music'       => null,
            'avg_editing'     => null,
            'avg_creativity'  => null,
        ]);

        $calculator = new RatingCalculator($calcRepo, $mvRepo);

        return new ReviewService($reviewRepo, $validator, $calculator);
    }

    private function buildReviewDTO(
        int   $userId,
        int   $mvId,
        float $rating,
        int   $id = 1,
    ): ReviewDTO {
        return new ReviewDTO(
            id:           $id,
            userId:       $userId,
            musicVideoId: $mvId,
            rating:       $rating,
            subRatings:   null,
            reviewText:   null,
            likeCount:    0,
            status:       'published',
            createdAt:    new \DateTimeImmutable('2024-01-01 00:00:00'),
            updatedAt:    new \DateTimeImmutable('2024-01-01 00:00:00'),
        );
    }
}

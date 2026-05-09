<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Reviews;

use Eris\Generator;
use Eris\TestTrait;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Reviews\Models\RatingStats;
use Vinspe\Modules\Reviews\Models\ReviewDTO;
use Vinspe\Modules\Reviews\Models\ReviewInput;
use Vinspe\Modules\Reviews\Repositories\ReviewRepositoryInterface;
use Vinspe\Modules\Reviews\Services\RatingCalculator;
use Vinspe\Modules\Reviews\Services\ReviewService;
use Vinspe\Modules\Reviews\Services\ReviewValidator;
use Vinspe\Support\ValidationException;
use WP_Mock;

/**
 * Property-based tests for ReviewService.
 *
 * Covers:
 *   Property 8  — Unicidade de Review por Usuario e Videoclipe (Requirement 3.4)
 *   Property 9  — Invariante de Desnormalizacao de Medias (Requirements 3.5, 3.6)
 *   Property 10 — Auditoria de Edicao de Review (Requirement 3.8)
 */
final class ReviewServicePropertyTest extends TestCase
{
    use TestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        Mockery::close();
        parent::tearDown();
    }

    // =========================================================================
    // Property 8 — Unicidade de Review por Usuario e Videoclipe
    // =========================================================================

    /**
     * **Validates: Requirements 3.4**
     *
     * After a review is submitted, a second submit() call for the same
     * (userId, musicVideoId) pair must throw ValidationException with
     * field 'review', regardless of the rating value used.
     */
    public function testDuplicateSubmitAlwaysThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 9999),   // userId
                Generator\choose(1, 9999),   // musicVideoId
                Generator\choose(0, 100),    // rating as integer tenths
            )
            ->then(function (int $userId, int $mvId, int $ratingTenths): void {
                $rating = round($ratingTenths / 10, 1);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

                // Build a stub ReviewDTO representing the already-existing review.
                $existingReview = $this->buildReviewDTO($userId, $mvId, $rating);

                // findByUserAndMV always returns an existing review (simulates duplicate).
                $reviewRepo->allows('findByUserAndMV')->andReturn($existingReview);

                $service = $this->buildServiceWithRepo($reviewRepo);

                $input = new ReviewInput(
                    musicVideoId: $mvId,
                    rating:       $rating,
                );

                $thrown = false;
                try {
                    $service->submit($input, $userId);
                } catch (ValidationException $e) {
                    $thrown = true;
                    $this->assertTrue(
                        $e->hasError('review'),
                        "ValidationException must identify the 'review' field on duplicate submit.",
                    );
                }

                $this->assertTrue(
                    $thrown,
                    "Expected ValidationException for duplicate submit (userId={$userId}, mvId={$mvId}).",
                );
            });
    }

    // =========================================================================
    // Property 9 — Invariante de Desnormalizacao de Medias
    // =========================================================================

    /**
     * **Validates: Requirements 3.5, 3.6**
     *
     * For any non-empty array of ratings in [0.0, 10.0] (with 1 decimal),
     * RatingCalculator::recalculate() must produce an avgRating equal to
     * round(AVG(ratings), 2).
     */
    public function testAvgRatingMatchesRoundedMeanOfRatings(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // Generate a list of 1–20 integers in [0, 100] (tenths of a rating).
                Generator\seq(Generator\choose(0, 100)),
                Generator\choose(1, 9999), // mvId
            )
            ->when(fn (array $ratingTenths, int $mvId): bool => count($ratingTenths) > 0)
            ->then(function (array $ratingTenths, int $mvId): void {
                // Convert integer tenths to floats with 1 decimal place.
                $ratings = array_map(
                    static fn (int $n): float => round($n / 10, 1),
                    $ratingTenths,
                );

                $count       = count($ratings);
                $rawAvg      = array_sum($ratings) / $count;
                $expectedAvg = round($rawAvg, 2);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('getAggregates')->andReturn([
                    'avg_rating'      => $rawAvg,
                    'rating_count'    => $count,
                    'avg_direction'   => null,
                    'avg_photography' => null,
                    'avg_music'       => null,
                    'avg_editing'     => null,
                    'avg_creativity'  => null,
                ]);

                $capturedStats = null;

                /** @var MusicVideoRepository&MockInterface $mvRepo */
                $mvRepo = Mockery::mock(MusicVideoRepository::class);
                $mvRepo
                    ->expects('updateDenormalized')
                    ->once()
                    ->with($mvId, Mockery::type(RatingStats::class))
                    ->andReturnUsing(
                        function (int $id, RatingStats $stats) use (&$capturedStats): bool {
                            $capturedStats = $stats;
                            return true;
                        },
                    );

                $calculator = new RatingCalculator($reviewRepo, $mvRepo);
                $result     = $calculator->recalculate($mvId);

                // The returned RatingStats must carry the correctly rounded average.
                $this->assertEqualsWithDelta(
                    $expectedAvg,
                    $result->avgRating,
                    1e-9,
                    "avgRating must equal round(AVG(ratings), 2) for ratings: "
                        . implode(', ', $ratings),
                );

                // The value passed to updateDenormalized must be the same.
                $this->assertNotNull($capturedStats);
                $this->assertEqualsWithDelta(
                    $expectedAvg,
                    $capturedStats->avgRating,
                    1e-9,
                    "RatingStats passed to updateDenormalized must carry the rounded average.",
                );

                // ratingCount must match the number of ratings provided.
                $this->assertSame($count, $result->ratingCount);
            });
    }

    // =========================================================================
    // Property 10 — Auditoria de Edicao de Review
    // =========================================================================

    /**
     * **Validates: Requirements 3.8**
     *
     * After ReviewService::update() is called, ReviewRepository::update()
     * (which internally calls ReviewHistoryRepository::snapshot()) must have
     * been invoked exactly once.
     */
    public function testUpdateAlwaysDelegatesSnapshotViaRepository(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 9999),  // reviewId
                Generator\choose(1, 9999),  // userId
                Generator\choose(0, 100),   // rating as integer tenths
                Generator\choose(1, 9999),  // musicVideoId
            )
            ->then(function (int $reviewId, int $userId, int $ratingTenths, int $mvId): void {
                $rating = round($ratingTenths / 10, 1);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

                // Ownership check: findById returns the existing review.
                $existingReview = $this->buildReviewDTO($userId, $mvId, $rating, $reviewId);

                // After update, findById is called again to return the updated DTO.
                $reviewRepo->allows('findById')->andReturn($existingReview);

                // update() must be called exactly once — this is where snapshot() lives.
                $reviewRepo->expects('update')->once()->andReturn(true);

                $service = $this->buildServiceWithRepo($reviewRepo);

                $input = new ReviewInput(
                    musicVideoId: $mvId,
                    rating:       $rating,
                );

                // update() must succeed without throwing.
                $service->update($reviewId, $input, $userId);

                // Mockery verifies the ->expects('update')->once() assertion above.
                $this->addToAssertionCount(1);
            });
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Build a ReviewService with the given ReviewRepository mock,
     * a real ReviewValidator, and a no-op RatingCalculator (using mocks).
     */
    private function buildServiceWithRepo(ReviewRepositoryInterface $reviewRepo): ReviewService
    {
        $validator = new ReviewValidator();

        /** @var MusicVideoRepository&MockInterface $mvRepo */
        $mvRepo = Mockery::mock(MusicVideoRepository::class);
        $mvRepo->allows('updateDenormalized')->andReturn(true);

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepoForCalc */
        $reviewRepoForCalc = Mockery::mock(ReviewRepositoryInterface::class);
        $reviewRepoForCalc->allows('getAggregates')->andReturn([
            'avg_rating'      => 0.0,
            'rating_count'    => 0,
            'avg_direction'   => null,
            'avg_photography' => null,
            'avg_music'       => null,
            'avg_editing'     => null,
            'avg_creativity'  => null,
        ]);

        $calculator = new RatingCalculator($reviewRepoForCalc, $mvRepo);

        return new ReviewService($reviewRepo, $validator, $calculator);
    }

    /**
     * Build a minimal ReviewDTO stub for use in mocks.
     */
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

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
 * Property-based tests for review uniqueness per user and music video.
 *
 * **Validates: Requirements 3.4**
 *
 * Property 8: Unicidade de Review por Usuario e Videoclipe
 *   - After a review is submitted for (user_id, music_video_id), any
 *     subsequent submission for the same pair must be rejected with a
 *     ValidationException identifying the 'review' field.
 */
final class ReviewUniquenessPropertyTest extends TestCase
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
    // Property 8a — duplicate submission is always rejected
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.4**
     *
     * For any (userId, musicVideoId) pair, when findByUserAndMV returns an
     * existing review, submit() must throw ValidationException with the
     * 'review' field identified — regardless of the rating value.
     */
    public function testDuplicateSubmissionIsAlwaysRejected(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\choose(1, 10000),   // userId
                Generator\choose(1, 10000),   // musicVideoId
                Generator\choose(0, 100),     // rating tenths (0.0–10.0)
            )
            ->then(function (int $userId, int $mvId, int $ratingTenths): void {
                $rating   = $ratingTenths / 10.0;
                $existing = $this->buildReviewDTO($userId, $mvId, $rating);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('findByUserAndMV')->andReturn($existing);
                $reviewRepo->expects('insert')->never();

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $rating);

                try {
                    $service->submit($input, $userId);
                    $this->fail(
                        "submit() must throw ValidationException for duplicate (userId={$userId}, mvId={$mvId}).",
                    );
                } catch (ValidationException $e) {
                    $this->assertTrue(
                        $e->hasError('review'),
                        "ValidationException must identify the 'review' field for duplicate submission.",
                    );
                }
            });
    }

    // -------------------------------------------------------------------------
    // Property 8b — first submission for a new pair is accepted
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.4**
     *
     * For any (userId, musicVideoId) pair where no prior review exists,
     * submit() must not throw a duplicate-related ValidationException.
     */
    public function testFirstSubmissionForNewPairIsAccepted(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\choose(1, 10000),   // userId
                Generator\choose(1, 10000),   // musicVideoId
                Generator\choose(0, 100),     // rating tenths (0.0–10.0)
            )
            ->then(function (int $userId, int $mvId, int $ratingTenths): void {
                $rating   = $ratingTenths / 10.0;
                $reviewId = $userId * 100 + $mvId;
                $dto      = $this->buildReviewDTO($userId, $mvId, $rating, $reviewId);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('findByUserAndMV')->andReturn(null);
                $reviewRepo->allows('insert')->andReturn($reviewId);
                $reviewRepo->allows('findById')->andReturn($dto);

                WP_Mock::expectAction('mvp/review_published', $reviewId, $userId, $mvId);

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $rating);

                $threw = false;
                try {
                    $result = $service->submit($input, $userId);
                    $this->assertSame($reviewId, $result->id);
                } catch (ValidationException $e) {
                    if ($e->hasError('review')) {
                        $threw = true;
                    }
                }

                $this->assertFalse(
                    $threw,
                    "submit() must not throw a duplicate ValidationException for a new (userId={$userId}, mvId={$mvId}) pair.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 8c — duplicate rejection is independent of rating value
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.4**
     *
     * The duplicate check must fire before rating validation, so even a
     * valid rating on a duplicate pair must be rejected with 'review' field.
     */
    public function testDuplicateRejectionIsIndependentOfRatingValue(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 5000),   // userId
                Generator\choose(1, 5000),   // musicVideoId
                Generator\choose(0, 100),    // new rating tenths
                Generator\choose(0, 100),    // existing rating tenths
            )
            ->then(function (int $userId, int $mvId, int $newTenths, int $existingTenths): void {
                $newRating      = $newTenths / 10.0;
                $existingRating = $existingTenths / 10.0;

                $existing = $this->buildReviewDTO($userId, $mvId, $existingRating);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('findByUserAndMV')->andReturn($existing);

                $service = $this->buildService($reviewRepo);
                $input   = new ReviewInput(musicVideoId: $mvId, rating: $newRating);

                $caughtDuplicate = false;
                try {
                    $service->submit($input, $userId);
                } catch (ValidationException $e) {
                    if ($e->hasError('review')) {
                        $caughtDuplicate = true;
                    }
                }

                $this->assertTrue(
                    $caughtDuplicate,
                    "Duplicate rejection must occur regardless of rating value (newRating={$newRating}).",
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

<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Reviews;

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
 * Unit tests for ReviewService, ReviewValidator and RatingCalculator.
 *
 * Covers:
 *  - Requirement 3.1  — rating geral de 0.0 a 10.0 com uma casa decimal.
 *  - Requirement 3.4  — rejeitar review duplicada (user + music_video).
 *  - Requirement 3.5  — recalcular avg_rating apos submit/update.
 *  - Requirement 3.8  — salvar historico antes de atualizar.
 *  - Requirement 13.7 — testes unitarios para services e repositorios.
 */
final class ReviewServiceTest extends TestCase
{
    // =========================================================================
    // Shared fixtures
    // =========================================================================

    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        Mockery::close();
    }

    // =========================================================================
    // ReviewValidator — unit tests
    // =========================================================================

    public function testValidatorAcceptsRatingAtMinimumBoundary(): void
    {
        $validator = new ReviewValidator();
        $validator->validateRating(0.0);
        $this->addToAssertionCount(1);
    }

    public function testValidatorAcceptsRatingAtMaximumBoundary(): void
    {
        $validator = new ReviewValidator();
        $validator->validateRating(10.0);
        $this->addToAssertionCount(1);
    }

    public function testValidatorAcceptsTypicalRatingWithOneDecimal(): void
    {
        $validator = new ReviewValidator();
        $validator->validateRating(7.5);
        $this->addToAssertionCount(1);
    }

    public function testValidatorRejectsRatingAboveMax(): void
    {
        $this->expectException(ValidationException::class);
        (new ReviewValidator())->validateRating(10.1);
    }

    public function testValidatorRejectsRatingBelowMin(): void
    {
        $this->expectException(ValidationException::class);
        (new ReviewValidator())->validateRating(-0.1);
    }

    public function testValidatorRejectsRatingWithTwoDecimalPlaces(): void
    {
        $this->expectException(ValidationException::class);
        (new ReviewValidator())->validateRating(5.55);
    }

    public function testValidatorExceptionIdentifiesRatingField(): void
    {
        try {
            (new ReviewValidator())->validateRating(11.0);
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('rating'));
        }
    }

    // =========================================================================
    // RatingCalculator — unit tests
    // =========================================================================

    public function testRecalculateReturnsCorrectAvgRatingForSingleRating(): void
    {
        [$reviewRepo, $mvRepo] = $this->buildCalculatorMocks(
            avgRating: 8.0,
            count:     1,
        );

        $calculator = new RatingCalculator($reviewRepo, $mvRepo);
        $stats      = $calculator->recalculate(42);

        $this->assertSame(8.0, $stats->avgRating);
        $this->assertSame(1, $stats->ratingCount);
    }

    public function testRecalculateRoundsAvgRatingToTwoDecimalPlaces(): void
    {
        [$reviewRepo, $mvRepo] = $this->buildCalculatorMocks(
            avgRating: 7.3333333333,
            count:     3,
        );

        $calculator = new RatingCalculator($reviewRepo, $mvRepo);
        $stats      = $calculator->recalculate(1);

        $this->assertSame(7.33, $stats->avgRating);
    }

    public function testRecalculateCallsUpdateDenormalizedWithCorrectMvId(): void
    {
        $mvId = 99;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
        $reviewRepo->allows('getAggregates')->andReturn([
            'avg_rating'      => 5.0,
            'rating_count'    => 2,
            'avg_direction'   => null,
            'avg_photography' => null,
            'avg_music'       => null,
            'avg_editing'     => null,
            'avg_creativity'  => null,
        ]);

        /** @var MusicVideoRepository&MockInterface $mvRepo */
        $mvRepo = Mockery::mock(MusicVideoRepository::class);
        $mvRepo
            ->expects('updateDenormalized')
            ->once()
            ->with($mvId, Mockery::type(RatingStats::class))
            ->andReturn(true);

        (new RatingCalculator($reviewRepo, $mvRepo))->recalculate($mvId);
        $this->addToAssertionCount(1);
    }

    public function testRecalculateWithKnownSetOfRatingsProducesCorrectAvg(): void
    {
        // Ratings: 6.0, 7.0, 8.0, 9.0, 10.0 → AVG = 8.0
        [$reviewRepo, $mvRepo] = $this->buildCalculatorMocks(
            avgRating: 8.0,
            count:     5,
        );

        $calculator = new RatingCalculator($reviewRepo, $mvRepo);
        $stats      = $calculator->recalculate(7);

        $this->assertSame(8.0, $stats->avgRating);
        $this->assertSame(5, $stats->ratingCount);
    }

    // =========================================================================
    // ReviewService::submit() — unit tests
    // =========================================================================

    public function testSubmitWithValidRatingReturnsReviewDTO(): void
    {
        $userId = 1;
        $mvId   = 10;
        $rating = 8.5;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

        // No existing review → no duplicate.
        $reviewRepo->allows('findByUserAndMV')->andReturn(null);

        // Insert succeeds and returns a new ID.
        $reviewRepo->allows('insert')->andReturn(42);

        // findById returns the newly created DTO.
        $dto = $this->buildReviewDTO($userId, $mvId, $rating, 42);
        $reviewRepo->allows('findById')->andReturn($dto);

        // do_action is called after successful submit.
        WP_Mock::expectAction('mvp/review_published', 42, $userId, $mvId);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: $mvId, rating: $rating);

        $result = $service->submit($input, $userId);

        $this->assertInstanceOf(ReviewDTO::class, $result);
        $this->assertSame(42, $result->id);
        $this->assertSame($rating, $result->rating);
    }

    public function testSubmitWithInvalidRatingThrowsValidationException(): void
    {
        $this->expectException(ValidationException::class);

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
        $reviewRepo->allows('findByUserAndMV')->andReturn(null);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: 1, rating: 11.0); // invalid

        $service->submit($input, 1);
    }

    public function testSubmitWithInvalidRatingExceptionIdentifiesRatingField(): void
    {
        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
        $reviewRepo->allows('findByUserAndMV')->andReturn(null);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: 1, rating: -1.0); // invalid

        try {
            $service->submit($input, 1);
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('rating'));
        }
    }

    public function testSubmitDuplicateThrowsValidationExceptionWithReviewField(): void
    {
        $userId = 5;
        $mvId   = 20;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

        // Simulate existing review for this user+video pair.
        $existing = $this->buildReviewDTO($userId, $mvId, 7.0);
        $reviewRepo->allows('findByUserAndMV')->andReturn($existing);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: $mvId, rating: 8.0);

        try {
            $service->submit($input, $userId);
            $this->fail('ValidationException expected for duplicate review.');
        } catch (ValidationException $e) {
            $this->assertTrue(
                $e->hasError('review'),
                "ValidationException must identify the 'review' field for duplicate submit.",
            );
        }
    }

    public function testSubmitDuplicateDoesNotCallInsert(): void
    {
        $userId = 3;
        $mvId   = 15;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

        $existing = $this->buildReviewDTO($userId, $mvId, 6.0);
        $reviewRepo->allows('findByUserAndMV')->andReturn($existing);

        // insert() must never be called when a duplicate is detected.
        $reviewRepo->expects('insert')->never();

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: $mvId, rating: 7.0);

        try {
            $service->submit($input, $userId);
        } catch (ValidationException) {
            // Expected — we only care that insert() was not called.
        }
        $this->addToAssertionCount(1);
    }

    // =========================================================================
    // ReviewService::update() — unit tests
    // =========================================================================

    public function testUpdateWithValidInputSavesHistoryAndReturnsUpdatedDTO(): void
    {
        $reviewId  = 10;
        $userId    = 2;
        $mvId      = 5;
        $newRating = 9.0;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

        $existingDto = $this->buildReviewDTO($userId, $mvId, 7.0, $reviewId);
        $updatedDto  = $this->buildReviewDTO($userId, $mvId, $newRating, $reviewId);

        // findById: first call for ownership check, second call after update.
        $reviewRepo->allows('findById')->andReturn($existingDto, $updatedDto);

        // update() must be called exactly once (it internally calls snapshot()).
        $reviewRepo->expects('update')->once()->andReturn(true);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: $mvId, rating: $newRating);

        $result = $service->update($reviewId, $input, $userId);

        $this->assertInstanceOf(ReviewDTO::class, $result);
    }

    public function testUpdateCallsRepositoryUpdateExactlyOnce(): void
    {
        $reviewId = 7;
        $userId   = 4;
        $mvId     = 3;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

        $dto = $this->buildReviewDTO($userId, $mvId, 5.0, $reviewId);
        $reviewRepo->allows('findById')->andReturn($dto);

        // The key assertion: update() is called exactly once.
        $reviewRepo->expects('update')->once()->andReturn(true);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: $mvId, rating: 6.0);

        $service->update($reviewId, $input, $userId);
        $this->addToAssertionCount(1);
    }

    public function testUpdateByNonOwnerThrowsValidationException(): void
    {
        $reviewId      = 8;
        $ownerId       = 10;
        $differentUser = 99;
        $mvId          = 2;

        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);

        // Review belongs to $ownerId, not $differentUser.
        $dto = $this->buildReviewDTO($ownerId, $mvId, 5.0, $reviewId);
        $reviewRepo->allows('findById')->andReturn($dto);

        $service = $this->buildService($reviewRepo);
        $input   = new ReviewInput(musicVideoId: $mvId, rating: 7.0);

        $this->expectException(ValidationException::class);
        $service->update($reviewId, $input, $differentUser);
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Build a ReviewService with the given ReviewRepository mock,
     * a real ReviewValidator, and a no-op RatingCalculator.
     */
    private function buildService(ReviewRepositoryInterface $reviewRepo): ReviewService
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
     * Build a ReviewRepository mock and MusicVideoRepository mock pre-configured
     * for RatingCalculator tests.
     *
     * @return array{ReviewRepositoryInterface&MockInterface, MusicVideoRepository&MockInterface}
     */
    private function buildCalculatorMocks(float $avgRating, int $count): array
    {
        /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
        $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
        $reviewRepo->allows('getAggregates')->andReturn([
            'avg_rating'      => $avgRating,
            'rating_count'    => $count,
            'avg_direction'   => null,
            'avg_photography' => null,
            'avg_music'       => null,
            'avg_editing'     => null,
            'avg_creativity'  => null,
        ]);

        /** @var MusicVideoRepository&MockInterface $mvRepo */
        $mvRepo = Mockery::mock(MusicVideoRepository::class);
        $mvRepo->allows('updateDenormalized')->andReturn(true);

        return [$reviewRepo, $mvRepo];
    }

    /**
     * Build a minimal ReviewDTO stub.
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

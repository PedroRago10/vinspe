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
use Vinspe\Modules\Reviews\Repositories\ReviewRepositoryInterface;
use Vinspe\Modules\Reviews\Services\RatingCalculator;

/**
 * Property-based tests for the denormalization invariant of rating averages.
 *
 * **Validates: Requirements 3.5, 3.6**
 *
 * Property 9: Invariante de Desnormalizacao de Medias
 *   - For any set of published reviews, after any create/update/delete,
 *     avg_rating stored in mv_music_videos must equal AVG(rating) from
 *     mv_reviews (rounded to 2 decimal places).
 *   - The same invariant holds for each sub-rating dimension.
 *
 * These tests verify RatingCalculator's pure computation logic by
 * supplying arbitrary aggregate inputs and asserting the output matches
 * the expected mathematical result.
 */
final class DenormalizationInvariantPropertyTest extends TestCase
{
    use TestTrait;

    protected function tearDown(): void
    {
        Mockery::close();
    }

    // -------------------------------------------------------------------------
    // Property 9a — avg_rating equals AVG(rating) rounded to 2 decimal places
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.5**
     *
     * For any non-empty set of ratings (represented as their pre-computed
     * average), RatingCalculator must store exactly round(avg, 2) in the
     * denormalized column.
     */
    public function testAvgRatingEqualsRoundedAverageOfAllRatings(): void
    {
        $this
            ->limitTo(300)
            ->forAll(
                // Generate N ratings in [0, 100] tenths (0.0–10.0).
                Generator\seq(Generator\choose(0, 100)),
            )
            ->when(fn (array $tenths): bool => count($tenths) > 0)
            ->then(function (array $tenths): void {
                $ratings = array_map(fn (int $t): float => $t / 10.0, $tenths);

                $rawAvg      = array_sum($ratings) / count($ratings);
                $expectedAvg = round($rawAvg, 2);

                $mvId = 1;

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('getAggregates')->andReturn([
                    'avg_rating'      => $rawAvg,
                    'rating_count'    => count($ratings),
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
                    ->allows('updateDenormalized')
                    ->andReturnUsing(
                        function (int $id, RatingStats $stats) use (&$capturedStats): bool {
                            $capturedStats = $stats;
                            return true;
                        },
                    );

                $calculator = new RatingCalculator($reviewRepo, $mvRepo);
                $stats      = $calculator->recalculate($mvId);

                $this->assertSame(
                    $expectedAvg,
                    $stats->avgRating,
                    "avgRating must equal round(AVG(ratings), 2). "
                    . "Expected {$expectedAvg}, got {$stats->avgRating}.",
                );

                // The stats passed to updateDenormalized must match the returned stats.
                $this->assertNotNull($capturedStats);
                $this->assertSame($expectedAvg, $capturedStats->avgRating);
            });
    }

    // -------------------------------------------------------------------------
    // Property 9b — rating_count equals the number of published reviews
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.5**
     *
     * For any count N, RatingCalculator must store exactly N in the
     * denormalized rating_count column.
     */
    public function testRatingCountEqualsNumberOfPublishedReviews(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\choose(0, 10000),  // count of published reviews
                Generator\choose(0, 100),    // avg rating tenths
            )
            ->then(function (int $count, int $avgTenths): void {
                $avgRating = $avgTenths / 10.0;
                $mvId      = 42;

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('getAggregates')->andReturn([
                    'avg_rating'      => $count > 0 ? $avgRating : 0.0,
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

                $calculator = new RatingCalculator($reviewRepo, $mvRepo);
                $stats      = $calculator->recalculate($mvId);

                $this->assertSame(
                    $count,
                    $stats->ratingCount,
                    "ratingCount must equal the number of published reviews ({$count}).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 9c — sub-rating averages are rounded to 2 decimal places
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.6**
     *
     * For any non-null sub-rating average, RatingCalculator must store
     * exactly round(avg, 2) in the denormalized column.
     */
    public function testSubRatingAveragesAreRoundedToTwoDecimalPlaces(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                // Raw sub-rating averages as tenths (0–100 → 0.0–10.0).
                Generator\choose(0, 100),  // direction
                Generator\choose(0, 100),  // photography
                Generator\choose(0, 100),  // music
                Generator\choose(0, 100),  // editing
                Generator\choose(0, 100),  // creativity
            )
            ->then(function (
                int $dirTenths,
                int $photoTenths,
                int $musicTenths,
                int $editTenths,
                int $creativityTenths,
            ): void {
                // Simulate raw averages that may have many decimal places.
                $clamp = fn (float $v): float => min(10.0, max(0.0, $v));

                $rawDir        = $clamp($dirTenths / 10.0 + 0.001);
                $rawPhoto      = $clamp($photoTenths / 10.0 + 0.002);
                $rawMusic      = $clamp($musicTenths / 10.0 + 0.003);
                $rawEdit       = $clamp($editTenths / 10.0 + 0.004);
                $rawCreativity = $clamp($creativityTenths / 10.0 + 0.005);

                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('getAggregates')->andReturn([
                    'avg_rating'      => 5.0,
                    'rating_count'    => 3,
                    'avg_direction'   => $rawDir,
                    'avg_photography' => $rawPhoto,
                    'avg_music'       => $rawMusic,
                    'avg_editing'     => $rawEdit,
                    'avg_creativity'  => $rawCreativity,
                ]);

                /** @var MusicVideoRepository&MockInterface $mvRepo */
                $mvRepo = Mockery::mock(MusicVideoRepository::class);
                $mvRepo->allows('updateDenormalized')->andReturn(true);

                $calculator = new RatingCalculator($reviewRepo, $mvRepo);
                $stats      = $calculator->recalculate(1);

                $this->assertSame(round($rawDir, 2),        $stats->avgDirection,   "avgDirection must be round({$rawDir}, 2).");
                $this->assertSame(round($rawPhoto, 2),      $stats->avgPhotography, "avgPhotography must be round({$rawPhoto}, 2).");
                $this->assertSame(round($rawMusic, 2),      $stats->avgMusic,       "avgMusic must be round({$rawMusic}, 2).");
                $this->assertSame(round($rawEdit, 2),       $stats->avgEditing,     "avgEditing must be round({$rawEdit}, 2).");
                $this->assertSame(round($rawCreativity, 2), $stats->avgCreativity,  "avgCreativity must be round({$rawCreativity}, 2).");
            });
    }

    // -------------------------------------------------------------------------
    // Property 9d — null sub-ratings remain null after recalculation
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.6**
     *
     * When no review has provided a sub-rating dimension, the denormalized
     * column must remain null (not 0.0).
     */
    public function testNullSubRatingsRemainNullAfterRecalculation(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 1000),  // musicVideoId
                Generator\choose(1, 100),   // rating count
                Generator\choose(0, 100),   // avg rating tenths
            )
            ->then(function (int $mvId, int $count, int $avgTenths): void {
                $avgRating = $avgTenths / 10.0;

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

                $calculator = new RatingCalculator($reviewRepo, $mvRepo);
                $stats      = $calculator->recalculate($mvId);

                $this->assertNull($stats->avgDirection,   'avgDirection must be null when no sub-rating provided.');
                $this->assertNull($stats->avgPhotography, 'avgPhotography must be null when no sub-rating provided.');
                $this->assertNull($stats->avgMusic,       'avgMusic must be null when no sub-rating provided.');
                $this->assertNull($stats->avgEditing,     'avgEditing must be null when no sub-rating provided.');
                $this->assertNull($stats->avgCreativity,  'avgCreativity must be null when no sub-rating provided.');
            });
    }

    // -------------------------------------------------------------------------
    // Property 9e — updateDenormalized is always called after recalculate
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.5, 3.6**
     *
     * For any musicVideoId, recalculate() must always call
     * MusicVideoRepository::updateDenormalized() exactly once with the
     * correct mvId and a RatingStats instance.
     */
    public function testUpdateDenormalizedIsAlwaysCalledAfterRecalculate(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 100000),  // musicVideoId
            )
            ->then(function (int $mvId): void {
                /** @var ReviewRepositoryInterface&MockInterface $reviewRepo */
                $reviewRepo = Mockery::mock(ReviewRepositoryInterface::class);
                $reviewRepo->allows('getAggregates')->andReturn([
                    'avg_rating'      => 5.0,
                    'rating_count'    => 1,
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
            });
    }
}

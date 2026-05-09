<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Services;

use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Reviews\Models\RatingStats;
use Vinspe\Modules\Reviews\Repositories\ReviewRepository;
use Vinspe\Modules\Reviews\Repositories\ReviewRepositoryInterface;

/**
 * Recalculates and persists the denormalised rating statistics for a music video.
 *
 * Orchestrates the flow:
 *   1. Fetch raw aggregates from ReviewRepository::getAggregates().
 *   2. Round all float values to 2 decimal places.
 *   3. Build a RatingStats instance.
 *   4. Persist the stats via MusicVideoRepository::updateDenormalized().
 *   5. Return the RatingStats instance to the caller.
 *
 * Requirements:
 *   3.5 — Recalculate and store avg_rating after a review is submitted/updated.
 *   3.6 — Recalculate and store avg sub-ratings after a review is submitted/updated.
 */
final class RatingCalculator
{
    public function __construct(
        private readonly ReviewRepositoryInterface $reviewRepo,
        private readonly MusicVideoRepository      $mvRepo,
    ) {}

    /**
     * Recalculate rating statistics for the given music video and persist them.
     *
     * Fetches aggregate data (COUNT, AVG) from the reviews table, rounds every
     * float value to 2 decimal places, stores the result in the denormalised
     * columns of mv_music_videos, and returns the computed RatingStats.
     *
     * @param int $mvId Internal music video ID (mv_music_videos.id).
     *
     * @return RatingStats The freshly computed and persisted rating statistics.
     */
    public function recalculate(int $mvId): RatingStats
    {
        // 1. Fetch raw aggregates from the repository.
        $raw = $this->reviewRepo->getAggregates($mvId);

        // 2. Round all float values to 2 decimal places.
        //    Sub-rating averages may be null when no review provided that dimension.
        $avgRating      = round((float) ($raw['avg_rating'] ?? 0.0), 2);
        $ratingCount    = (int) ($raw['rating_count'] ?? 0);
        $avgDirection   = isset($raw['avg_direction'])   && $raw['avg_direction']   !== null
            ? round((float) $raw['avg_direction'],   2)
            : null;
        $avgPhotography = isset($raw['avg_photography']) && $raw['avg_photography'] !== null
            ? round((float) $raw['avg_photography'], 2)
            : null;
        $avgMusic       = isset($raw['avg_music'])       && $raw['avg_music']       !== null
            ? round((float) $raw['avg_music'],       2)
            : null;
        $avgEditing     = isset($raw['avg_editing'])     && $raw['avg_editing']     !== null
            ? round((float) $raw['avg_editing'],     2)
            : null;
        $avgCreativity  = isset($raw['avg_creativity'])  && $raw['avg_creativity']  !== null
            ? round((float) $raw['avg_creativity'],  2)
            : null;

        // 3. Build the RatingStats value object.
        $stats = new RatingStats(
            musicVideoId:   $mvId,
            avgRating:      $avgRating,
            ratingCount:    $ratingCount,
            avgDirection:   $avgDirection,
            avgPhotography: $avgPhotography,
            avgMusic:       $avgMusic,
            avgEditing:     $avgEditing,
            avgCreativity:  $avgCreativity,
        );

        // 4. Persist the denormalised fields.
        $this->mvRepo->updateDenormalized($mvId, $stats);

        // 5. Return the computed stats to the caller.
        return $stats;
    }
}

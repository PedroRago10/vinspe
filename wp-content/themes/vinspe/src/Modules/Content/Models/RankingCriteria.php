<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Models;

/**
 * Value Object representing the filter and pagination criteria for music-video rankings.
 *
 * Passed to MusicVideoRepository::getRankings() to build the optimised ranking query.
 * Rankings are always ordered by avg_rating DESC; this VO only carries filter parameters.
 *
 * Requirements: 3.7, 9.4, 9.5, 11.4
 */
final class RankingCriteria
{
    /**
     * @param int|null    $genreId     Filter by WordPress term ID in the mv_genre taxonomy.
     * @param string|null $countryCode Filter by ISO 3166-1 alpha-2 country code.
     * @param string|null $period      Optional time period filter: 'week', 'month', 'year', or null for all-time.
     * @param int         $page        1-based page number (default: 1).
     * @param int         $perPage     Items per page, max 100 (default: 20).
     * @param string      $orderBy     Dimension to rank by: 'avg_rating' (default), 'avg_photography', 'avg_creativity', 'avg_music', 'avg_editing'.
     */
    public function __construct(
        public readonly ?int    $genreId     = null,
        public readonly ?string $countryCode = null,
        public readonly ?string $period      = null,
        public readonly int     $page        = 1,
        public readonly int     $perPage     = 20,
        public readonly string  $orderBy     = 'avg_rating',
    ) {}

    /** Whitelisted columns for ranking ORDER BY. */
    private const ALLOWED_ORDER = [
        'avg_rating',
        'avg_photography',
        'avg_creativity',
        'avg_music',
        'avg_editing',
    ];

    /**
     * Return the safe ORDER BY column (falls back to avg_rating).
     */
    public function safeOrderBy(): string
    {
        return in_array($this->orderBy, self::ALLOWED_ORDER, true)
            ? $this->orderBy
            : 'avg_rating';
    }

    /**
     * Return the LIMIT offset for the current page.
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * Return the MySQL INTERVAL expression for the period filter, or null for all-time.
     *
     * Used to build: `AND mv.created_at >= DATE_SUB(NOW(), INTERVAL X)`.
     */
    public function periodInterval(): ?string
    {
        return match ($this->period) {
            'week'  => '7 DAY',
            'month' => '1 MONTH',
            'year'  => '1 YEAR',
            default => null,
        };
    }
}

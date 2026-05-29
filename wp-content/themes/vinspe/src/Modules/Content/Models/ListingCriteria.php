<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Models;

/**
 * Value Object representing the filter and pagination criteria for music-video listings.
 *
 * Passed to MusicVideoRepository::getListings() to build the dynamic SQL query.
 *
 * Requirements: 3.7, 9.4, 9.5
 */
final class ListingCriteria
{
    /**
     * @param int|null    $genreId         Filter by WordPress term ID in the mv_genre taxonomy.
     * @param string|null $countryCode     Filter by ISO 3166-1 alpha-2 country code.
     * @param int|null    $artistId        Filter by artist post_id in mv_relationships.
     * @param int|null    $year            Filter by release_year.
     * @param float|null  $minRating       Minimum avg_rating (inclusive).
     * @param string      $orderBy         Column to sort by (default: 'created_at').
     * @param string      $orderDir        Sort direction: 'ASC' or 'DESC' (default: 'DESC').
     * @param int         $page            1-based page number (default: 1).
     * @param int         $perPage         Items per page, max 100 (default: 20).
     * @param int|null    $favoritedByUser Filter to videos favorited by this user ID.
     */
    public function __construct(
        public readonly ?int    $genreId         = null,
        public readonly ?string $countryCode     = null,
        public readonly ?int    $artistId        = null,
        public readonly ?int    $year            = null,
        public readonly ?float  $minRating       = null,
        public readonly string  $orderBy         = 'created_at',
        public readonly string  $orderDir        = 'DESC',
        public readonly int     $page            = 1,
        public readonly int     $perPage         = 20,
        public readonly ?int    $favoritedByUser = null,
    ) {}

    /**
     * Return the validated ORDER BY column name.
     *
     * Only whitelisted columns are allowed to prevent SQL injection.
     * Falls back to 'created_at' for unknown values.
     */
    public function safeOrderBy(): string
    {
        $allowed = [
            'created_at',
            'avg_rating',
            'rating_count',
            'release_year',
            'like_count',
            'title_pt_br',
            'title_en_us',
        ];

        return in_array($this->orderBy, $allowed, true) ? $this->orderBy : 'created_at';
    }

    /**
     * Return the validated ORDER direction ('ASC' or 'DESC').
     */
    public function safeOrderDir(): string
    {
        return strtoupper($this->orderDir) === 'ASC' ? 'ASC' : 'DESC';
    }

    /**
     * Return the LIMIT offset for the current page.
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}

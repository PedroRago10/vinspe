<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Controllers;

use Vinspe\Modules\Content\Models\ListingCriteria;
use Vinspe\Modules\Content\Repositories\CountryRepository;
use Vinspe\Modules\Content\Services\MusicVideoService;
use Vinspe\Support\PaginatedResult;

/**
 * SSR controller for the /videoclipes listing page.
 *
 * Reads filter params from $_GET, sanitizes and validates them,
 * fetches data via MusicVideoService and exposes template variables.
 *
 * Requirements: 9.4, 9.5, 14.1
 */
final class ListingsPageController
{
    /** Allowed orderby values → API order_by mapping. */
    private const ORDERBY_MAP = [
        'recentes'   => 'created_at',
        'avaliados'  => 'avg_rating',
        'revistos'   => 'rating_count',
        'curtidos'   => 'like_count',
    ];

    private const DEFAULT_PER_PAGE = 24;

    public ?PaginatedResult $result   = null;
    /** @var array<string,mixed> */
    public array $filters             = [];
    /** @var \WP_Term[] */
    public array $genres              = [];
    /** @var \Vinspe\Modules\Content\Models\CountryDTO[] */
    public array $countries           = [];

    public function __construct(
        private readonly MusicVideoService $mvService,
        private readonly CountryRepository $countryRepo,
    ) {}

    public function handle(): void
    {
        // ── Sanitize and validate filter params ──────────────────────────────

        $tab        = sanitize_key((string) ($_GET['tab']       ?? 'recentes'));
        $genre      = sanitize_text_field((string) ($_GET['genre']    ?? ''));
        $country    = strtoupper(sanitize_text_field((string) ($_GET['country'] ?? '')));
        $yearRaw    = (int) ($_GET['year']       ?? 0);
        $minRating  = (float) ($_GET['min_rating'] ?? 0.0);
        $page       = max(1, (int) ($_GET['paged'] ?? $_GET['page'] ?? 1));

        // Validate tab
        if (!array_key_exists($tab, self::ORDERBY_MAP)) {
            $tab = 'recentes';
        }

        // Validate year
        $year = ($yearRaw >= 1960 && $yearRaw <= (int) date('Y')) ? $yearRaw : null;

        // Validate min_rating
        $minRating = ($minRating >= 0.1 && $minRating <= 10.0) ? $minRating : null;

        // Validate country
        $countryCode = preg_match('/^[A-Z]{2}$/', $country) ? $country : null;

        // Resolve genre slug → term ID
        $genreId = null;
        if ($genre !== '') {
            $term = get_term_by('slug', $genre, 'mv_genre');
            $genreId = ($term instanceof \WP_Term) ? $term->term_id : null;
        }

        // ── Build criteria ────────────────────────────────────────────────────

        $criteria = new ListingCriteria(
            genreId:     $genreId,
            countryCode: $countryCode,
            year:        $year,
            minRating:   $minRating,
            orderBy:     self::ORDERBY_MAP[$tab],
            orderDir:    'DESC',
            page:        $page,
            perPage:     self::DEFAULT_PER_PAGE,
        );

        // ── Fetch data ────────────────────────────────────────────────────────

        $this->result   = $this->mvService->getListings($criteria);
        $this->genres   = get_terms(['taxonomy' => 'mv_genre', 'hide_empty' => false]) ?: [];
        $this->countries = $this->countryRepo->findAll();

        // ── Store active filters for template ────────────────────────────────

        $this->filters = [
            'tab'        => $tab,
            'genre'      => $genre,
            'country'    => $_GET['country'] ?? '',
            'year'       => $year ? (string) $year : '',
            'min_rating' => $minRating ? number_format($minRating, 1) : '',
        ];
    }
}

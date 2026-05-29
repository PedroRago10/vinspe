<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Repositories;

use Vinspe\Contracts\RepositoryInterface;
use Vinspe\Modules\Content\Models\ListingCriteria;
use Vinspe\Modules\Content\Models\RankingCriteria;
use Vinspe\Modules\Reviews\Models\RatingStats;
use Vinspe\Support\CacheManager;
use Vinspe\Support\PaginatedResult;

/**
 * Repository for the music_video CPT and mv_music_videos custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * Cache-first reads are applied to slug lookups, listings and rankings.
 *
 * Requirements: 1.1, 3.5, 3.6, 3.7, 3.10, 11.1, 11.4, 12.4
 */
class MusicVideoRepository implements RepositoryInterface
{
    private const CACHE_GROUP_DETAIL   = 'mv_detail';
    private const CACHE_GROUP_LISTING  = 'mv_listing';
    private const CACHE_GROUP_RANKING  = 'mv_ranking';
    private const CACHE_TTL_DETAIL     = 3600;
    private const CACHE_TTL_LISTING    = 300;
    private const CACHE_TTL_RANKING    = 600;

    private string $table;
    private string $tableCountries;
    private string $tableRelationships;
    private string $tableTermRelationships;
    private string $tableTermTaxonomy;

    public function __construct(
        private readonly \wpdb        $wpdb,
        private readonly CacheManager $cache,
    ) {
        $prefix                      = $this->wpdb->prefix;
        $this->table                 = $prefix . 'mv_music_videos';
        $this->tableCountries        = $prefix . 'mv_music_video_countries';
        $this->tableRelationships    = $prefix . 'mv_relationships';
        $this->tableTermRelationships = $prefix . 'term_relationships';
        $this->tableTermTaxonomy     = $prefix . 'term_taxonomy';
    }

    // -------------------------------------------------------------------------
    // RepositoryInterface — base CRUD
    // -------------------------------------------------------------------------

    /**
     * Find a single music video by its primary key.
     *
     * @param int $id The mv_music_videos.id value.
     *
     * @return object|null Row as stdClass, or null when not found.
     */
    public function findById(int $id): ?object
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1",
            $id,
        );

        $row = $this->wpdb->get_row($sql);

        return $row ?? null;
    }

    /**
     * Find a music video by its slug, with optional locale context.
     *
     * Results are cached in the 'mv_detail' group for 3600 seconds.
     *
     * Requirement 11.1 — Cache-first reads.
     *
     * @param string $slug   The unique slug stored in mv_music_videos.slug.
     * @param string $locale Locale hint used as part of the cache key (e.g. 'pt-BR').
     *
     * @return object|null Row as stdClass, or null when not found.
     */
    public function findBySlug(string $slug, string $locale = 'pt-BR'): ?object
    {
        $cacheKey = sprintf('slug:%s:%s', $slug, $locale);

        return $this->cache->remember(
            $cacheKey,
            self::CACHE_GROUP_DETAIL,
            self::CACHE_TTL_DETAIL,
            function () use ($slug): ?object {
                $sql = $this->wpdb->prepare(
                    "SELECT * FROM `{$this->table}` WHERE slug = %s LIMIT 1",
                    $slug,
                );

                return $this->wpdb->get_row($sql) ?? null;
            },
        );
    }

    /**
     * Return a paginated list of music videos matching simple key-value criteria.
     *
     * Supported criteria keys: status, release_year, is_verified.
     * For complex filtering use getListings() instead.
     *
     * @param array<string, mixed> $criteria Key-value WHERE conditions.
     * @param int                  $page     1-based page number.
     * @param int                  $perPage  Items per page (max 100).
     *
     * @return PaginatedResult
     */
    public function findAll(array $criteria = [], int $page = 1, int $perPage = 20): PaginatedResult
    {
        $perPage = min($perPage, 100);
        $offset  = ($page - 1) * $perPage;

        [$where, $params] = $this->buildSimpleWhere($criteria);

        $countSql = "SELECT COUNT(*) FROM `{$this->table}`" . $where;
        $dataSql  = "SELECT * FROM `{$this->table}`" . $where
            . " ORDER BY created_at DESC"
            . $this->wpdb->prepare(' LIMIT %d OFFSET %d', $perPage, $offset);

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $this->wpdb->get_var($this->wpdb->prepare($countSql, ...$params));
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows  = $this->wpdb->get_results($this->wpdb->prepare($dataSql, ...$params));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $this->wpdb->get_var($countSql);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows  = $this->wpdb->get_results($dataSql);
        }

        return new PaginatedResult($rows ?? [], $total, $page, $perPage);
    }

    /**
     * Insert or update a music video record.
     *
     * When $model->id is set and > 0, performs an UPDATE; otherwise INSERT.
     * Requirement 12.4 — Prepared statements for all SQL.
     *
     * @param object $model stdClass or DTO with public properties matching table columns.
     *
     * @return int The ID of the inserted or updated record (0 on failure).
     */
    public function save(object $model): int
    {
        $data    = $this->modelToArray($model);
        $formats = $this->columnFormats($data);

        if (!empty($model->id) && (int) $model->id > 0) {
            $result = $this->wpdb->update(
                $this->table,
                $data,
                ['id' => (int) $model->id],
                $formats,
                ['%d'],
            );

            if ($result !== false) {
                $this->invalidateDetailCache((int) $model->id, $model->slug ?? null);
            }

            return $result !== false ? (int) $model->id : 0;
        }

        $result = $this->wpdb->insert($this->table, $data, $formats);

        return $result !== false ? (int) $this->wpdb->insert_id : 0;
    }

    /**
     * Delete a music video by its primary key.
     *
     * Requirement 1.8 — Preserve audit trail; cache is invalidated on delete.
     *
     * @param int $id The mv_music_videos.id value.
     *
     * @return bool True on success, false when the record was not found.
     */
    public function delete(int $id): bool
    {
        // Fetch slug before deletion so we can invalidate the cache.
        $row = $this->findById($id);

        $result = $this->wpdb->delete(
            $this->table,
            ['id' => $id],
            ['%d'],
        );

        if ($result !== false && $result > 0) {
            $this->invalidateDetailCache($id, $row?->slug ?? null);

            return true;
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Listings — filtered, paginated, cached
    // -------------------------------------------------------------------------

    /**
     * Return a paginated listing of music videos with complex filter support.
     *
     * Supports filtering by genre (via wp_term_relationships), country
     * (via mv_music_video_countries), artist (via mv_relationships),
     * release year and minimum average rating.
     *
     * Results are cached in the 'mv_listing' group for 300 seconds.
     *
     * Requirements: 3.7, 9.4, 9.5, 11.1, 11.4
     *
     * @param ListingCriteria $criteria Filter and pagination parameters.
     *
     * @return PaginatedResult
     */
    public function getListings(ListingCriteria $criteria): PaginatedResult
    {
        $cacheKey = $this->listingCacheKey($criteria);

        return $this->cache->remember(
            $cacheKey,
            self::CACHE_GROUP_LISTING,
            self::CACHE_TTL_LISTING,
            function () use ($criteria): PaginatedResult {
                return $this->executeListingQuery($criteria);
            },
        );
    }

    /**
     * Return a paginated ranking of music videos ordered by avg_rating DESC.
     *
     * Supports filtering by genre, country and time period.
     * Uses composite indexes (status, avg_rating) for optimal performance.
     *
     * Results are cached in the 'mv_ranking' group for 600 seconds.
     *
     * Requirements: 3.7, 11.1, 11.4
     *
     * @param RankingCriteria $criteria Filter and pagination parameters.
     *
     * @return PaginatedResult
     */
    public function getRankings(RankingCriteria $criteria): PaginatedResult
    {
        $cacheKey = $this->rankingCacheKey($criteria);

        return $this->cache->remember(
            $cacheKey,
            self::CACHE_GROUP_RANKING,
            self::CACHE_TTL_RANKING,
            function () use ($criteria): PaginatedResult {
                return $this->executeRankingQuery($criteria);
            },
        );
    }

    // -------------------------------------------------------------------------
    // Denormalised field updates
    // -------------------------------------------------------------------------

    /**
     * Update the denormalised rating fields on mv_music_videos.
     *
     * Called by ReviewService after recalculating averages so that listings
     * and rankings always read from fast, pre-computed columns.
     *
     * Requirements: 3.5, 3.6
     *
     * @param int         $mvId  The mv_music_videos.id value.
     * @param RatingStats $stats The freshly calculated rating statistics.
     *
     * @return bool True on success, false on failure.
     */
    public function updateDenormalized(int $mvId, RatingStats $stats): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            [
                'avg_rating'      => $stats->avgRating,
                'rating_count'    => $stats->ratingCount,
                'avg_direction'   => $stats->avgDirection,
                'avg_photography' => $stats->avgPhotography,
                'avg_music'       => $stats->avgMusic,
                'avg_editing'     => $stats->avgEditing,
                'avg_creativity'  => $stats->avgCreativity,
            ],
            ['id' => $mvId],
            ['%f', '%d', '%f', '%f', '%f', '%f', '%f'],
            ['%d'],
        );

        if ($result !== false) {
            // Invalidate listing/ranking caches since avg_rating changed.
            $this->cache->flushGroup(self::CACHE_GROUP_LISTING);
            $this->cache->flushGroup(self::CACHE_GROUP_RANKING);
            // Invalidate detail cache for this specific video.
            $this->invalidateDetailCache($mvId, null);
        }

        return $result !== false;
    }

    /**
     * Atomically increment the like_count for a music video.
     *
     * Uses a direct SQL UPDATE to avoid race conditions.
     * Requirement 4.8 — Denormalised like count updated on each like/unlike.
     *
     * @param int $mvId The mv_music_videos.id value.
     *
     * @return bool True on success, false on failure.
     */
    public function incrementLikeCount(int $mvId): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}` SET like_count = like_count + 1 WHERE id = %d",
            $mvId,
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $result = $this->wpdb->query($sql);

        return $result !== false && $result > 0;
    }

    /**
     * Atomically decrement the like_count for a music video (floor at 0).
     *
     * Uses a direct SQL UPDATE with a GREATEST guard to prevent negative values.
     * Requirement 4.8 — Denormalised like count updated on each like/unlike.
     *
     * @param int $mvId The mv_music_videos.id value.
     *
     * @return bool True on success, false on failure.
     */
    public function decrementLikeCount(int $mvId): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}` SET like_count = GREATEST(0, like_count - 1) WHERE id = %d",
            $mvId,
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $result = $this->wpdb->query($sql);

        return $result !== false && $result > 0;
    }

    // -------------------------------------------------------------------------
    // Private helpers — query builders
    // -------------------------------------------------------------------------

    /**
     * Execute the listing query for getListings().
     */
    private function executeListingQuery(ListingCriteria $criteria): PaginatedResult
    {
        $joins  = [];
        $wheres = ["mv.status = 'published'"];
        $params = [];

        // --- Genre filter via wp_term_relationships + wp_term_taxonomy ---
        if ($criteria->genreId !== null) {
            $joins[] = "INNER JOIN `{$this->tableTermRelationships}` tr"
                . " ON tr.object_id = mv.post_id";
            $joins[] = "INNER JOIN `{$this->tableTermTaxonomy}` tt"
                . " ON tt.term_taxonomy_id = tr.term_taxonomy_id"
                . " AND tt.taxonomy = 'mv_genre'";
            $wheres[]  = 'tt.term_id = %d';
            $params[]  = $criteria->genreId;
        }

        // --- Country filter via mv_music_video_countries ---
        if ($criteria->countryCode !== null) {
            $joins[]  = "INNER JOIN `{$this->tableCountries}` mvc"
                . " ON mvc.music_video_id = mv.id";
            $wheres[] = 'mvc.country_code = %s';
            $params[] = $criteria->countryCode;
        }

        // --- Artist filter via mv_relationships ---
        if ($criteria->artistId !== null) {
            $joins[]  = "INNER JOIN `{$this->tableRelationships}` rel"
                . " ON rel.music_video_id = mv.id"
                . " AND rel.entity_type IN ('artist','featured_artist')";
            $wheres[] = 'rel.entity_post_id = %d';
            $params[] = $criteria->artistId;
        }

        // --- Year filter ---
        if ($criteria->year !== null) {
            $wheres[] = 'mv.release_year = %d';
            $params[] = $criteria->year;
        }

        // --- Minimum rating filter ---
        if ($criteria->minRating !== null) {
            $wheres[] = 'mv.avg_rating >= %f';
            $params[] = $criteria->minRating;
        }

        // --- Favorited by user filter ---
        if ($criteria->favoritedByUser !== null) {
            $favTable = $this->wpdb->prefix . 'mv_favorites';
            $joins[]  = "INNER JOIN `{$favTable}` fav ON fav.music_video_id = mv.id AND fav.user_id = %d";
            $params[] = $criteria->favoritedByUser;
        }

        $joinSql  = implode(' ', $joins);
        $whereSql = 'WHERE ' . implode(' AND ', $wheres);
        $orderBy  = $criteria->safeOrderBy();
        $orderDir = $criteria->safeOrderDir();
        $perPage  = min($criteria->perPage, 100);
        $offset   = $criteria->offset();

        $countSql = "SELECT COUNT(DISTINCT mv.id)"
            . " FROM `{$this->table}` mv"
            . " {$joinSql}"
            . " {$whereSql}";

        $dataSql = "SELECT DISTINCT mv.*"
            . " FROM `{$this->table}` mv"
            . " {$joinSql}"
            . " {$whereSql}"
            . " ORDER BY mv.{$orderBy} {$orderDir}"
            . $this->wpdb->prepare(' LIMIT %d OFFSET %d', $perPage, $offset);

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $this->wpdb->get_var($this->wpdb->prepare($countSql, ...$params));
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows  = $this->wpdb->get_results($this->wpdb->prepare($dataSql, ...$params));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $this->wpdb->get_var($countSql);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows  = $this->wpdb->get_results($dataSql);
        }

        return new PaginatedResult($rows ?? [], $total, $criteria->page, $perPage);
    }

    /**
     * Execute the ranking query for getRankings().
     *
     * Uses the composite index idx_status_rating (status, avg_rating) for
     * optimal performance on the ORDER BY avg_rating DESC scan.
     *
     * Requirement 11.4 — Composite indexes for high-frequency queries.
     */
    private function executeRankingQuery(RankingCriteria $criteria): PaginatedResult
    {
        $joins  = [];
        $wheres = ["mv.status = 'published'", 'mv.rating_count > 0'];
        $params = [];

        // --- Genre filter ---
        if ($criteria->genreId !== null) {
            $joins[] = "INNER JOIN `{$this->tableTermRelationships}` tr"
                . " ON tr.object_id = mv.post_id";
            $joins[] = "INNER JOIN `{$this->tableTermTaxonomy}` tt"
                . " ON tt.term_taxonomy_id = tr.term_taxonomy_id"
                . " AND tt.taxonomy = 'mv_genre'";
            $wheres[] = 'tt.term_id = %d';
            $params[] = $criteria->genreId;
        }

        // --- Country filter ---
        if ($criteria->countryCode !== null) {
            $joins[]  = "INNER JOIN `{$this->tableCountries}` mvc"
                . " ON mvc.music_video_id = mv.id";
            $wheres[] = 'mvc.country_code = %s';
            $params[] = $criteria->countryCode;
        }

        // --- Period filter ---
        $interval = $criteria->periodInterval();
        if ($interval !== null) {
            // $interval is produced internally from a whitelist match — safe to inline.
            $wheres[] = "mv.created_at >= DATE_SUB(NOW(), INTERVAL {$interval})";
        }

        $joinSql  = implode(' ', $joins);
        $whereSql = 'WHERE ' . implode(' AND ', $wheres);
        $perPage  = min($criteria->perPage, 100);
        $offset   = $criteria->offset();
        $orderBy  = $criteria->safeOrderBy();

        $countSql = "SELECT COUNT(DISTINCT mv.id)"
            . " FROM `{$this->table}` mv"
            . " {$joinSql}"
            . " {$whereSql}";

        $dataSql = "SELECT DISTINCT mv.*"
            . " FROM `{$this->table}` mv"
            . " {$joinSql}"
            . " {$whereSql}"
            . " ORDER BY mv.{$orderBy} DESC, mv.rating_count DESC"
            . $this->wpdb->prepare(' LIMIT %d OFFSET %d', $perPage, $offset);

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $this->wpdb->get_var($this->wpdb->prepare($countSql, ...$params));
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows  = $this->wpdb->get_results($this->wpdb->prepare($dataSql, ...$params));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $this->wpdb->get_var($countSql);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows  = $this->wpdb->get_results($dataSql);
        }

        return new PaginatedResult($rows ?? [], $total, $criteria->page, $perPage);
    }

    // -------------------------------------------------------------------------
    // Private helpers — utilities
    // -------------------------------------------------------------------------

    /**
     * Build a simple WHERE clause and parameter list from a flat criteria array.
     *
     * Only whitelisted column names are accepted to prevent SQL injection.
     *
     * @param array<string, mixed> $criteria
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function buildSimpleWhere(array $criteria): array
    {
        $allowed = [
            'status'       => '%s',
            'release_year' => '%d',
            'is_verified'  => '%d',
            'post_id'      => '%d',
            'imvdb_id'     => '%d',
        ];

        $conditions = [];
        $params     = [];

        foreach ($criteria as $column => $value) {
            if (!isset($allowed[$column])) {
                continue;
            }

            $conditions[] = "`{$column}` = {$allowed[$column]}";
            $params[]     = $value;
        }

        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

        return [$where, $params];
    }

    /**
     * Convert a model object to a column => value array suitable for wpdb insert/update.
     *
     * Excludes the 'id' column (managed by MySQL AUTO_INCREMENT).
     *
     * @param object $model
     *
     * @return array<string, mixed>
     */
    private function modelToArray(object $model): array
    {
        $data = (array) $model;
        unset($data['id']);

        return $data;
    }

    /**
     * Return a list of wpdb format strings (%s, %d, %f) for the given data array.
     *
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function columnFormats(array $data): array
    {
        $intColumns = [
            'post_id', 'imvdb_id', 'release_year', 'duration_sec',
            'rating_count', 'like_count', 'is_verified',
        ];

        $floatColumns = [
            'avg_rating', 'avg_direction', 'avg_photography',
            'avg_music', 'avg_editing', 'avg_creativity',
        ];

        $formats = [];

        foreach (array_keys($data) as $column) {
            if (in_array($column, $intColumns, true)) {
                $formats[] = '%d';
            } elseif (in_array($column, $floatColumns, true)) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }

        return $formats;
    }

    /**
     * Invalidate the detail cache entries for a given music video.
     *
     * Deletes the slug-based cache key for all known locales and flushes
     * the listing/ranking groups so stale data is not served.
     *
     * Requirement 11.2 — Automatic cache invalidation on data changes.
     *
     * @param int         $mvId The mv_music_videos.id value.
     * @param string|null $slug The slug, if known (avoids an extra DB query).
     */
    private function invalidateDetailCache(int $mvId, ?string $slug): void
    {
        if ($slug === null) {
            $resolvedSlug = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT slug FROM `{$this->table}` WHERE id = %d LIMIT 1",
                    $mvId,
                ),
            );

            $slug = is_string($resolvedSlug) && $resolvedSlug !== '' ? $resolvedSlug : null;
        }

        if ($slug !== null) {
            foreach (['pt-BR', 'en-US'] as $locale) {
                $this->cache->delete(
                    sprintf('slug:%s:%s', $slug, $locale),
                    self::CACHE_GROUP_DETAIL,
                );
            }
        }

        $this->cache->flushGroup(self::CACHE_GROUP_LISTING);
        $this->cache->flushGroup(self::CACHE_GROUP_RANKING);
    }

    /**
     * Build a deterministic cache key for a ListingCriteria instance.
     */
    private function listingCacheKey(ListingCriteria $criteria): string
    {
        return sprintf(
            'listing:%s:%s:%s:%s:%s:%s:%s:%d:%d:%s',
            (string) $criteria->genreId,
            (string) $criteria->countryCode,
            (string) $criteria->artistId,
            (string) $criteria->year,
            (string) $criteria->minRating,
            $criteria->safeOrderBy(),
            $criteria->safeOrderDir(),
            $criteria->page,
            $criteria->perPage,
            (string) $criteria->favoritedByUser,
        );
    }

    /**
     * Build a deterministic cache key for a RankingCriteria instance.
     */
    private function rankingCacheKey(RankingCriteria $criteria): string
    {
        return sprintf(
            'ranking:%s:%s:%s:%s:%d:%d',
            (string) $criteria->genreId,
            (string) $criteria->countryCode,
            (string) $criteria->period,
            $criteria->safeOrderBy(),
            $criteria->page,
            $criteria->perPage,
        );
    }
}

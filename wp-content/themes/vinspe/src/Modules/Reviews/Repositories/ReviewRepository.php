<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Repositories;

use Vinspe\Modules\Reviews\Models\ReviewDTO;
use Vinspe\Support\CacheManager;
use Vinspe\Support\PaginatedResult;

/**
 * Repository for the mv_reviews custom table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 * Integrates CacheManager for read-through caching and group-based
 * invalidation on writes.
 *
 * Requirements:
 *   3.3  — Store reviews in mv_reviews with all required fields.
 *   3.4  — Reject duplicate reviews (user + music_video uniqueness).
 *   3.5  — Recalculate and store avg_rating after insert/update.
 *   3.6  — Recalculate and store avg sub-ratings after insert/update.
 *   3.8  — Record previous version in mv_reviews_history before update.
 *   3.10 — Expose total review count alongside averages.
 *   12.4 — Sanitize and validate all inputs; use prepared statements.
 *   13.3 — Repository is the sole database access layer.
 */
final class ReviewRepository implements ReviewRepositoryInterface
{
    private string $table;

    /** Cache group used for all review-related entries. */
    private const CACHE_GROUP = 'mvp_reviews';

    /** TTL for paginated listing caches (5 minutes). */
    private const CACHE_TTL_LIST = 300;

    /** TTL for aggregate caches (10 minutes). */
    private const CACHE_TTL_AGG = 600;

    public function __construct(
        private readonly \wpdb $wpdb,
        private readonly CacheManager $cache,
        private readonly ReviewHistoryRepository $historyRepo,
    ) {
        $this->table = $this->wpdb->prefix . 'mv_reviews';
    }

    // -------------------------------------------------------------------------
    // Read methods
    // -------------------------------------------------------------------------

    /**
     * Find a single review by its primary key.
     *
     * @param int $id Review ID.
     *
     * @return ReviewDTO|null The review DTO, or null if not found.
     */
    public function findById(int $id): ?ReviewDTO
    {
        $cacheKey = "review:{$id}";
        $cached   = $this->cache->get($cacheKey, self::CACHE_GROUP);

        if ($cached !== null) {
            return $cached;
        }

        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1",
            $id,
        );

        $row = $this->wpdb->get_row($sql, ARRAY_A);

        if ($row === null) {
            return null;
        }

        $dto = ReviewDTO::fromRow($row);
        $this->cache->set($cacheKey, $dto, self::CACHE_GROUP, self::CACHE_TTL_LIST);

        return $dto;
    }

    /**
     * Find a review by user and music video IDs.
     *
     * Used for duplicate-submission checks (Requirement 3.4).
     *
     * @param int $userId       WordPress user ID.
     * @param int $musicVideoId Internal music video ID (mv_music_videos.id).
     *
     * @return ReviewDTO|null The review DTO, or null if the user has not yet reviewed this video.
     */
    public function findByUserAndMV(int $userId, int $musicVideoId): ?ReviewDTO
    {
        $cacheKey = "review:user:{$userId}:mv:{$musicVideoId}";
        $cached   = $this->cache->get($cacheKey, self::CACHE_GROUP);

        if ($cached !== null) {
            return $cached;
        }

        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE user_id        = %d
               AND music_video_id = %d
             LIMIT 1",
            $userId,
            $musicVideoId,
        );

        $row = $this->wpdb->get_row($sql, ARRAY_A);

        if ($row === null) {
            return null;
        }

        $dto = ReviewDTO::fromRow($row);
        $this->cache->set($cacheKey, $dto, self::CACHE_GROUP, self::CACHE_TTL_LIST);

        return $dto;
    }

    /**
     * Return a paginated list of published reviews for a music video,
     * ordered by creation date descending.
     *
     * Requirement 3.10 — Display total review count alongside averages.
     *
     * @param int $mvId    Internal music video ID.
     * @param int $page    1-based page number.
     * @param int $perPage Items per page.
     *
     * @return PaginatedResult<ReviewDTO>
     */
    public function getForMusicVideo(int $mvId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);
        $offset  = ($page - 1) * $perPage;

        $cacheKey = "reviews:mv:{$mvId}:p:{$page}:pp:{$perPage}";
        $cached   = $this->cache->get($cacheKey, self::CACHE_GROUP);

        if ($cached !== null) {
            return $cached;
        }

        // Count total published reviews for this video.
        $countSql = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$this->table}`
             WHERE music_video_id = %d
               AND status         = %s",
            $mvId,
            'published',
        );

        $total = (int) $this->wpdb->get_var($countSql);

        // Fetch the current page.
        $rowsSql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE music_video_id = %d
               AND status         = %s
             ORDER BY created_at DESC
             LIMIT %d OFFSET %d",
            $mvId,
            'published',
            $perPage,
            $offset,
        );

        $rows = $this->wpdb->get_results($rowsSql, ARRAY_A) ?? [];

        $items = array_map(
            static fn (array $row): ReviewDTO => ReviewDTO::fromRow($row),
            $rows,
        );

        $result = new PaginatedResult($items, $total, $page, $perPage);
        $this->cache->set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL_LIST);

        return $result;
    }

    /**
     * Count the total number of reviews submitted by a user (all statuses).
     *
     * @param int $userId WordPress user ID.
     *
     * @return int Total review count.
     */
    public function countByUser(int $userId): int
    {
        $cacheKey = "reviews:count:user:{$userId}";
        $cached   = $this->cache->get($cacheKey, self::CACHE_GROUP);

        if ($cached !== null) {
            return (int) $cached;
        }

        $sql = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$this->table}` WHERE user_id = %d",
            $userId,
        );

        $count = (int) $this->wpdb->get_var($sql);
        $this->cache->set($cacheKey, $count, self::CACHE_GROUP, self::CACHE_TTL_LIST);

        return $count;
    }

    /**
     * Return aggregate statistics for all published reviews of a music video.
     *
     * Returns COUNT, AVG(rating) and AVG of each sub-rating dimension.
     * Sub-rating averages are null when no review has provided that dimension.
     *
     * Requirements 3.5, 3.6, 3.10.
     *
     * @param int $mvId Internal music video ID.
     *
     * @return array{
     *   avg_rating: float,
     *   rating_count: int,
     *   avg_direction: float|null,
     *   avg_photography: float|null,
     *   avg_music: float|null,
     *   avg_editing: float|null,
     *   avg_creativity: float|null,
     * }
     */
    public function getAggregates(int $mvId): array
    {
        $cacheKey = "reviews:agg:mv:{$mvId}";
        $cached   = $this->cache->get($cacheKey, self::CACHE_GROUP);

        if ($cached !== null) {
            return $cached;
        }

        $sql = $this->wpdb->prepare(
            "SELECT
                COUNT(*)                    AS rating_count,
                AVG(rating)                 AS avg_rating,
                AVG(rating_direction)       AS avg_direction,
                AVG(rating_photography)     AS avg_photography,
                AVG(rating_music)           AS avg_music,
                AVG(rating_editing)         AS avg_editing,
                AVG(rating_creativity)      AS avg_creativity
             FROM `{$this->table}`
             WHERE music_video_id = %d
               AND status         = %s",
            $mvId,
            'published',
        );

        $row = $this->wpdb->get_row($sql, ARRAY_A);

        $aggregates = [
            'avg_rating'      => $row !== null ? round((float) ($row['avg_rating'] ?? 0.0), 2) : 0.0,
            'rating_count'    => $row !== null ? (int) ($row['rating_count'] ?? 0) : 0,
            'avg_direction'   => $row !== null && isset($row['avg_direction'])   && $row['avg_direction']   !== null ? round((float) $row['avg_direction'],   2) : null,
            'avg_photography' => $row !== null && isset($row['avg_photography']) && $row['avg_photography'] !== null ? round((float) $row['avg_photography'], 2) : null,
            'avg_music'       => $row !== null && isset($row['avg_music'])       && $row['avg_music']       !== null ? round((float) $row['avg_music'],       2) : null,
            'avg_editing'     => $row !== null && isset($row['avg_editing'])     && $row['avg_editing']     !== null ? round((float) $row['avg_editing'],     2) : null,
            'avg_creativity'  => $row !== null && isset($row['avg_creativity'])  && $row['avg_creativity']  !== null ? round((float) $row['avg_creativity'],  2) : null,
        ];

        $this->cache->set($cacheKey, $aggregates, self::CACHE_GROUP, self::CACHE_TTL_AGG);

        return $aggregates;
    }

    // -------------------------------------------------------------------------
    // Write methods
    // -------------------------------------------------------------------------

    /**
     * Insert a new review row and return the new primary key.
     *
     * Requirement 3.3 — Store review with user_id, music_video_id, rating,
     * sub_ratings (individual columns), review_text, timestamps.
     *
     * @param int         $userId       WordPress user ID.
     * @param int         $musicVideoId Internal music video ID.
     * @param float       $rating       General rating (0.0–10.0).
     * @param array<string, float|null> $subRatings Associative array with keys:
     *                                  direction, photography, music, editing, creativity.
     * @param string|null $reviewText   Optional review text.
     *
     * @return int The new review ID (> 0) on success, 0 on failure.
     */
    public function insert(
        int $userId,
        int $musicVideoId,
        float $rating,
        array $subRatings,
        ?string $reviewText,
    ): int {
        $data = [
            'user_id'            => $userId,
            'music_video_id'     => $musicVideoId,
            'rating'             => $rating,
            'rating_direction'   => $subRatings['direction']   ?? null,
            'rating_photography' => $subRatings['photography'] ?? null,
            'rating_music'       => $subRatings['music']       ?? null,
            'rating_editing'     => $subRatings['editing']     ?? null,
            'rating_creativity'  => $subRatings['creativity']  ?? null,
            'review_text'        => $reviewText,
            'like_count'         => 0,
            'status'             => 'published',
        ];

        $formats = [
            '%d', // user_id
            '%d', // music_video_id
            '%f', // rating
            ($subRatings['direction']   ?? null) !== null ? '%f' : null,
            ($subRatings['photography'] ?? null) !== null ? '%f' : null,
            ($subRatings['music']       ?? null) !== null ? '%f' : null,
            ($subRatings['editing']     ?? null) !== null ? '%f' : null,
            ($subRatings['creativity']  ?? null) !== null ? '%f' : null,
            $reviewText !== null ? '%s' : null,
            '%d', // like_count
            '%s', // status
        ];

        // wpdb->insert accepts null values; pass null format for nullable columns.
        $result = $this->wpdb->insert($this->table, $data, $formats);

        if ($result === false || $result === 0) {
            return 0;
        }

        $newId = (int) $this->wpdb->insert_id;

        $this->invalidateCacheForMV($musicVideoId);
        $this->invalidateCacheForUser($userId);

        return $newId;
    }

    /**
     * Update an existing review.
     *
     * Before applying the update, a snapshot of the current row is written to
     * mv_reviews_history via ReviewHistoryRepository::snapshot().
     *
     * Requirement 3.8 — Record previous version in history before update.
     *
     * @param int         $id         Review ID.
     * @param float       $rating     New general rating.
     * @param array<string, float|null> $subRatings New sub-ratings.
     * @param string|null $reviewText New review text.
     *
     * @return bool True on success, false on failure.
     */
    public function update(
        int $id,
        float $rating,
        array $subRatings,
        ?string $reviewText,
    ): bool {
        // Snapshot the current state before overwriting (Requirement 3.8).
        $this->historyRepo->snapshot($id);

        $data = [
            'rating'             => $rating,
            'rating_direction'   => $subRatings['direction']   ?? null,
            'rating_photography' => $subRatings['photography'] ?? null,
            'rating_music'       => $subRatings['music']       ?? null,
            'rating_editing'     => $subRatings['editing']     ?? null,
            'rating_creativity'  => $subRatings['creativity']  ?? null,
            'review_text'        => $reviewText,
        ];

        $formats = [
            '%f', // rating
            $subRatings['direction']   !== null ? '%f' : null,
            $subRatings['photography'] !== null ? '%f' : null,
            $subRatings['music']       !== null ? '%f' : null,
            $subRatings['editing']     !== null ? '%f' : null,
            $subRatings['creativity']  !== null ? '%f' : null,
            $reviewText !== null ? '%s' : null,
        ];

        $result = $this->wpdb->update(
            $this->table,
            $data,
            ['id' => $id],
            $formats,
            ['%d'],
        );

        if ($result === false) {
            return false;
        }

        // Invalidate caches for this review and its music video.
        $this->invalidateCacheForReview($id);

        return true;
    }

    /**
     * Delete a review by its primary key.
     *
     * @param int $id Review ID.
     *
     * @return bool True on success, false on failure.
     */
    public function delete(int $id): bool
    {
        // Fetch the review first so we can invalidate the right cache groups.
        $review = $this->findById($id);

        $result = $this->wpdb->delete(
            $this->table,
            ['id' => $id],
            ['%d'],
        );

        if ($result === false) {
            return false;
        }

        if ($review !== null) {
            $this->invalidateCacheForMV($review->musicVideoId);
            $this->invalidateCacheForUser($review->userId);
        }

        $this->cache->delete("review:{$id}", self::CACHE_GROUP);

        return true;
    }

    /**
     * Atomically increment the like_count for a review.
     *
     * Requirement 4.8 — Display total likes from a denormalised field.
     *
     * @param int $id Review ID.
     *
     * @return bool True on success.
     */
    public function incrementLikeCount(int $id): bool
    {
        $sql = $this->wpdb->prepare(
            "UPDATE `{$this->table}`
             SET like_count = like_count + 1
             WHERE id = %d",
            $id,
        );

        $result = $this->wpdb->query($sql);

        if ($result !== false && $result > 0) {
            $this->cache->delete("review:{$id}", self::CACHE_GROUP);
        }

        return $result !== false;
    }

    // -------------------------------------------------------------------------
    // Cache helpers
    // -------------------------------------------------------------------------

    /**
     * Invalidate all cache entries related to a specific review row.
     *
     * Fetches the review to determine its music_video_id and user_id,
     * then flushes the relevant keys.
     *
     * @param int $reviewId Review ID.
     */
    private function invalidateCacheForReview(int $reviewId): void
    {
        $this->cache->delete("review:{$reviewId}", self::CACHE_GROUP);

        // Re-fetch to get music_video_id and user_id for broader invalidation.
        $sql = $this->wpdb->prepare(
            "SELECT user_id, music_video_id FROM `{$this->table}` WHERE id = %d LIMIT 1",
            $reviewId,
        );

        $row = $this->wpdb->get_row($sql, ARRAY_A);

        if ($row !== null) {
            $this->invalidateCacheForMV((int) $row['music_video_id']);
            $this->invalidateCacheForUser((int) $row['user_id']);
            $this->cache->delete(
                "review:user:{$row['user_id']}:mv:{$row['music_video_id']}",
                self::CACHE_GROUP,
            );
        }
    }

    /**
     * Flush all listing and aggregate caches for a music video.
     *
     * @param int $mvId Internal music video ID.
     */
    private function invalidateCacheForMV(int $mvId): void
    {
        // Flush the aggregate cache entry.
        $this->cache->delete("reviews:agg:mv:{$mvId}", self::CACHE_GROUP);

        // Flush the whole group so paginated listing caches are also cleared.
        // This is a broad invalidation; a more granular approach would track
        // all page/perPage combinations, but group flush is simpler and safe.
        $this->cache->flushGroup(self::CACHE_GROUP);
    }

    /**
     * Flush user-scoped cache entries.
     *
     * @param int $userId WordPress user ID.
     */
    private function invalidateCacheForUser(int $userId): void
    {
        $this->cache->delete("reviews:count:user:{$userId}", self::CACHE_GROUP);
    }
}

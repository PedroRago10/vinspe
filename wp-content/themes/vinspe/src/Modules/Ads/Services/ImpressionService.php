<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Services;

use Vinspe\Modules\Ads\Repositories\AdClickRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;
use Vinspe\Modules\Ads\Repositories\AdImpressionRepository;

/**
 * Handles recording of ad impressions and clicks.
 *
 * Impressions are recorded through the repository without scheduling one
 * WP-Cron event per request. In production, this repository boundary can be
 * replaced by a batched queue writer without changing the REST controller.
 *
 * After incrementing, the creative is re-fetched to check whether the
 * impression_limit has been reached; if so, the status is set to 'exhausted'
 * and the creative will no longer be served (Requirement 8.7).
 *
 * Requirements:
 *   8.5 — Register each ad impression in mv_ad_impressions.
 *   8.6 — Register each ad click in mv_ad_clicks.
 *   8.7 — Pause (exhaust) creative automatically when impression_limit is reached.
 *   13.2 — Business rules live in service classes, not in global functions.
 *   13.3 — All DB access goes through repository classes.
 */
final class ImpressionService
{
    public function __construct(
        private readonly AdImpressionRepository $impressionRepo,
        private readonly AdClickRepository      $clickRepo,
        private readonly AdCreativeRepository   $creativeRepo,
    ) {}

    /**
     * Record an ad impression for the given creative.
     *
     * Immediately increments the denormalised impression_count on the creative
     * row and appends the full impression record. After incrementing, checks
     * whether the impression_limit has been
     * reached and marks the creative as 'exhausted' if so.
     *
     * Requirement 8.5 — Register each impression with creative_id, user_id,
     *                    session_id, timestamp and page URL.
     * Requirement 8.7 — Pause creative when impression_limit is reached.
     *
     * @param int         $creativeId The creative that was displayed.
     * @param int|null    $userId     Logged-in user ID, or null for anonymous visitors.
     * @param string      $sessionId  Browser/session identifier (max 64 chars).
     * @param string      $pageUrl    URL of the page where the impression occurred.
     */
    public function recordImpression(
        int    $creativeId,
        ?int   $userId,
        string $sessionId,
        string $pageUrl,
    ): void {
        $this->creativeRepo->incrementImpressionCount($creativeId);
        $this->impressionRepo->insert($creativeId, $userId, $sessionId, $pageUrl);

        // Re-fetch the creative to check whether the impression_limit has
        // been reached. When impression_limit is null the creative has no
        // cap and should never be exhausted by this check.
        $creative = $this->creativeRepo->findById($creativeId);

        if (
            $creative !== null
            && $creative->impressionLimit !== null
            && $creative->impressionCount >= $creative->impressionLimit
        ) {
            $this->creativeRepo->updateStatus($creativeId, 'exhausted');
        }
    }

    /**
     * Record an ad click for the given creative.
     *
     * Inserts a row into mv_ad_clicks and increments the denormalised
     * click_count on the creative row.
     *
     * Requirement 8.6 — Register each click with creative_id, user_id,
     *                    session_id, timestamp and destination URL.
     *
     * @param int         $creativeId     The creative that was clicked.
     * @param int|null    $userId         Logged-in user ID, or null for anonymous visitors.
     * @param string      $sessionId      Browser/session identifier (max 64 chars).
     * @param string      $destinationUrl URL the user was redirected to after clicking.
     */
    public function recordClick(
        int    $creativeId,
        ?int   $userId,
        string $sessionId,
        string $destinationUrl,
    ): void {
        $this->clickRepo->insert($creativeId, $userId, $sessionId, $destinationUrl);
        $this->creativeRepo->incrementClickCount($creativeId);
    }

    /**
     * Register the WP-Cron action hook for async impression persistence.
     *
     * Must be called during theme bootstrap (e.g. from the Ads Bootstrap class)
     * so that the scheduled event has a handler when WP-Cron fires.
     *
     * Requirement 8.5 — Async persistence of impression rows.
     * Requirement 13.4 — Hooks are registered in bootstrap/service classes.
     */
    public function registerHooks(): void
    {
        // Kept for bootstrap compatibility. Impression persistence no longer
        // schedules one WP-Cron event per request.
    }

    /**
     * WP-Cron callback: persist the impression row to mv_ad_impressions.
     *
     * This method is invoked asynchronously by WP-Cron after being scheduled
     * by {@see self::recordImpression()}. It performs the actual DB insert that
     * was deferred to avoid blocking the HTTP response.
     *
     * Requirement 8.5 — Persist impression record with all required fields.
     *
     * @param int         $creativeId The creative that was displayed.
     * @param int|null    $userId     Logged-in user ID, or null for anonymous visitors.
     * @param string      $sessionId  Browser/session identifier (max 64 chars).
     * @param string      $pageUrl    URL of the page where the impression occurred.
     */
    public function handleAsyncImpression(
        int    $creativeId,
        ?int   $userId,
        string $sessionId,
        string $pageUrl,
    ): void {
        $this->impressionRepo->insert($creativeId, $userId, $sessionId, $pageUrl);
    }
}

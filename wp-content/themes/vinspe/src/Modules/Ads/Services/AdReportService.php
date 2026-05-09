<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Services;

use Vinspe\Modules\Ads\Models\AdCampaignDTO;
use Vinspe\Modules\Ads\Repositories\AdCampaignRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;

/**
 * Generates performance reports for Ad Campaigns.
 *
 * Aggregates impression and click data from mv_ad_impressions and
 * mv_ad_clicks (joined through mv_ad_creatives) to produce campaign-level
 * metrics: total impressions, total clicks, CTR and delivery percentage.
 *
 * Requirements:
 *   8.9  — Admin panel reports with total impressions, total clicks, CTR
 *           and delivery percentage relative to the impression limit.
 *   13.2 — Business rules live in service classes.
 *   13.3 — All DB access goes through repository classes or $wpdb directly
 *           when aggregation queries span multiple tables.
 */
final class AdReportService
{
    private string $impressionsTable;
    private string $clicksTable;
    private string $creativesTable;

    public function __construct(
        private readonly AdCampaignRepository  $campaignRepo,
        private readonly AdCreativeRepository  $creativeRepo,
        private readonly \wpdb                 $wpdb,
    ) {
        $this->impressionsTable = $this->wpdb->prefix . 'mv_ad_impressions';
        $this->clicksTable      = $this->wpdb->prefix . 'mv_ad_clicks';
        $this->creativesTable   = $this->wpdb->prefix . 'mv_ad_creatives';
    }

    /**
     * Build a performance report for a single campaign.
     *
     * Aggregates impression and click counts across all creatives belonging
     * to the campaign, then computes CTR and delivery percentage.
     *
     * Delivery percentage is calculated against the sum of impression_limit
     * values for all creatives in the campaign. When no creative has an
     * impression_limit set (all NULL), delivery_pct is returned as 0.0.
     *
     * Requirement 8.9 — total_impressions, total_clicks, CTR, delivery_pct.
     *
     * @param int $campaignId The campaign to report on.
     *
     * @return array{
     *   campaign: AdCampaignDTO|null,
     *   total_impressions: int,
     *   total_clicks: int,
     *   ctr: float,
     *   delivery_pct: float
     * }
     */
    public function getCampaignReport(int $campaignId): array
    {
        $campaign = $this->campaignRepo->findById($campaignId);

        // Aggregate impressions for all creatives in this campaign.
        $impressionsSql = $this->wpdb->prepare(
            "SELECT COUNT(i.id) AS total_impressions
             FROM `{$this->impressionsTable}` i
             INNER JOIN `{$this->creativesTable}` c ON c.id = i.creative_id
             WHERE c.campaign_id = %d",
            $campaignId,
        );

        $impressionsRow = $this->wpdb->get_row($impressionsSql);
        $totalImpressions = (int) ($impressionsRow->total_impressions ?? 0);

        // Aggregate clicks for all creatives in this campaign.
        $clicksSql = $this->wpdb->prepare(
            "SELECT COUNT(cl.id) AS total_clicks
             FROM `{$this->clicksTable}` cl
             INNER JOIN `{$this->creativesTable}` c ON c.id = cl.creative_id
             WHERE c.campaign_id = %d",
            $campaignId,
        );

        $clicksRow = $this->wpdb->get_row($clicksSql);
        $totalClicks = (int) ($clicksRow->total_clicks ?? 0);

        // Sum of impression_limit across all creatives (NULL limits are ignored).
        $limitSql = $this->wpdb->prepare(
            "SELECT SUM(impression_limit) AS total_limit
             FROM `{$this->creativesTable}`
             WHERE campaign_id = %d",
            $campaignId,
        );

        $limitRow   = $this->wpdb->get_row($limitSql);
        $totalLimit = isset($limitRow->total_limit) ? (int) $limitRow->total_limit : 0;

        // CTR = (clicks / impressions) * 100; 0 when there are no impressions.
        $ctr = $totalImpressions > 0
            ? round(($totalClicks / $totalImpressions) * 100, 2)
            : 0.0;

        // Delivery % = (impressions / total_limit) * 100; 0 when limit is unset.
        $deliveryPct = $totalLimit > 0
            ? round(($totalImpressions / $totalLimit) * 100, 2)
            : 0.0;

        return [
            'campaign'          => $campaign,
            'total_impressions' => $totalImpressions,
            'total_clicks'      => $totalClicks,
            'ctr'               => $ctr,
            'delivery_pct'      => $deliveryPct,
        ];
    }

    /**
     * Build reports for all campaigns.
     *
     * Convenience method that calls getCampaignReport() for every campaign
     * returned by the repository.
     *
     * @return array<int, array{
     *   campaign: AdCampaignDTO|null,
     *   total_impressions: int,
     *   total_clicks: int,
     *   ctr: float,
     *   delivery_pct: float
     * }>
     */
    public function getAllCampaignReports(): array
    {
        $campaigns = $this->campaignRepo->findActive();
        $reports   = [];

        foreach ($campaigns as $campaign) {
            $reports[$campaign->id] = $this->getCampaignReport($campaign->id);
        }

        return $reports;
    }
}

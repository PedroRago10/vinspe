<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Services;

use Vinspe\Modules\Ads\Repositories\AdCampaignRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;

/**
 * Handles automatic expiration of Ad Campaigns whose end_date has passed.
 *
 * Requirements:
 *   8.8  — When the end_date of an Ad_Campaign is reached, automatically end
 *           all Ad_Creatives of that campaign.
 *   13.2 — Business rules are centralised in service classes, decoupled from
 *           WordPress globals, enabling isolated unit testing.
 */
final class CampaignExpirationService
{
    public function __construct(
        private readonly AdCampaignRepository $campaignRepo,
        private readonly AdCreativeRepository $creativeRepo,
    ) {}

    /**
     * Expire all active campaigns whose end_date is in the past.
     *
     * For each expired campaign:
     *   1. Pause every active creative belonging to the campaign.
     *   2. Mark the campaign itself as 'ended'.
     *
     * Requirement 8.8 — Automatically end all creatives when campaign expires.
     */
    public function expireAll(): void
    {
        $expiredCampaigns = $this->campaignRepo->findExpired();

        foreach ($expiredCampaigns as $campaign) {
            $this->creativeRepo->pauseAllForCampaign($campaign->id);
            $this->campaignRepo->updateStatus($campaign->id, 'ended');
        }
    }
}

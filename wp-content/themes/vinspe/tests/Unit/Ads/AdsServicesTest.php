<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Ads;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Ads\Models\AdCreativeDTO;
use Vinspe\Modules\Ads\Models\AdPosition;
use Vinspe\Modules\Ads\Repositories\AdClickRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;
use Vinspe\Modules\Ads\Repositories\AdImpressionRepository;
use Vinspe\Modules\Ads\Services\AdSelectionService;
use Vinspe\Modules\Ads\Services\ImpressionService;
use Vinspe\Support\CacheManager;
use WP_Mock;

/**
 * Unit tests for AdSelectionService and ImpressionService.
 *
 * Requirements: 8.4, 8.5, 8.6, 8.7, 8.10, 13.2, 13.3
 */
final class AdsServicesTest extends TestCase
{
    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Build an AdCreativeDTO with the given id, impressionCount and impressionLimit.
     */
    private function makeCreative(
        int     $id,
        int     $impressionCount,
        ?int    $impressionLimit,
        string  $status = 'active',
    ): AdCreativeDTO {
        return new AdCreativeDTO(
            id:              $id,
            campaignId:      1,
            position:        AdPosition::HomeTop,
            creativeType:    'image',
            content:         'https://example.com/ad.jpg',
            destinationUrl:  'https://example.com',
            impressionLimit: $impressionLimit,
            clickLimit:      null,
            impressionCount: $impressionCount,
            clickCount:      0,
            status:          $status,
            createdAt:       '2024-01-01 00:00:00',
            updatedAt:       '2024-01-01 00:00:00',
        );
    }

    /**
     * Build a CacheManager mock that always bypasses the cache (cache miss),
     * so the service always calls the repository callback.
     */
    private function makeCacheBypass(): CacheManager
    {
        $cache = $this->createMock(CacheManager::class);
        $cache->method('remember')
            ->willReturnCallback(
                static fn (string $k, string $g, int $ttl, callable $cb): mixed => $cb()
            );

        return $cache;
    }

    // =========================================================================
    // AdSelectionService — selectForPosition()
    // =========================================================================

    /**
     * selectForPosition() must return the creative with the lowest delivery ratio
     * (i.e., the first element returned by the repository, which orders by ratio ASC).
     *
     * Requirement 8.4 — Prioritise creative with lowest delivery ratio.
     */
    public function testSelectForPositionReturnsCreativeWithLowestDeliveryRatio(): void
    {
        // Three creatives with ascending delivery ratios: 10/1000 < 50/1000 < 200/1000
        $lowest  = $this->makeCreative(1, 10,  1000);
        $middle  = $this->makeCreative(2, 50,  1000);
        $highest = $this->makeCreative(3, 200, 1000);

        // Repository returns them already sorted by ratio ASC (as the real query does)
        $repo = $this->createMock(AdCreativeRepository::class);
        $repo->method('findActiveForPosition')
            ->willReturn([$lowest, $middle, $highest]);

        $service = new AdSelectionService($repo, $this->makeCacheBypass());

        $selected = $service->selectForPosition(AdPosition::HomeTop);

        $this->assertNotNull($selected);
        $this->assertSame(1, $selected->id, 'Expected creative with id=1 (lowest ratio) to be selected');
    }

    /**
     * selectForPosition() must return null when no active creatives exist for
     * the requested position.
     *
     * Requirement 8.10 — Return null when no active creative is available.
     */
    public function testSelectForPositionReturnsNullWhenNoActiveCreatives(): void
    {
        $repo = $this->createMock(AdCreativeRepository::class);
        $repo->method('findActiveForPosition')->willReturn([]);

        $service = new AdSelectionService($repo, $this->makeCacheBypass());

        $this->assertNull($service->selectForPosition(AdPosition::Sidebar));
    }

    /**
     * selectForPosition() must return the only creative when exactly one exists.
     *
     * Requirement 8.4
     */
    public function testSelectForPositionReturnsSingleCreativeWhenOnlyOneExists(): void
    {
        $creative = $this->makeCreative(42, 5, 100);

        $repo = $this->createMock(AdCreativeRepository::class);
        $repo->method('findActiveForPosition')->willReturn([$creative]);

        $service = new AdSelectionService($repo, $this->makeCacheBypass());

        $selected = $service->selectForPosition(AdPosition::Footer);

        $this->assertNotNull($selected);
        $this->assertSame(42, $selected->id);
    }

    /**
     * selectForPosition() must return the first creative even when impression_limit
     * is null (no cap), treating it as ratio 0 (always eligible, sorted first).
     *
     * Requirement 8.4
     */
    public function testSelectForPositionPrefersCreativeWithNullImpressionLimit(): void
    {
        // Creative with null limit (ratio treated as 0) should come first
        $noLimit = $this->makeCreative(10, 500, null);
        $capped  = $this->makeCreative(11, 10,  1000);

        $repo = $this->createMock(AdCreativeRepository::class);
        // Repository returns null-limit creative first (as the real ORDER BY ISNULL DESC does)
        $repo->method('findActiveForPosition')->willReturn([$noLimit, $capped]);

        $service = new AdSelectionService($repo, $this->makeCacheBypass());

        $selected = $service->selectForPosition(AdPosition::HomeMid);

        $this->assertNotNull($selected);
        $this->assertSame(10, $selected->id);
    }

    // =========================================================================
    // ImpressionService — recordImpression()
    // =========================================================================

    /**
     * recordImpression() must increment the impression counter and insert
     * the impression row without scheduling per-request cron work.
     *
     * Requirement 8.5 — Register each ad impression.
     */
    public function testRecordImpressionIncrementsCountAndInsertsRow(): void
    {
        $creativeId = 7;
        // Creative still below limit after increment
        $creative = $this->makeCreative($creativeId, 5, 100);

        $creativeRepo = $this->createMock(AdCreativeRepository::class);
        $creativeRepo->expects($this->once())
            ->method('incrementImpressionCount')
            ->with($creativeId);

        $creativeRepo->method('findById')
            ->with($creativeId)
            ->willReturn($creative);

        // Status must NOT be updated (count < limit)
        $creativeRepo->expects($this->never())->method('updateStatus');

        $impressionRepo = $this->createMock(AdImpressionRepository::class);
        $impressionRepo->expects($this->once())
            ->method('insert')
            ->with($creativeId, null, 'sess_abc', 'https://example.com/page')
            ->willReturn(123);

        $clickRepo      = $this->createMock(AdClickRepository::class);
        WP_Mock::userFunction('wp_schedule_single_event')->never();

        $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
        $service->recordImpression($creativeId, null, 'sess_abc', 'https://example.com/page');
    }

    /**
     * recordImpression() must call updateStatus('exhausted') when impression_count
     * reaches impression_limit after incrementing.
     *
     * Requirement 8.7 — Pause creative automatically when impression_limit is reached.
     */
    public function testRecordImpressionExhaustsCreativeWhenLimitReached(): void
    {
        $creativeId = 3;
        $limit      = 100;
        // After increment, count == limit → exhausted
        $creative = $this->makeCreative($creativeId, $limit, $limit);

        $creativeRepo = $this->createMock(AdCreativeRepository::class);
        $creativeRepo->expects($this->once())
            ->method('incrementImpressionCount')
            ->with($creativeId);

        $creativeRepo->expects($this->once())
            ->method('findById')
            ->with($creativeId)
            ->willReturn($creative);

        $creativeRepo->expects($this->once())
            ->method('updateStatus')
            ->with($creativeId, 'exhausted');

        $impressionRepo = $this->createMock(AdImpressionRepository::class);
        $impressionRepo->expects($this->once())
            ->method('insert')
            ->with($creativeId, 1, 'sess_xyz', 'https://example.com')
            ->willReturn(124);

        $clickRepo      = $this->createMock(AdClickRepository::class);

        $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
        $service->recordImpression($creativeId, 1, 'sess_xyz', 'https://example.com');
    }

    /**
     * recordImpression() must NOT call updateStatus when impression_limit is null.
     *
     * Requirement 8.7 — No cap means the creative is never exhausted by this check.
     */
    public function testRecordImpressionDoesNotExhaustCreativeWithNullLimit(): void
    {
        $creativeId = 5;
        // No impression limit
        $creative = $this->makeCreative($creativeId, 99999, null);

        $creativeRepo = $this->createMock(AdCreativeRepository::class);
        $creativeRepo->method('incrementImpressionCount');
        $creativeRepo->method('findById')->willReturn($creative);
        $creativeRepo->expects($this->never())->method('updateStatus');

        $impressionRepo = $this->createMock(AdImpressionRepository::class);
        $impressionRepo->expects($this->once())
            ->method('insert')
            ->with($creativeId, null, 'sess_no_limit', 'https://example.com')
            ->willReturn(125);

        $clickRepo      = $this->createMock(AdClickRepository::class);

        $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
        $service->recordImpression($creativeId, null, 'sess_no_limit', 'https://example.com');
    }

    // =========================================================================
    // ImpressionService — recordClick()
    // =========================================================================

    /**
     * recordClick() must insert a click record and increment the click counter.
     *
     * Requirement 8.6 — Register each ad click.
     */
    public function testRecordClickInsertsClickAndIncrementsCount(): void
    {
        $creativeId     = 9;
        $userId         = 42;
        $sessionId      = 'sess_click_test';
        $destinationUrl = 'https://example.com/destination';

        $clickRepo = $this->createMock(AdClickRepository::class);
        $clickRepo->expects($this->once())
            ->method('insert')
            ->with($creativeId, $userId, $sessionId, $destinationUrl)
            ->willReturn(1);

        $creativeRepo = $this->createMock(AdCreativeRepository::class);
        $creativeRepo->expects($this->once())
            ->method('incrementClickCount')
            ->with($creativeId);

        $impressionRepo = $this->createMock(AdImpressionRepository::class);

        $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
        $service->recordClick($creativeId, $userId, $sessionId, $destinationUrl);

        $this->addToAssertionCount(1);
    }

    /**
     * recordClick() must work for anonymous users (userId = null).
     *
     * Requirement 8.6 — user_id is null for anonymous visitors.
     */
    public function testRecordClickWorksForAnonymousUser(): void
    {
        $creativeId     = 11;
        $sessionId      = 'sess_anon';
        $destinationUrl = 'https://example.com/anon';

        $clickRepo = $this->createMock(AdClickRepository::class);
        $clickRepo->expects($this->once())
            ->method('insert')
            ->with($creativeId, null, $sessionId, $destinationUrl)
            ->willReturn(2);

        $creativeRepo = $this->createMock(AdCreativeRepository::class);
        $creativeRepo->expects($this->once())
            ->method('incrementClickCount')
            ->with($creativeId);

        $impressionRepo = $this->createMock(AdImpressionRepository::class);

        $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
        $service->recordClick($creativeId, null, $sessionId, $destinationUrl);

        $this->addToAssertionCount(1);
    }
}

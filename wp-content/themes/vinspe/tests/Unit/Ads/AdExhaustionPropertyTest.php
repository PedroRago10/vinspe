<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Ads;

use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Ads\Models\AdCreativeDTO;
use Vinspe\Modules\Ads\Models\AdPosition;
use Vinspe\Modules\Ads\Repositories\AdClickRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;
use Vinspe\Modules\Ads\Repositories\AdImpressionRepository;
use Vinspe\Modules\Ads\Services\ImpressionService;
use WP_Mock;

/**
 * Property-based tests for ImpressionService — Property 19.
 *
 * **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
 * **Validates: Requirements 8.7**
 *
 * Invariant: For any creative with impression_limit N, after recording N
 * impressions (i.e., impression_count reaches impression_limit), the status
 * must be set to 'exhausted' and the creative must not be selected for display.
 *
 * Concretely:
 *   - When findById() returns a creative with impression_count == impression_limit,
 *     updateStatus($id, 'exhausted') must be called exactly once.
 *   - When impression_count < impression_limit, updateStatus must NOT be called.
 *   - When impression_limit is null (no cap), updateStatus must never be called.
 */
final class AdExhaustionPropertyTest extends TestCase
{
    use TestTrait;

    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build an AdCreativeDTO where impressionCount == impressionLimit,
     * simulating the state after incrementImpressionCount() has been called
     * and the limit has just been reached.
     */
    private function makeExhaustedCreative(int $id, int $limit): AdCreativeDTO
    {
        return new AdCreativeDTO(
            id:              $id,
            campaignId:      1,
            position:        AdPosition::HomeTop,
            creativeType:    'image',
            content:         'https://example.com/ad.jpg',
            destinationUrl:  'https://example.com',
            impressionLimit: $limit,
            clickLimit:      null,
            impressionCount: $limit,   // count == limit → exhausted
            clickCount:      0,
            status:          'active',
            createdAt:       '2024-01-01 00:00:00',
            updatedAt:       '2024-01-01 00:00:00',
        );
    }

    /**
     * Build an AdCreativeDTO where impressionCount is strictly below
     * impressionLimit, simulating a creative that is not yet exhausted.
     */
    private function makeActiveCreative(int $id, int $count, int $limit): AdCreativeDTO
    {
        return new AdCreativeDTO(
            id:              $id,
            campaignId:      1,
            position:        AdPosition::HomeTop,
            creativeType:    'image',
            content:         'https://example.com/ad.jpg',
            destinationUrl:  'https://example.com',
            impressionLimit: $limit,
            clickLimit:      null,
            impressionCount: $count,   // count < limit → still active
            clickCount:      0,
            status:          'active',
            createdAt:       '2024-01-01 00:00:00',
            updatedAt:       '2024-01-01 00:00:00',
        );
    }

    // =========================================================================
    // Property 19 — exhaustion when limit is reached
    // =========================================================================

    /**
     * **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
     * **Validates: Requirements 8.7**
     *
     * For any positive impression_limit N, when findById() returns a creative
     * whose impression_count equals N (the limit has just been reached after
     * incrementing), updateStatus must be called exactly once with 'exhausted'.
     */
    public function testUpdateStatusExhaustedIsCalledWhenImpressionCountReachesLimit(): void
    {
        WP_Mock::userFunction('wp_schedule_single_event', ['return' => true]);

        $this->forAll(
            Generators::choose(1, 10000)  // impression_limit (positive integer)
        )->then(function (int $limit): void {
            $creativeId = 1;
            $creative   = $this->makeExhaustedCreative($creativeId, $limit);

            $creativeRepo = $this->createMock(AdCreativeRepository::class);
            $creativeRepo->expects($this->once())
                ->method('incrementImpressionCount')
                ->with($creativeId);

            $creativeRepo->expects($this->once())
                ->method('findById')
                ->with($creativeId)
                ->willReturn($creative);

            // updateStatus('exhausted') must be called exactly once.
            $creativeRepo->expects($this->once())
                ->method('updateStatus')
                ->with($creativeId, 'exhausted');

            $impressionRepo = $this->createMock(AdImpressionRepository::class);
            $clickRepo      = $this->createMock(AdClickRepository::class);

            $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
            $service->recordImpression($creativeId, null, 'sess_abc', 'https://example.com/page');
        });
    }

    /**
     * **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
     * **Validates: Requirements 8.7**
     *
     * For any creative whose impression_count is strictly below impression_limit
     * after incrementing, updateStatus must NOT be called — the creative remains
     * active and eligible for selection.
     */
    public function testUpdateStatusIsNotCalledWhenImpressionCountIsBelowLimit(): void
    {
        WP_Mock::userFunction('wp_schedule_single_event', ['return' => true]);

        $this->forAll(
            Generators::choose(2, 10000)  // impression_limit >= 2
        )->then(function (int $limit): void {
            $creativeId = 2;
            // count = limit - 1 → still below limit after increment
            $creative = $this->makeActiveCreative($creativeId, $limit - 1, $limit);

            $creativeRepo = $this->createMock(AdCreativeRepository::class);
            $creativeRepo->method('incrementImpressionCount');

            $creativeRepo->expects($this->once())
                ->method('findById')
                ->with($creativeId)
                ->willReturn($creative);

            // updateStatus must NOT be called.
            $creativeRepo->expects($this->never())
                ->method('updateStatus');

            $impressionRepo = $this->createMock(AdImpressionRepository::class);
            $clickRepo      = $this->createMock(AdClickRepository::class);

            $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
            $service->recordImpression($creativeId, null, 'sess_xyz', 'https://example.com/page');
        });
    }

    /**
     * **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
     * **Validates: Requirements 8.7**
     *
     * When impression_limit is null (no cap), updateStatus must never be
     * called regardless of the impression_count value — an uncapped creative
     * is never exhausted by this check.
     */
    public function testUpdateStatusIsNotCalledWhenImpressionLimitIsNull(): void
    {
        WP_Mock::userFunction('wp_schedule_single_event', ['return' => true]);

        $this->forAll(
            Generators::choose(0, 100000)  // any impression_count
        )->then(function (int $count): void {
            $creativeId = 3;

            // Creative with no impression limit.
            $creative = new AdCreativeDTO(
                id:              $creativeId,
                campaignId:      1,
                position:        AdPosition::Sidebar,
                creativeType:    'html',
                content:         '<div>Ad</div>',
                destinationUrl:  null,
                impressionLimit: null,   // no cap
                clickLimit:      null,
                impressionCount: $count,
                clickCount:      0,
                status:          'active',
                createdAt:       '2024-01-01 00:00:00',
                updatedAt:       '2024-01-01 00:00:00',
            );

            $creativeRepo = $this->createMock(AdCreativeRepository::class);
            $creativeRepo->method('incrementImpressionCount');

            $creativeRepo->expects($this->once())
                ->method('findById')
                ->with($creativeId)
                ->willReturn($creative);

            // updateStatus must NOT be called when there is no limit.
            $creativeRepo->expects($this->never())
                ->method('updateStatus');

            $impressionRepo = $this->createMock(AdImpressionRepository::class);
            $clickRepo      = $this->createMock(AdClickRepository::class);

            $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);
            $service->recordImpression($creativeId, 42, 'sess_no_limit', 'https://example.com');
        });
    }
}

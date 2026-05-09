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

/**
 * Property-based tests for ImpressionService.
 *
 * **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
 * **Validates: Requirements 8.7**
 *
 * Invariant: Whenever impression_count reaches impression_limit after
 * incrementing, updateStatus('exhausted') must be called exactly once.
 * When impression_count is still below impression_limit, updateStatus
 * must NOT be called.
 */
final class ImpressionServicePropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build an AdCreativeDTO where impressionCount == impressionLimit,
     * simulating the state after incrementImpressionCount() has been called.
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
     * For any positive impression_limit, when findById returns a creative
     * whose impression_count equals impression_limit (i.e., the limit has
     * just been reached after incrementing), updateStatus must be called
     * exactly once with 'exhausted'.
     */
    public function testUpdateStatusExhaustedIsCalledWhenImpressionCountReachesLimit(): void
    {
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

            // updateStatus('exhausted') must be called exactly once
            $creativeRepo->expects($this->once())
                ->method('updateStatus')
                ->with($creativeId, 'exhausted');

            $impressionRepo = $this->createMock(AdImpressionRepository::class);
            $clickRepo      = $this->createMock(AdClickRepository::class);

            $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);

            // wp_schedule_single_event is a WordPress function; stub it via WP_Mock
            // or define it as a no-op if not already defined.
            if (!function_exists('wp_schedule_single_event')) {
                // Defined in bootstrap or via WP_Mock; if neither, define inline.
                // This is safe because the function is idempotent in tests.
            }

            $service->recordImpression($creativeId, null, 'sess_abc', 'https://example.com/page');
        });
    }

    /**
     * **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
     * **Validates: Requirements 8.7**
     *
     * For any creative whose impression_count is strictly below impression_limit
     * after incrementing, updateStatus must NOT be called.
     */
    public function testUpdateStatusIsNotCalledWhenImpressionCountIsBelowLimit(): void
    {
        $this->forAll(
            Generators::choose(2, 10000)  // impression_limit >= 2
        )->then(function (int $limit): void {
            $creativeId = 2;
            // count = limit - 1 → still below limit
            $creative = $this->makeActiveCreative($creativeId, $limit - 1, $limit);

            $creativeRepo = $this->createMock(AdCreativeRepository::class);
            $creativeRepo->method('incrementImpressionCount');

            $creativeRepo->expects($this->once())
                ->method('findById')
                ->with($creativeId)
                ->willReturn($creative);

            // updateStatus must NOT be called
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
     * called regardless of the impression_count value.
     */
    public function testUpdateStatusIsNotCalledWhenImpressionLimitIsNull(): void
    {
        $this->forAll(
            Generators::choose(0, 100000)  // any impression_count
        )->then(function (int $count): void {
            $creativeId = 3;

            // Creative with no impression limit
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

            // updateStatus must NOT be called when there is no limit
            $creativeRepo->expects($this->never())
                ->method('updateStatus');

            $impressionRepo = $this->createMock(AdImpressionRepository::class);
            $clickRepo      = $this->createMock(AdClickRepository::class);

            $service = new ImpressionService($impressionRepo, $clickRepo, $creativeRepo);

            $service->recordImpression($creativeId, 42, 'sess_no_limit', 'https://example.com');
        });
    }
}

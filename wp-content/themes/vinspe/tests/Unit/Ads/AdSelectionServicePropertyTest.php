<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Ads;

use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Ads\Models\AdCreativeDTO;
use Vinspe\Modules\Ads\Models\AdPosition;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;
use Vinspe\Modules\Ads\Services\AdSelectionService;
use Vinspe\Support\CacheManager;

/**
 * Property-based tests for AdSelectionService.
 *
 * **Property 18: Selecao de Anuncio por Menor Entrega**
 * **Validates: Requirements 8.4**
 *
 * Invariant: For any non-empty set of active creatives with distinct
 * delivery ratios (impression_count / impression_limit), selectForPosition()
 * must always return the creative with the lowest delivery ratio (i.e., the
 * first element when sorted ascending by ratio).
 */
final class AdSelectionServicePropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build an AdCreativeDTO with the given impression_count and impression_limit.
     * All other fields are set to sensible defaults.
     */
    private function makeCreative(int $id, int $impressionCount, int $impressionLimit): AdCreativeDTO
    {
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
            status:          'active',
            createdAt:       '2024-01-01 00:00:00',
            updatedAt:       '2024-01-01 00:00:00',
        );
    }

    /**
     * Build a CacheManager mock that always bypasses the cache (cache miss),
     * so the service always calls the repository callback.
     */
    private function makeCacheManagerBypassingCache(): CacheManager
    {
        $cache = $this->createMock(CacheManager::class);

        // remember() must invoke the callback and return its result directly
        $cache->method('remember')
            ->willReturnCallback(
                static function (string $key, string $group, int $ttl, callable $callback): mixed {
                    return $callback();
                }
            );

        return $cache;
    }

    // =========================================================================
    // Property 18 — lowest delivery ratio is always selected
    // =========================================================================

    /**
     * **Property 18: Selecao de Anuncio por Menor Entrega**
     * **Validates: Requirements 8.4**
     *
     * For any vector of 2–5 creatives with distinct impression counts (each
     * with the same impression_limit of 1000), the service must return the
     * creative whose impression_count is the smallest (i.e., lowest ratio).
     *
     * The repository mock returns the creatives in the order provided by the
     * generator (unsorted), so the service must perform the selection itself
     * (or rely on the repository ordering). Since AdSelectionService takes
     * the first element of the repository result, we pre-sort the array in
     * the mock to simulate the repository's ORDER BY delivery_ratio ASC.
     */
    public function testSelectForPositionReturnsCreativeWithLowestDeliveryRatio(): void
    {
        // Generate 2–5 distinct impression counts in [0, 999]
        $this->forAll(
            Generators::vector(
                2,
                Generators::choose(0, 999)
            ),
            Generators::vector(
                3,
                Generators::choose(0, 999)
            )
        )->then(function (array $counts2, array $counts3): void {
            // Merge and deduplicate to get 2–5 distinct counts
            $allCounts = array_values(array_unique(array_merge($counts2, $counts3)));

            if (count($allCounts) < 2) {
                // Not enough distinct values; skip this sample
                $this->addToAssertionCount(1);
                return;
            }

            // Limit to at most 5 creatives
            $allCounts = array_slice($allCounts, 0, 5);

            $impressionLimit = 1000;

            // Build creatives with distinct impression counts
            $creatives = [];
            foreach ($allCounts as $index => $count) {
                $creatives[] = $this->makeCreative($index + 1, $count, $impressionLimit);
            }

            // Determine the expected winner: creative with the minimum impression_count
            $expectedId = null;
            $minCount   = PHP_INT_MAX;
            foreach ($creatives as $creative) {
                if ($creative->impressionCount < $minCount) {
                    $minCount   = $creative->impressionCount;
                    $expectedId = $creative->id;
                }
            }

            // Sort creatives by delivery ratio ASC (simulating the repository ORDER BY)
            usort($creatives, static function (AdCreativeDTO $a, AdCreativeDTO $b): int {
                $ratioA = $a->impressionCount / $a->impressionLimit;
                $ratioB = $b->impressionCount / $b->impressionLimit;
                return $ratioA <=> $ratioB;
            });

            // Mock repository to return the sorted list
            $repo = $this->createMock(AdCreativeRepository::class);
            $repo->method('findActiveForPosition')
                ->willReturn($creatives);

            $service = new AdSelectionService($repo, $this->makeCacheManagerBypassingCache());

            $selected = $service->selectForPosition(AdPosition::HomeTop);

            $this->assertNotNull($selected, 'selectForPosition must return a creative when creatives are available');
            $this->assertSame(
                $expectedId,
                $selected->id,
                "Expected creative with id={$expectedId} (impressionCount={$minCount}) to be selected, got id={$selected->id}"
            );
        });
    }

    /**
     * **Property 18: Selecao de Anuncio por Menor Entrega**
     * **Validates: Requirements 8.4, 8.10**
     *
     * When the repository returns an empty array (no active creatives),
     * selectForPosition() must always return null.
     */
    public function testSelectForPositionReturnsNullWhenNoCreativesAvailable(): void
    {
        $this->forAll(
            Generators::elements(...AdPosition::cases())
        )->then(function (AdPosition $position): void {
            $repo = $this->createMock(AdCreativeRepository::class);
            $repo->method('findActiveForPosition')->willReturn([]);

            $service = new AdSelectionService($repo, $this->makeCacheManagerBypassingCache());

            $this->assertNull(
                $service->selectForPosition($position),
                "selectForPosition must return null when no active creatives exist for position {$position->value}"
            );
        });
    }

    /**
     * **Property 18: Selecao de Anuncio por Menor Entrega**
     * **Validates: Requirements 8.4**
     *
     * When there is exactly one active creative, selectForPosition() must
     * always return that creative regardless of its delivery ratio.
     */
    public function testSelectForPositionReturnsSingleCreativeWhenOnlyOneExists(): void
    {
        $this->forAll(
            Generators::choose(0, 10000),  // impressionCount
            Generators::choose(1, 10000)   // impressionLimit (>= 1 to avoid division by zero)
        )->then(function (int $impressionCount, int $impressionLimit): void {
            $creative = $this->makeCreative(42, $impressionCount, $impressionLimit);

            $repo = $this->createMock(AdCreativeRepository::class);
            $repo->method('findActiveForPosition')->willReturn([$creative]);

            $service = new AdSelectionService($repo, $this->makeCacheManagerBypassingCache());

            $selected = $service->selectForPosition(AdPosition::Sidebar);

            $this->assertNotNull($selected);
            $this->assertSame(42, $selected->id);
        });
    }
}

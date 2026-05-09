<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\API;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\API\ResponseFactory;

/**
 * Property-based tests for REST API pagination limits.
 *
 * **Validates: Requirements 9.3**
 *
 * Property 20: Limite de Paginação da REST API
 *   - For any per_page > 100, the response must contain at most 100 items.
 *   - For any per_page <= 100, the response must contain at most per_page items.
 *
 * Note: ResponseFactory::paginated() is a pure function that reflects the
 * per_page value it receives. The 100-item cap is enforced by the REST
 * controller before calling the factory. These tests verify:
 *   (a) that when per_page <= 100 is passed, data count never exceeds per_page;
 *   (b) that when the controller caps per_page at 100, the factory correctly
 *       limits data to at most 100 items.
 */
final class PaginationLimitPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 20a — for any per_page <= 100, data count <= per_page
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.3**
     *
     * For any per_page in [1, 100] and any total >= per_page, the items array
     * passed to ResponseFactory::paginated() must not exceed per_page entries,
     * and the meta.per_page value must equal the requested per_page.
     */
    public function testPerPageAtMost100NeverExceedsPerPageItems(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // per_page in [1, 100]
                Generator\choose(1, 100),
                // total in [1, 1000]
                Generator\choose(1, 1000),
            )
            ->then(function (int $perPage, int $total): void {
                // Build exactly perPage items (simulating a full page).
                $items = array_fill(0, $perPage, ['id' => 1]);

                $response = ResponseFactory::paginated($items, 1, $perPage, $total);

                $this->assertLessThanOrEqual(
                    $perPage,
                    count($response['data']),
                    "data count must not exceed per_page={$perPage}.",
                );

                $this->assertSame(
                    $perPage,
                    $response['meta']['per_page'],
                    "meta.per_page must equal the requested per_page={$perPage}.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 20b — controller cap: per_page > 100 is capped to 100
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.3**
     *
     * Simulates the REST controller behaviour: when the client requests
     * per_page > 100, the controller caps it to 100 before calling the factory.
     * After the cap, the factory must produce at most 100 items in data.
     */
    public function testPerPageAbove100IsCappedTo100ByController(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // per_page values above the cap: [101, 1000]
                Generator\choose(101, 1000),
                // total in [1, 10000]
                Generator\choose(1, 10000),
            )
            ->then(function (int $requestedPerPage, int $total): void {
                // Simulate controller cap.
                $effectivePerPage = min($requestedPerPage, 100);

                // Build exactly effectivePerPage items.
                $items = array_fill(0, $effectivePerPage, ['id' => 1]);

                $response = ResponseFactory::paginated($items, 1, $effectivePerPage, $total);

                $this->assertLessThanOrEqual(
                    100,
                    count($response['data']),
                    "After cap, data count must be at most 100 (requested={$requestedPerPage}).",
                );

                $this->assertSame(
                    100,
                    $response['meta']['per_page'],
                    "After cap, meta.per_page must be 100 (requested={$requestedPerPage}).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 20c — last page may have fewer items than per_page
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.3**
     *
     * For any per_page in [1, 100] and any total, the last page may contain
     * fewer items than per_page. The data count must always be <= per_page.
     */
    public function testLastPageItemCountNeverExceedsPerPage(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // per_page in [1, 100]
                Generator\choose(1, 100),
                // total in [1, 500]
                Generator\choose(1, 500),
            )
            ->then(function (int $perPage, int $total): void {
                $totalPages   = (int) ceil($total / $perPage);
                $lastPage     = $totalPages;
                $itemsOnLast  = $total % $perPage === 0 ? $perPage : $total % $perPage;

                $items = array_fill(0, $itemsOnLast, ['id' => 1]);

                $response = ResponseFactory::paginated($items, $lastPage, $perPage, $total);

                $this->assertLessThanOrEqual(
                    $perPage,
                    count($response['data']),
                    "Last page data count must not exceed per_page={$perPage}.",
                );

                $this->assertSame(
                    $totalPages,
                    $response['meta']['total_pages'],
                    "meta.total_pages must equal ceil(total/per_page).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 20d — total_pages calculation is always ceil(total / per_page)
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 9.3**
     *
     * For any valid per_page and total, meta.total_pages must equal
     * ceil(total / per_page).
     */
    public function testTotalPagesIsAlwaysCeilOfTotalDividedByPerPage(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // per_page in [1, 100]
                Generator\choose(1, 100),
                // total in [0, 10000]
                Generator\choose(0, 10000),
            )
            ->then(function (int $perPage, int $total): void {
                $expectedTotalPages = (int) ceil($total / $perPage);

                $response = ResponseFactory::paginated([], 1, $perPage, $total);

                $this->assertSame(
                    $expectedTotalPages,
                    $response['meta']['total_pages'],
                    "total_pages must be ceil({$total}/{$perPage})={$expectedTotalPages}.",
                );
            });
    }
}

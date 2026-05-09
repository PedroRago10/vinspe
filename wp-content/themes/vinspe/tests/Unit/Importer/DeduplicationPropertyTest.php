<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Importer;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Importer\Repositories\IMVDbMapRepository;
use Vinspe\Modules\Importer\Services\DeduplicationService;

/**
 * Property-based tests for DeduplicationService — Property 4.
 *
 * **Validates: Requirements 2.2**
 *
 * Property 4: Deduplicacao de Importacao IMVDb
 *   - For any imvdb_id already in mv_imvdb_map, isDuplicate() must return true.
 *   - For any imvdb_id NOT in mv_imvdb_map, isDuplicate() must return false.
 */
final class DeduplicationPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 4a — isDuplicate() returns true for any known imvdb_id
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 2.2**
     *
     * For any positive integer imvdb_id that exists in mv_imvdb_map,
     * isDuplicate() must return true regardless of the specific ID value.
     */
    public function testIsDuplicateReturnsTrueForAnyKnownId(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 999999),
            )
            ->then(function (int $imvdbId): void {
                $mapRepo = $this->createMock(IMVDbMapRepository::class);
                $mapRepo
                    ->method('existsByImvdbId')
                    ->with($imvdbId)
                    ->willReturn(true);

                $wpdb = $this->createMock(\wpdb::class);

                $service = new DeduplicationService($mapRepo, $wpdb);

                $this->assertTrue(
                    $service->isDuplicate($imvdbId),
                    "isDuplicate() must return true when existsByImvdbId() returns true for id={$imvdbId}.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 4b — isDuplicate() returns false for any unknown imvdb_id
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 2.2**
     *
     * For any positive integer imvdb_id that does NOT exist in mv_imvdb_map,
     * isDuplicate() must return false regardless of the specific ID value.
     */
    public function testIsDuplicateReturnsFalseForAnyUnknownId(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1, 999999),
            )
            ->then(function (int $imvdbId): void {
                $mapRepo = $this->createMock(IMVDbMapRepository::class);
                $mapRepo
                    ->method('existsByImvdbId')
                    ->with($imvdbId)
                    ->willReturn(false);

                $wpdb = $this->createMock(\wpdb::class);

                $service = new DeduplicationService($mapRepo, $wpdb);

                $this->assertFalse(
                    $service->isDuplicate($imvdbId),
                    "isDuplicate() must return false when existsByImvdbId() returns false for id={$imvdbId}.",
                );
            });
    }
}

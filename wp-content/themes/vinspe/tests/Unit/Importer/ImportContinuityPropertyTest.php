<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Importer;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Contracts\ImportClientInterface;
use Vinspe\Modules\Importer\Models\ImportJob;
use Vinspe\Modules\Importer\Repositories\IMVDbMapRepository;
use Vinspe\Modules\Importer\Repositories\ImportJobRepository;
use Vinspe\Modules\Importer\Repositories\ImportLogRepository;
use Vinspe\Modules\Importer\Services\DeduplicationService;
use Vinspe\Modules\Importer\Services\FieldMapper;
use Vinspe\Modules\Importer\Services\IMVDbClient;
use Vinspe\Modules\Importer\Services\ImportJobService;

/**
 * Property-based tests for ImportJobService — Property 6.
 *
 * **Property 6: Continuidade de Importacao em Caso de Erro Parcial**
 * **Validates: Requirements 2.5**
 *
 * Invariant: For any batch where a subset of items returns HTTP errors
 * (simulated by fetchVideo() returning null), the job must:
 *   1. Complete processing all other items without aborting.
 *   2. Record total_errors equal to the number of failed items.
 *   3. Log each failed item with action='error'.
 */
final class ImportContinuityPropertyTest extends TestCase
{
    use TestTrait;

    // =========================================================================
    // Property 6 — error count equals number of failed items in a batch
    // =========================================================================

    /**
     * **Property 6: Continuidade de Importacao em Caso de Erro Parcial**
     * **Validates: Requirements 2.5**
     *
     * For a batch of (total) items where (failures) of them cause fetchVideo()
     * to return null (simulating HTTP errors), the job totals must record
     * exactly (failures) errors and the remaining (total - failures) items
     * must be processed without aborting.
     */
    public function testErrorCountEqualsNumberOfFailedItemsInBatch(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                // total items in the batch: 2..8
                Generator\choose(2, 8),
                // number of those items that will fail: 1
                Generator\choose(1, 1),
            )
            ->then(function (int $total, int $failures): void {
                // Ensure failures <= total - 1 so at least one item succeeds.
                $failures = min($failures, $total - 1);

                // Build a search-results page: items with sequential IDs.
                $searchResults = [];
                for ($i = 1; $i <= $total; $i++) {
                    $searchResults[] = ['id' => $i];
                }

                // IMVDbClient mock:
                //   - searchVideos() returns the batch on page 1, empty on page 2.
                //   - fetchVideo() returns null for the first $failures IDs.
                $client = $this->createMock(ImportClientInterface::class);
                $client
                    ->method('searchVideos')
                    ->willReturnCallback(
                        static function (string $query, int $page) use ($searchResults): array {
                            return $page === 1 ? $searchResults : [];
                        },
                    );
                $client
                    ->method('fetchVideo')
                    ->willReturnCallback(
                        static function (int $imvdbId) use ($failures): ?array {
                            // First $failures IDs fail (return null).
                            if ($imvdbId <= $failures) {
                                return null;
                            }
                            // Remaining IDs succeed.
                            return [
                                'id'         => $imvdbId,
                                'song_title' => "Song {$imvdbId}",
                                'year'       => 2020,
                            ];
                        },
                    );

                // DeduplicationService: all IDs are new (not duplicates).
                $mapRepo = $this->createMock(IMVDbMapRepository::class);
                $mapRepo->method('existsByImvdbId')->willReturn(false);
                $mapRepo->method('insert')->willReturn(true);

                $wpdb            = $this->createMock(\wpdb::class);
                $wpdb->insert_id = 42;
                $wpdb->prefix    = 'wp_';
                $wpdb->method('insert')->willReturn(1);
                $wpdb->method('query')->willReturn(true);
                $wpdb->method('prepare')->willReturnArgument(0);

                $dedup  = new DeduplicationService($mapRepo, $wpdb);
                $mapper = new FieldMapper();

                // ImportLogRepository: capture all insert() calls.
                $logInsertCalls = [];
                $logRepo        = $this->createMock(ImportLogRepository::class);
                $logRepo
                    ->method('insert')
                    ->willReturnCallback(
                        static function (
                            int $jobId,
                            int $imvdbId,
                            string $action,
                            ?string $detail = null,
                        ) use (&$logInsertCalls): int {
                            $logInsertCalls[] = [
                                'jobId'   => $jobId,
                                'imvdbId' => $imvdbId,
                                'action'  => $action,
                                'detail'  => $detail,
                            ];
                            return 1;
                        },
                    );

                // ImportJobRepository: capture updateTotals() call.
                $capturedTotals = null;
                $jobRepo        = $this->createMock(ImportJobRepository::class);
                $jobRepo
                    ->method('findNextQueued')
                    ->willReturn($this->makeJob());
                $jobRepo
                    ->method('updateStatus')
                    ->willReturn(true);
                $jobRepo
                    ->method('updateTotals')
                    ->willReturnCallback(
                        static function (
                            int $id,
                            int $inserted,
                            int $updated,
                            int $skipped,
                            int $errors,
                        ) use (&$capturedTotals): bool {
                            $capturedTotals = [
                                'inserted' => $inserted,
                                'updated'  => $updated,
                                'skipped'  => $skipped,
                                'errors'   => $errors,
                            ];
                            return true;
                        },
                    );

                $service = new ImportJobService(
                    jobRepo: $jobRepo,
                    logRepo: $logRepo,
                    mapRepo: $mapRepo,
                    client:  $client,
                    dedup:   $dedup,
                    mapper:  $mapper,
                    wpdb:    $wpdb,
                );

                $service->processNextJob();

                // ---- Assertions ----

                // 1. total_errors must equal the number of failed items.
                $this->assertNotNull(
                    $capturedTotals,
                    'updateTotals() must have been called.',
                );

                $this->assertSame(
                    $failures,
                    $capturedTotals['errors'],
                    "total_errors must equal the number of failed items ({$failures}) in a batch of {$total}.",
                );

                // 2. Processing continued: inserted count = total - failures.
                $expectedInserted = $total - $failures;
                $this->assertSame(
                    $expectedInserted,
                    $capturedTotals['inserted'],
                    "total_inserted must equal total - failures = {$expectedInserted}.",
                );

                // 3. ImportLogRepository::insert() was called with action='error'
                //    exactly $failures times.
                $errorLogs = array_filter(
                    $logInsertCalls,
                    static fn(array $call): bool => $call['action'] === 'error',
                );

                $this->assertCount(
                    $failures,
                    $errorLogs,
                    "ImportLogRepository::insert() must be called with action='error' exactly {$failures} time(s).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build a minimal ImportJob DTO for use in tests.
     */
    private function makeJob(): ImportJob
    {
        return new ImportJob(
            id:            1,
            jobType:       'manual',
            status:        'running',
            queryParams:   ['q' => 'test'],
            lastSyncTs:    null,
            totalQueued:   0,
            totalInserted: 0,
            totalUpdated:  0,
            totalSkipped:  0,
            totalErrors:   0,
            startedAt:     null,
            completedAt:   null,
            createdBy:     1,
            createdAt:     '2024-01-01 00:00:00',
        );
    }
}

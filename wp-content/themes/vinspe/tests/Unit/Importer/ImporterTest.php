<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Importer;

use PHPUnit\Framework\TestCase;
use Vinspe\Contracts\ImportClientInterface;
use Vinspe\Modules\Importer\Models\ImportJob;
use Vinspe\Modules\Importer\Repositories\IMVDbMapRepository;
use Vinspe\Modules\Importer\Repositories\ImportJobRepository;
use Vinspe\Modules\Importer\Repositories\ImportLogRepository;
use Vinspe\Modules\Importer\Services\DeduplicationService;
use Vinspe\Modules\Importer\Services\FieldMapper;
use Vinspe\Modules\Importer\Services\ImportJobService;

/**
 * Unit tests for the Importer module.
 *
 * Covers:
 *  - Requirement 2.2: isDuplicate() deduplication via mv_imvdb_map.
 *  - Requirement 2.3: mapSyncableFields() preserves local editorial data.
 *  - Requirement 2.5: error counting in batch with partial failures.
 */
final class ImporterTest extends TestCase
{
    // =========================================================================
    // DeduplicationService — isDuplicate()
    // =========================================================================

    public function testIsDuplicateReturnsTrueForKnownImvdbId(): void
    {
        $mapRepo = $this->createMock(IMVDbMapRepository::class);
        $mapRepo
            ->expects($this->once())
            ->method('existsByImvdbId')
            ->with(12345)
            ->willReturn(true);

        $wpdb    = $this->createMock(\wpdb::class);
        $service = new DeduplicationService($mapRepo, $wpdb);

        $this->assertTrue($service->isDuplicate(12345));
    }

    public function testIsDuplicateReturnsFalseForUnknownImvdbId(): void
    {
        $mapRepo = $this->createMock(IMVDbMapRepository::class);
        $mapRepo
            ->expects($this->once())
            ->method('existsByImvdbId')
            ->with(99999)
            ->willReturn(false);

        $wpdb    = $this->createMock(\wpdb::class);
        $service = new DeduplicationService($mapRepo, $wpdb);

        $this->assertFalse($service->isDuplicate(99999));
    }

    // =========================================================================
    // FieldMapper — mapSyncableFields()
    // =========================================================================

    public function testMapSyncableFieldsPreservesOnlySyncableFields(): void
    {
        $mapper = new FieldMapper();

        $payload = [
            'id'               => 42,
            'song_title'       => 'Thriller',
            'year'             => 1983,
            'slug'             => 'thriller-42',          // non-syncable
            'description_pt_br'=> 'Descricao editorial',  // non-syncable
            'description_en_us'=> 'Editorial description', // non-syncable
            'is_verified'      => 1,                       // non-syncable
            'status'           => 'published',             // non-syncable
            'image'            => [
                'o' => 'https://example.com/original.jpg',
                'l' => 'https://example.com/large.jpg',
            ],
        ];

        $result = $mapper->mapSyncableFields($payload);

        // Non-syncable fields must be absent.
        $this->assertArrayNotHasKey('slug', $result);
        $this->assertArrayNotHasKey('description_pt_br', $result);
        $this->assertArrayNotHasKey('description_en_us', $result);
        $this->assertArrayNotHasKey('is_verified', $result);
        $this->assertArrayNotHasKey('status', $result);

        // Syncable fields must be present.
        $this->assertArrayHasKey('title_pt_br', $result);
        $this->assertArrayHasKey('title_en_us', $result);
        $this->assertArrayHasKey('release_year', $result);
        $this->assertArrayHasKey('thumb_original', $result);
        $this->assertArrayHasKey('thumb_large', $result);

        // Values must match the payload.
        $this->assertSame('Thriller', $result['title_en_us']);
        $this->assertSame(1983, $result['release_year']);
        $this->assertSame('https://example.com/original.jpg', $result['thumb_original']);
    }

    public function testMapSyncableFieldsOmitsNullValuesForMissingKeys(): void
    {
        $mapper = new FieldMapper();

        // Payload with no image and no year.
        $result = $mapper->mapSyncableFields(['song_title' => 'No Year Song']);

        $this->assertArrayNotHasKey('release_year', $result);
        $this->assertArrayNotHasKey('thumb_original', $result);
        $this->assertArrayNotHasKey('thumb_large', $result);
        $this->assertArrayNotHasKey('thumb_banner', $result);
        $this->assertArrayNotHasKey('thumb_thumb', $result);
    }

    // =========================================================================
    // FieldMapper — mapToInternal()
    // =========================================================================

    public function testMapToInternalMapsSongTitleToTitleEnUs(): void
    {
        $mapper = new FieldMapper();

        $payload = [
            'id'         => 7,
            'song_title' => 'Smells Like Teen Spirit',
            'year'       => 1991,
        ];

        $result = $mapper->mapToInternal($payload);

        $this->assertArrayHasKey('title_en_us', $result);
        $this->assertSame('Smells Like Teen Spirit', $result['title_en_us']);
    }

    public function testMapToInternalMapsSongTitleToTitlePtBr(): void
    {
        $mapper = new FieldMapper();

        $payload = [
            'id'         => 8,
            'song_title' => 'Like a Prayer',
            'year'       => 1989,
        ];

        $result = $mapper->mapToInternal($payload);

        $this->assertArrayHasKey('title_pt_br', $result);
        $this->assertSame('Like a Prayer', $result['title_pt_br']);
    }

    public function testMapToInternalIncludesSlugOnInsert(): void
    {
        $mapper = new FieldMapper();

        $payload = [
            'id'         => 99,
            'song_title' => 'Bohemian Rhapsody',
        ];

        $result = $mapper->mapToInternal($payload);

        $this->assertArrayHasKey('slug', $result);
        $this->assertNotEmpty($result['slug']);
    }

    public function testMapToInternalSetsDefaultStatusToDraft(): void
    {
        $mapper = new FieldMapper();

        $result = $mapper->mapToInternal(['id' => 1, 'song_title' => 'Test']);

        $this->assertSame('draft', $result['status']);
    }

    public function testMapToInternalSetsIsVerifiedToZero(): void
    {
        $mapper = new FieldMapper();

        $result = $mapper->mapToInternal(['id' => 1, 'song_title' => 'Test']);

        $this->assertSame(0, $result['is_verified']);
    }

    // =========================================================================
    // ImportJobService — error counting in batch with partial failures
    // =========================================================================

    public function testErrorCountingInBatchWithPartialFailures(): void
    {
        // Batch: 5 items. Items 1 and 2 fail (fetchVideo returns null).
        $total    = 5;
        $failures = 2;

        $searchResults = array_map(
            static fn(int $i): array => ['id' => $i],
            range(1, $total),
        );

        $client = $this->createMock(ImportClientInterface::class);
        $client
            ->method('searchVideos')
            ->willReturnCallback(
                static fn(string $q, int $page): array => $page === 1 ? $searchResults : [],
            );
        $client
            ->method('fetchVideo')
            ->willReturnCallback(
                static function (int $id) use ($failures): ?array {
                    return $id <= $failures
                        ? null
                        : ['id' => $id, 'song_title' => "Song {$id}", 'year' => 2020];
                },
            );

        $mapRepo = $this->createMock(IMVDbMapRepository::class);
        $mapRepo->method('existsByImvdbId')->willReturn(false);
        $mapRepo->method('insert')->willReturn(true);

        $wpdb            = $this->createMock(\wpdb::class);
        $wpdb->insert_id = 10;
        $wpdb->prefix    = 'wp_';
        $wpdb->method('insert')->willReturn(1);
        $wpdb->method('query')->willReturn(true);
        $wpdb->method('prepare')->willReturnArgument(0);

        $dedup  = new DeduplicationService($mapRepo, $wpdb);
        $mapper = new FieldMapper();

        // Capture log inserts.
        $logCalls = [];
        $logRepo  = $this->createMock(ImportLogRepository::class);
        $logRepo
            ->method('insert')
            ->willReturnCallback(
                static function (int $jobId, int $imvdbId, string $action, ?string $detail = null) use (&$logCalls): int {
                    $logCalls[] = ['action' => $action, 'imvdbId' => $imvdbId];
                    return 1;
                },
            );

        // Capture updateTotals.
        $capturedTotals = null;
        $jobRepo        = $this->createMock(ImportJobRepository::class);
        $jobRepo->method('findNextQueued')->willReturn($this->makeJob());
        $jobRepo->method('updateStatus')->willReturn(true);
        $jobRepo
            ->method('updateTotals')
            ->willReturnCallback(
                static function (int $id, int $inserted, int $updated, int $skipped, int $errors) use (&$capturedTotals): bool {
                    $capturedTotals = compact('inserted', 'updated', 'skipped', 'errors');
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

        // total_errors must equal the number of failed items.
        $this->assertNotNull($capturedTotals, 'updateTotals() must have been called.');
        $this->assertSame($failures, $capturedTotals['errors'], "Expected {$failures} errors.");

        // total_inserted must equal total - failures.
        $this->assertSame($total - $failures, $capturedTotals['inserted'], 'Expected 3 inserted.');

        // ImportLogRepository::insert() must have been called with action='error' for each failure.
        $errorLogs = array_filter($logCalls, static fn(array $c): bool => $c['action'] === 'error');
        $this->assertCount($failures, $errorLogs, "Expected {$failures} error log entries.");
    }

    public function testProcessingContinuesAfterPartialFailure(): void
    {
        // Batch: 3 items. Only item 1 fails. Items 2 and 3 must still be processed.
        $searchResults = [['id' => 1], ['id' => 2], ['id' => 3]];

        $client = $this->createMock(ImportClientInterface::class);
        $client->method('searchVideos')
            ->willReturnCallback(static fn(string $q, int $page): array => $page === 1 ? $searchResults : []);
        $client->method('fetchVideo')
            ->willReturnCallback(static function (int $id): ?array {
                return $id === 1
                    ? null
                    : ['id' => $id, 'song_title' => "Song {$id}", 'year' => 2021];
            });

        $mapRepo = $this->createMock(IMVDbMapRepository::class);
        $mapRepo->method('existsByImvdbId')->willReturn(false);
        $mapRepo->method('insert')->willReturn(true);

        $wpdb            = $this->createMock(\wpdb::class);
        $wpdb->insert_id = 20;
        $wpdb->prefix    = 'wp_';
        $wpdb->method('insert')->willReturn(1);
        $wpdb->method('query')->willReturn(true);
        $wpdb->method('prepare')->willReturnArgument(0);

        $dedup  = new DeduplicationService($mapRepo, $wpdb);
        $mapper = new FieldMapper();

        $capturedTotals = null;
        $jobRepo        = $this->createMock(ImportJobRepository::class);
        $jobRepo->method('findNextQueued')->willReturn($this->makeJob());
        $jobRepo->method('updateStatus')->willReturn(true);
        $jobRepo->method('updateTotals')
            ->willReturnCallback(
                static function (int $id, int $inserted, int $updated, int $skipped, int $errors) use (&$capturedTotals): bool {
                    $capturedTotals = compact('inserted', 'updated', 'skipped', 'errors');
                    return true;
                },
            );

        $logRepo = $this->createMock(ImportLogRepository::class);
        $logRepo->method('insert')->willReturn(1);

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

        $this->assertNotNull($capturedTotals);
        // 1 error (item 1 failed), 2 inserted (items 2 and 3 succeeded).
        $this->assertSame(1, $capturedTotals['errors']);
        $this->assertSame(2, $capturedTotals['inserted']);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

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

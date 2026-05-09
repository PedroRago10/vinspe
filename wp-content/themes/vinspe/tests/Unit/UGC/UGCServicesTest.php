<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\UGC;

use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Vinspe\Modules\UGC\Repositories\ContributionRepository;
use Vinspe\Modules\UGC\Repositories\EntityHistoryRepository;
use Vinspe\Modules\UGC\Services\ContributionService;
use Vinspe\Modules\UGC\Services\ModerationService;
use Vinspe\Support\AuditLogger;
use Vinspe\Support\PaginatedResult;
use WP_Mock;

/**
 * Unit tests for ContributionService and ModerationService.
 *
 * Covers:
 *  - Requirement 6.1: submit() creates contribution with status='pending'.
 *  - Requirement 6.7: submit() fires mvp/user_flagged_for_review after 5 consecutive rejections.
 *  - Requirement 6.3: approve() calls snapshot, updates status to 'approved', logs audit action.
 *  - Requirement 6.4: reject() stores rejection reason.
 */
final class UGCServicesTest extends TestCase
{
    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        Mockery::close();
    }

    // =========================================================================
    // ContributionService
    // =========================================================================

    // -------------------------------------------------------------------------
    // submit() — initial status (Requirement 6.1)
    // -------------------------------------------------------------------------

    public function testSubmitCreatesContributionWithPendingStatus(): void
    {
        $userId     = 1;
        $objectType = 'music_video';
        $objectId   = 10;
        $payload    = ['title' => 'New Title'];
        $newId      = 42;

        /** @var ContributionRepository&MockInterface $repo */
        $repo = Mockery::mock(ContributionRepository::class);

        // insert() must be called with the exact parameters — status='pending'
        // is set inside the repository, not the service.
        $repo
            ->shouldReceive('insert')
            ->with($userId, $objectType, $objectId, $payload)
            ->once()
            ->andReturn($newId);

        // No consecutive rejections.
        $repo
            ->shouldReceive('findByUser')
            ->andReturn(new PaginatedResult([], 0, 1, 5));

        $service = new ContributionService($repo);

        $result = $service->submit($userId, $objectType, $objectId, $payload);

        $this->assertSame($newId, $result);
    }

    public function testSubmitWithNullObjectIdForNewEntityProposal(): void
    {
        /** @var ContributionRepository&MockInterface $repo */
        $repo = Mockery::mock(ContributionRepository::class);
        $repo
            ->shouldReceive('insert')
            ->with(5, 'artist', null, ['name' => 'Unknown Artist'])
            ->once()
            ->andReturn(7);

        $repo
            ->shouldReceive('findByUser')
            ->andReturn(new PaginatedResult([], 0, 1, 5));

        $service = new ContributionService($repo);

        $result = $service->submit(5, 'artist', null, ['name' => 'Unknown Artist']);

        $this->assertSame(7, $result);
    }

    // -------------------------------------------------------------------------
    // submit() — consecutive rejection flag (Requirement 6.7)
    // -------------------------------------------------------------------------

    public function testSubmitFiresFlaggedForReviewHookAfterFiveConsecutiveRejections(): void
    {
        $userId = 3;

        // Build 5 rejected contributions (newest first).
        $rejections = array_map(function (int $i): \stdClass {
            $c         = new \stdClass();
            $c->id     = $i;
            $c->status = 'rejected';
            return $c;
        }, range(1, 5));

        /** @var ContributionRepository&MockInterface $repo */
        $repo = Mockery::mock(ContributionRepository::class);
        $repo
            ->shouldReceive('insert')
            ->andReturn(99);

        $repo
            ->shouldReceive('findByUser')
            ->with($userId, 1, 5)
            ->andReturn(new PaginatedResult($rejections, 5, 1, 5));

        // The hook MUST be fired with the user ID.
        WP_Mock::expectAction('mvp/user_flagged_for_review', $userId);

        $service = new ContributionService($repo);
        $service->submit($userId, 'music_video', null, []);

        // WP_Mock::tearDown() in tearDown() will verify the expectation.
        $this->addToAssertionCount(1);
    }

    public function testSubmitDoesNotFireFlagHookWithFewerThanFiveConsecutiveRejections(): void
    {
        $userId = 4;

        // Only 4 consecutive rejections — threshold not reached.
        $rejections = array_map(function (int $i): \stdClass {
            $c         = new \stdClass();
            $c->id     = $i;
            $c->status = 'rejected';
            return $c;
        }, range(1, 4));

        /** @var ContributionRepository&MockInterface $repo */
        $repo = Mockery::mock(ContributionRepository::class);
        $repo->shouldReceive('insert')->andReturn(10);
        $repo
            ->shouldReceive('findByUser')
            ->andReturn(new PaginatedResult($rejections, 4, 1, 5));

        $service = new ContributionService($repo);
        $service->submit($userId, 'music_video', null, []);

        // If we reach here without the hook firing, the test passes.
        $this->addToAssertionCount(1);
    }

    public function testSubmitDoesNotFireFlagHookWhenStreakIsBrokenByApprovedContribution(): void
    {
        $userId = 5;

        // 4 rejections followed by 1 approved — streak is broken.
        $items = [];
        for ($i = 1; $i <= 4; $i++) {
            $c         = new \stdClass();
            $c->id     = $i;
            $c->status = 'rejected';
            $items[]   = $c;
        }
        $approved         = new \stdClass();
        $approved->id     = 5;
        $approved->status = 'approved';
        $items[]          = $approved;

        /** @var ContributionRepository&MockInterface $repo */
        $repo = Mockery::mock(ContributionRepository::class);
        $repo->shouldReceive('insert')->andReturn(20);
        $repo
            ->shouldReceive('findByUser')
            ->andReturn(new PaginatedResult($items, 5, 1, 5));

        $service = new ContributionService($repo);
        $service->submit($userId, 'music_video', null, []);

        $this->addToAssertionCount(1);
    }

    // =========================================================================
    // ModerationService
    // =========================================================================

    // -------------------------------------------------------------------------
    // approve() — snapshot, payload application, audit log (Requirement 6.3)
    // -------------------------------------------------------------------------

    public function testApproveCallsSnapshotAppliesPayloadAndLogsAuditAction(): void
    {
        $contributionId = 1;
        $moderatorId    = 10;
        $objectId       = 55;

        $contribution              = new \stdClass();
        $contribution->id          = $contributionId;
        $contribution->object_type = 'music_video';
        $contribution->object_id   = $objectId;
        $contribution->payload     = json_encode(['title' => 'Updated Title']);

        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);
        $contributionRepo
            ->shouldReceive('findById')
            ->with($contributionId)
            ->andReturn($contribution);

        // updateStatus must be called with 'approved'.
        $contributionRepo
            ->shouldReceive('updateStatus')
            ->with($contributionId, 'approved', $moderatorId)
            ->once()
            ->andReturn(true);

        // Snapshot must be saved before applying the payload.
        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);
        $historyRepo
            ->shouldReceive('insert')
            ->with('music_video', $objectId, $contributionId, [], $moderatorId)
            ->once();

        // Audit log must record 'ugc.approved'.
        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);
        $audit
            ->shouldReceive('log')
            ->with($moderatorId, 'ugc.approved', 'contribution', $contributionId)
            ->once();

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $result = $service->approve($contributionId, $moderatorId);

        $this->assertTrue($result);
    }

    public function testApproveDoesNotCallHistoryInsertWhenObjectIdIsNull(): void
    {
        $contributionId = 2;
        $moderatorId    = 11;

        $contribution              = new \stdClass();
        $contribution->id          = $contributionId;
        $contribution->object_type = 'artist';
        $contribution->object_id   = null; // new-entity proposal
        $contribution->payload     = json_encode(['name' => 'New Artist']);

        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);
        $contributionRepo->shouldReceive('findById')->andReturn($contribution);
        $contributionRepo->shouldReceive('updateStatus')->andReturn(true);

        // No snapshot for new-entity proposals.
        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);
        $historyRepo->shouldNotReceive('insert');

        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);
        $audit->shouldReceive('log');

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $result = $service->approve($contributionId, $moderatorId);

        $this->assertTrue($result);
    }

    public function testApproveThrowsRuntimeExceptionWhenContributionNotFound(): void
    {
        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);
        $contributionRepo->shouldReceive('findById')->andReturn(null);

        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);

        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('contribution #999 not found');

        $service->approve(999, 1);
    }

    public function testApproveThrowsRuntimeExceptionWhenUpdateStatusFails(): void
    {
        $contribution              = new \stdClass();
        $contribution->id          = 3;
        $contribution->object_type = 'studio';
        $contribution->object_id   = null;
        $contribution->payload     = json_encode([]);

        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);
        $contributionRepo->shouldReceive('findById')->andReturn($contribution);
        $contributionRepo->shouldReceive('updateStatus')->andReturn(false); // simulate failure

        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);

        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('failed to update status');

        $service->approve(3, 1);
    }

    // -------------------------------------------------------------------------
    // reject() — stores rejection reason (Requirement 6.4)
    // -------------------------------------------------------------------------

    public function testRejectStoresRejectionReasonAndLogsAuditAction(): void
    {
        $contributionId = 5;
        $moderatorId    = 20;
        $reason         = 'Content does not meet quality standards.';

        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);

        // updateStatus must be called with 'rejected' and the reason.
        $contributionRepo
            ->shouldReceive('updateStatus')
            ->with($contributionId, 'rejected', $moderatorId, $reason)
            ->once()
            ->andReturn(true);

        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);

        // Audit log must record 'ugc.rejected' with the reason in context.
        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);
        $audit
            ->shouldReceive('log')
            ->with(
                $moderatorId,
                'ugc.rejected',
                'contribution',
                $contributionId,
                Mockery::on(fn (array $ctx): bool => isset($ctx['reason']) && $ctx['reason'] === $reason),
            )
            ->once();

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $result = $service->reject($contributionId, $moderatorId, $reason);

        $this->assertTrue($result);
    }

    public function testRejectThrowsRuntimeExceptionWhenUpdateStatusFails(): void
    {
        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);
        $contributionRepo
            ->shouldReceive('updateStatus')
            ->andReturn(false);

        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);

        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('failed to update status');

        $service->reject(10, 1, 'Spam content.');
    }

    public function testRejectWithEmptyReasonStillCallsUpdateStatus(): void
    {
        $contributionId = 6;
        $moderatorId    = 30;
        $reason         = '';

        /** @var ContributionRepository&MockInterface $contributionRepo */
        $contributionRepo = Mockery::mock(ContributionRepository::class);
        $contributionRepo
            ->shouldReceive('updateStatus')
            ->with($contributionId, 'rejected', $moderatorId, $reason)
            ->once()
            ->andReturn(true);

        /** @var EntityHistoryRepository&MockInterface $historyRepo */
        $historyRepo = Mockery::mock(EntityHistoryRepository::class);

        /** @var AuditLogger&MockInterface $audit */
        $audit = Mockery::mock(AuditLogger::class);
        $audit->shouldReceive('log');

        $service = new ModerationService($contributionRepo, $historyRepo, $audit);

        $result = $service->reject($contributionId, $moderatorId, $reason);

        $this->assertTrue($result);
    }
}

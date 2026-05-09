<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\UGC;

use Eris\TestTrait;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\UGC\Repositories\ContributionRepository;
use Vinspe\Modules\UGC\Repositories\EntityHistoryRepository;
use Vinspe\Modules\UGC\Services\ModerationService;
use Vinspe\Support\AuditLogger;
use WP_Mock;

use function Eris\Generator\choose;

/**
 * Property-based tests for ModerationService.
 *
 * **Property 16: Aplicacao de Payload UGC na Aprovacao**
 * **Validates: Requirements 6.3**
 *
 * For any payload P, after approve() is called:
 *  - ContributionRepository::updateStatus() must be called with 'approved'.
 *  - AuditLogger::log() must be called with action 'ugc.approved'.
 *  - EntityHistoryRepository::insert() must be called when object_id is set.
 */
final class ModerationServicePropertyTest extends TestCase
{
    use TestTrait;

    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
        Mockery::close();
    }

    // -------------------------------------------------------------------------
    // Property 16 — Aplicacao de Payload UGC na Aprovacao
    // -------------------------------------------------------------------------

    /**
     * For any contributionId in [1, 1000] and moderatorId in [1, 500],
     * approve() must call updateStatus() with status='approved'.
     *
     * **Property 16: Aplicacao de Payload UGC na Aprovacao**
     * **Validates: Requirements 6.3**
     */
    public function testApproveAlwaysCallsUpdateStatusWithApproved(): void
    {
        $this->forAll(
            choose(1, 1000),  // contributionId
            choose(1, 500),   // moderatorId
        )
        ->then(function (int $contributionId, int $moderatorId): void {
            $contribution              = new \stdClass();
            $contribution->id          = $contributionId;
            $contribution->object_type = 'music_video';
            $contribution->object_id   = null; // no snapshot needed
            $contribution->payload     = json_encode(['title' => 'Test']);

            /** @var ContributionRepository&MockInterface $contributionRepo */
            $contributionRepo = Mockery::mock(ContributionRepository::class);
            $contributionRepo
                ->shouldReceive('findById')
                ->with($contributionId)
                ->andReturn($contribution);

            // The key assertion: updateStatus must be called with 'approved'.
            $contributionRepo
                ->shouldReceive('updateStatus')
                ->with($contributionId, 'approved', $moderatorId)
                ->once()
                ->andReturn(true);

            /** @var EntityHistoryRepository&MockInterface $historyRepo */
            $historyRepo = Mockery::mock(EntityHistoryRepository::class);
            $historyRepo->shouldNotReceive('insert'); // object_id is null

            /** @var AuditLogger&MockInterface $audit */
            $audit = Mockery::mock(AuditLogger::class);
            $audit
                ->shouldReceive('log')
                ->with($moderatorId, 'ugc.approved', 'contribution', $contributionId)
                ->once();

            $service = new ModerationService($contributionRepo, $historyRepo, $audit);

            $result = $service->approve($contributionId, $moderatorId);

            $this->assertTrue($result);
        });
    }

    /**
     * For any contributionId with a non-null object_id, approve() must
     * call EntityHistoryRepository::insert() to snapshot the entity state
     * before applying the payload.
     *
     * **Property 16: Aplicacao de Payload UGC na Aprovacao**
     * **Validates: Requirements 6.3, 6.5**
     */
    public function testApproveCallsHistoryInsertWhenObjectIdIsSet(): void
    {
        $this->forAll(
            choose(1, 1000),  // contributionId
            choose(1, 500),   // moderatorId
            choose(1, 9999),  // objectId
        )
        ->then(function (int $contributionId, int $moderatorId, int $objectId): void {
            $contribution              = new \stdClass();
            $contribution->id          = $contributionId;
            $contribution->object_type = 'artist';
            $contribution->object_id   = $objectId;
            $contribution->payload     = json_encode(['name' => 'New Name']);

            /** @var ContributionRepository&MockInterface $contributionRepo */
            $contributionRepo = Mockery::mock(ContributionRepository::class);
            $contributionRepo
                ->shouldReceive('findById')
                ->with($contributionId)
                ->andReturn($contribution);

            $contributionRepo
                ->shouldReceive('updateStatus')
                ->andReturn(true);

            // History insert MUST be called when object_id is non-null.
            /** @var EntityHistoryRepository&MockInterface $historyRepo */
            $historyRepo = Mockery::mock(EntityHistoryRepository::class);
            $historyRepo
                ->shouldReceive('insert')
                ->with('artist', $objectId, $contributionId, Mockery::type('array'), $moderatorId)
                ->once();

            /** @var AuditLogger&MockInterface $audit */
            $audit = Mockery::mock(AuditLogger::class);
            $audit->shouldReceive('log');

            $service = new ModerationService($contributionRepo, $historyRepo, $audit);

            $result = $service->approve($contributionId, $moderatorId);

            $this->assertTrue($result);
        });
    }

    /**
     * For any contributionId and moderatorId, approve() must write an audit
     * log entry with action='ugc.approved'.
     *
     * **Property 16: Aplicacao de Payload UGC na Aprovacao**
     * **Validates: Requirements 6.3, 12.7**
     */
    public function testApproveAlwaysWritesAuditLogWithCorrectAction(): void
    {
        $this->forAll(
            choose(1, 1000),  // contributionId
            choose(1, 500),   // moderatorId
        )
        ->then(function (int $contributionId, int $moderatorId): void {
            $contribution              = new \stdClass();
            $contribution->id          = $contributionId;
            $contribution->object_type = 'director';
            $contribution->object_id   = null;
            $contribution->payload     = json_encode([]);

            /** @var ContributionRepository&MockInterface $contributionRepo */
            $contributionRepo = Mockery::mock(ContributionRepository::class);
            $contributionRepo->shouldReceive('findById')->andReturn($contribution);
            $contributionRepo->shouldReceive('updateStatus')->andReturn(true);

            /** @var EntityHistoryRepository&MockInterface $historyRepo */
            $historyRepo = Mockery::mock(EntityHistoryRepository::class);

            // Audit log must be called with 'ugc.approved'.
            /** @var AuditLogger&MockInterface $audit */
            $audit = Mockery::mock(AuditLogger::class);
            $audit
                ->shouldReceive('log')
                ->with($moderatorId, 'ugc.approved', 'contribution', $contributionId)
                ->once();

            $service = new ModerationService($contributionRepo, $historyRepo, $audit);

            $result = $service->approve($contributionId, $moderatorId);

            // Mockery verifies ->once() on tearDown; add an explicit assertion
            // so PHPUnit does not mark this test as risky.
            $this->assertTrue($result);
        });
    }

    /**
     * approve() must throw RuntimeException when the contribution is not found,
     * for any contributionId.
     *
     * **Property 16: Aplicacao de Payload UGC na Aprovacao**
     * **Validates: Requirements 6.3**
     */
    public function testApproveThrowsWhenContributionNotFound(): void
    {
        $this->forAll(
            choose(1, 9999),  // contributionId
            choose(1, 500),   // moderatorId
        )
        ->then(function (int $contributionId, int $moderatorId): void {
            /** @var ContributionRepository&MockInterface $contributionRepo */
            $contributionRepo = Mockery::mock(ContributionRepository::class);
            $contributionRepo
                ->shouldReceive('findById')
                ->with($contributionId)
                ->andReturn(null);

            /** @var EntityHistoryRepository&MockInterface $historyRepo */
            $historyRepo = Mockery::mock(EntityHistoryRepository::class);

            /** @var AuditLogger&MockInterface $audit */
            $audit = Mockery::mock(AuditLogger::class);

            $service = new ModerationService($contributionRepo, $historyRepo, $audit);

            $this->expectException(\RuntimeException::class);
            $service->approve($contributionId, $moderatorId);
        });
    }
}

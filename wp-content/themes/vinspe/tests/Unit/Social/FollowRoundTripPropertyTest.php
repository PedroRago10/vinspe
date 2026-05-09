<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Social;

use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Social\Repositories\ActivityRepository;
use Vinspe\Modules\Social\Repositories\FollowRepository;
use Vinspe\Modules\Social\Services\FollowService;
use WP_Mock;

use function Eris\Generator\choose;

/**
 * Property 11: Round-trip de Follow/Unfollow
 *
 * Para qualquer par (follower_id, followed_id):
 *  - Após follow(), o relacionamento deve existir.
 *  - Após follow() → unfollow(), o relacionamento NÃO deve existir.
 *  - O estado após follow→unfollow é igual ao estado inicial (sem relacionamento).
 *
 * **Validates: Requirements 4.1, 4.2**
 */
final class FollowRoundTripPropertyTest extends TestCase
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
    // Property 11a — after follow(), the relationship exists
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.1, 4.2**
     *
     * For any (followerId, followedId), after follow() the repository reports
     * that the relationship exists (existsFollow returns true).
     */
    public function testAfterFollowRelationshipExists(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000),
                choose(1, 1000),
            )
            ->then(function (int $followerId, int $followedId): void {
                $followRepo = $this->createMock(FollowRepository::class);
                $followRepo
                    ->method('insert')
                    ->with($followerId, $followedId)
                    ->willReturn(true);
                // After follow, existsFollow must return true.
                $followRepo
                    ->method('existsFollow')
                    ->with($followerId, $followedId)
                    ->willReturn(true);

                $activityRepo = $this->createMock(ActivityRepository::class);
                $activityRepo->method('insert')->willReturn(1);

                WP_Mock::expectAction('mvp/followed_user', $followerId, $followedId);

                $service = new FollowService($followRepo, $activityRepo);

                $result = $service->follow($followerId, $followedId);

                $this->assertTrue($result, 'follow() must return true when relationship is new');
                $this->assertTrue(
                    $service->isFollowing($followerId, $followedId),
                    'After follow(), the relationship must exist',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 11b — after follow() → unfollow(), the relationship does not exist
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.1, 4.2**
     *
     * For any (followerId, followedId), after follow() followed by unfollow()
     * the relationship must NOT exist — state returns to initial (no relationship).
     */
    public function testFollowThenUnfollowLeavesNoRelationship(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000),
                choose(1, 1000),
            )
            ->then(function (int $followerId, int $followedId): void {
                $followRepo = $this->createMock(FollowRepository::class);
                $followRepo
                    ->method('insert')
                    ->with($followerId, $followedId)
                    ->willReturn(true);
                $followRepo
                    ->method('delete')
                    ->with($followerId, $followedId)
                    ->willReturn(true);
                // After unfollow, existsFollow must return false (initial state restored).
                $followRepo
                    ->method('existsFollow')
                    ->with($followerId, $followedId)
                    ->willReturn(false);

                $activityRepo = $this->createMock(ActivityRepository::class);
                $activityRepo
                    ->expects($this->once())
                    ->method('insert')
                    ->with($followerId, 'followed_user', 'user', $followedId, $followedId)
                    ->willReturn(1);

                WP_Mock::expectAction('mvp/followed_user', $followerId, $followedId);

                $service = new FollowService($followRepo, $activityRepo);

                $followResult   = $service->follow($followerId, $followedId);
                $unfollowResult = $service->unfollow($followerId, $followedId);

                $this->assertTrue($followResult, 'follow() must return true when relationship is new');
                $this->assertTrue($unfollowResult, 'unfollow() must return true when relationship existed');

                // State after follow→unfollow equals initial state: no relationship.
                $this->assertFalse(
                    $service->isFollowing($followerId, $followedId),
                    'After follow→unfollow, the relationship must not exist (initial state restored)',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 11c — follow() on an existing relationship is idempotent
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.1**
     *
     * follow() on an already-existing relationship returns false and does NOT
     * record an activity event or fire the WordPress hook.
     */
    public function testFollowOnExistingRelationshipIsIdempotent(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000),
                choose(1, 1000),
            )
            ->then(function (int $followerId, int $followedId): void {
                $followRepo = $this->createMock(FollowRepository::class);
                $followRepo
                    ->method('insert')
                    ->with($followerId, $followedId)
                    ->willReturn(false); // already exists

                $activityRepo = $this->createMock(ActivityRepository::class);
                $activityRepo->expects($this->never())->method('insert');

                // WordPress hook must NOT fire when insert returns false.
                WP_Mock::userFunction('do_action')->never();

                $service = new FollowService($followRepo, $activityRepo);

                $result = $service->follow($followerId, $followedId);

                $this->assertFalse(
                    $result,
                    'follow() must return false when the relationship already exists',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 11d — unfollow() on a non-existent relationship is idempotent
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.2**
     *
     * unfollow() when no relationship exists returns false without error.
     */
    public function testUnfollowOnNonExistentRelationshipIsIdempotent(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000),
                choose(1, 1000),
            )
            ->then(function (int $followerId, int $followedId): void {
                $followRepo = $this->createMock(FollowRepository::class);
                $followRepo
                    ->method('delete')
                    ->with($followerId, $followedId)
                    ->willReturn(false); // nothing to delete

                $activityRepo = $this->createMock(ActivityRepository::class);

                $service = new FollowService($followRepo, $activityRepo);

                $result = $service->unfollow($followerId, $followedId);

                $this->assertFalse(
                    $result,
                    'unfollow() must return false when the relationship did not exist',
                );
            });
    }
}

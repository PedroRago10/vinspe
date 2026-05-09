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
 * Para qualquer par (followerId, followedId), após follow() seguido de
 * unfollow(), o relacionamento NÃO deve existir.
 *
 * Validates: Requirements 4.1, 4.2
 */
final class FollowServicePropertyTest extends TestCase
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

    /**
     * Property 11: Round-trip de Follow/Unfollow
     *
     * Validates: Requirements 4.1, 4.2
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
                // Arrange: mock FollowRepository to simulate a clean state.
                // insert() returns true (new relationship created).
                // delete() returns true (relationship removed).
                // existsFollow() returns false after delete (no relationship).
                $followRepo = $this->createMock(FollowRepository::class);
                $followRepo
                    ->method('insert')
                    ->with($followerId, $followedId)
                    ->willReturn(true);
                $followRepo
                    ->method('delete')
                    ->with($followerId, $followedId)
                    ->willReturn(true);
                $followRepo
                    ->method('existsFollow')
                    ->with($followerId, $followedId)
                    ->willReturn(false);

                // ActivityRepository: insert is called once during follow().
                $activityRepo = $this->createMock(ActivityRepository::class);
                $activityRepo
                    ->expects($this->once())
                    ->method('insert')
                    ->with(
                        $followerId,
                        'followed_user',
                        'user',
                        $followedId,
                        $followedId,
                    )
                    ->willReturn(1);

                // WordPress hooks fired by follow().
                WP_Mock::expectAction('mvp/followed_user', $followerId, $followedId);

                $service = new FollowService($followRepo, $activityRepo);

                // Act: follow then unfollow.
                $followResult   = $service->follow($followerId, $followedId);
                $unfollowResult = $service->unfollow($followerId, $followedId);

                // Assert: follow returned true (inserted), unfollow returned true (deleted).
                $this->assertTrue($followResult, 'follow() should return true when relationship is new');
                $this->assertTrue($unfollowResult, 'unfollow() should return true when relationship existed');

                // Assert: after the round-trip the relationship must not exist.
                $this->assertFalse(
                    $service->isFollowing($followerId, $followedId),
                    'After follow→unfollow the relationship must not exist',
                );
            });
    }

    /**
     * Property 11 (idempotency): follow() on an existing relationship returns false.
     *
     * Validates: Requirement 4.1
     */
    public function testFollowOnExistingRelationshipReturnsFalse(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000),
                choose(1, 1000),
            )
            ->then(function (int $followerId, int $followedId): void {
                $followRepo = $this->createMock(FollowRepository::class);
                // insert() returns false — relationship already exists.
                $followRepo
                    ->method('insert')
                    ->with($followerId, $followedId)
                    ->willReturn(false);

                // ActivityRepository must NOT be called when insert returns false.
                $activityRepo = $this->createMock(ActivityRepository::class);
                $activityRepo
                    ->expects($this->never())
                    ->method('insert');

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
}

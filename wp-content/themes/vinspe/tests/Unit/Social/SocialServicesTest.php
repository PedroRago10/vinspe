<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Social;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Social\Models\CommentInput;
use Vinspe\Modules\Social\Repositories\ActivityRepository;
use Vinspe\Modules\Social\Repositories\CommentRepository;
use Vinspe\Modules\Social\Repositories\FollowRepository;
use Vinspe\Modules\Social\Repositories\LikeRepository;
use Vinspe\Modules\Social\Services\CommentService;
use Vinspe\Modules\Social\Services\FollowService;
use Vinspe\Modules\Social\Services\LikeService;
use Vinspe\Support\ValidationException;
use WP_Mock;

/**
 * Unit tests for LikeService, CommentService and FollowService.
 *
 * Requirements: 4.1, 4.2, 4.6, 4.7, 4.8, 4.9, 4.10, 13.7
 */
final class SocialServicesTest extends TestCase
{
    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
    }

    // =========================================================================
    // LikeService
    // =========================================================================

    /**
     * like() increments like_count when a new like is inserted.
     *
     * Requirements: 4.6, 4.8
     */
    public function testLikeIncrementsLikeCount(): void
    {
        $likeRepo = $this->createMock(LikeRepository::class);
        $likeRepo->method('insert')->willReturn(true);

        $wpdb         = $this->createMock(\wpdb::class);
        $wpdb->prefix = 'wp_';
        $wpdb->method('prepare')->willReturnCallback(
            fn(string $sql, ...$args) => vsprintf(
                str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql),
                $args,
            )
        );

        // Expect exactly one UPDATE with like_count + 1.
        $wpdb->expects($this->once())
            ->method('query')
            ->with($this->stringContains('like_count + 1'))
            ->willReturn(1);

        $service = new LikeService($likeRepo, $wpdb);
        $result  = $service->like(1, 'music_video', 42);

        $this->assertTrue($result);
    }

    /**
     * unlike() decrements like_count using GREATEST guard when a like is removed.
     *
     * Requirements: 4.7, 4.8
     */
    public function testUnlikeDecrementsLikeCountWithGreatestGuard(): void
    {
        $likeRepo = $this->createMock(LikeRepository::class);
        $likeRepo->method('delete')->willReturn(true);

        $wpdb         = $this->createMock(\wpdb::class);
        $wpdb->prefix = 'wp_';
        $wpdb->method('prepare')->willReturnCallback(
            fn(string $sql, ...$args) => vsprintf(
                str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql),
                $args,
            )
        );

        // Expect exactly one UPDATE with GREATEST(like_count - 1, 0).
        $wpdb->expects($this->once())
            ->method('query')
            ->with($this->stringContains('GREATEST'))
            ->willReturn(1);

        $service = new LikeService($likeRepo, $wpdb);
        $result  = $service->unlike(1, 'music_video', 42);

        $this->assertTrue($result);
    }

    /**
     * like() returns false and does NOT increment when the like already exists.
     *
     * Requirement: 4.6
     */
    public function testLikeReturnsFalseAndDoesNotIncrementOnDuplicate(): void
    {
        $likeRepo = $this->createMock(LikeRepository::class);
        $likeRepo->method('insert')->willReturn(false); // duplicate

        $wpdb         = $this->createMock(\wpdb::class);
        $wpdb->prefix = 'wp_';
        $wpdb->expects($this->never())->method('query');

        $service = new LikeService($likeRepo, $wpdb);
        $result  = $service->like(1, 'music_video', 42);

        $this->assertFalse($result);
    }

    /**
     * unlike() returns false and does NOT decrement when the like does not exist.
     *
     * Requirement: 4.7
     */
    public function testUnlikeReturnsFalseAndDoesNotDecrementWhenLikeAbsent(): void
    {
        $likeRepo = $this->createMock(LikeRepository::class);
        $likeRepo->method('delete')->willReturn(false); // nothing to delete

        $wpdb         = $this->createMock(\wpdb::class);
        $wpdb->prefix = 'wp_';
        $wpdb->expects($this->never())->method('query');

        $service = new LikeService($likeRepo, $wpdb);
        $result  = $service->unlike(1, 'music_video', 42);

        $this->assertFalse($result);
    }

    // =========================================================================
    // CommentService
    // =========================================================================

    /**
     * post() at depth 1 (root comment, no parentId) succeeds.
     *
     * Requirement: 4.9
     */
    public function testPostRootCommentSucceeds(): void
    {
        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo->expects($this->never())->method('findById');
        $commentRepo->method('insert')->willReturn(99);

        $service = new CommentService($commentRepo);

        $input  = new CommentInput('music_video', 10, 'Great video!', null);
        $result = $service->post($input, 5);

        $this->assertSame(99, $result);
    }

    /**
     * post() at depth 2 (reply to a root comment) succeeds.
     *
     * Requirement: 4.10
     */
    public function testPostReplyToRootCommentSucceeds(): void
    {
        $rootComment            = new \stdClass();
        $rootComment->id        = 10;
        $rootComment->parent_id = null; // root comment

        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo->method('findById')->with(10)->willReturn($rootComment);
        $commentRepo->method('insert')->willReturn(100);

        $service = new CommentService($commentRepo);

        $input  = new CommentInput('music_video', 5, 'Nice reply!', 10);
        $result = $service->post($input, 7);

        $this->assertSame(100, $result);
    }

    /**
     * post() at depth 3 (reply to a reply) throws ValidationException.
     *
     * Requirement: 4.10
     */
    public function testPostReplyToReplyThrowsValidationException(): void
    {
        $replyComment            = new \stdClass();
        $replyComment->id        = 20;
        $replyComment->parent_id = 10; // already has a parent → depth 2

        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo->method('findById')->with(20)->willReturn($replyComment);
        $commentRepo->expects($this->never())->method('insert');

        $service = new CommentService($commentRepo);

        $input = new CommentInput('music_video', 5, 'Too deep!', 20);

        $this->expectException(ValidationException::class);

        $service->post($input, 7);
    }

    /**
     * ValidationException for depth-3 comment identifies the 'parent_id' field.
     *
     * Requirement: 4.10
     */
    public function testDepthValidationExceptionIdentifiesParentIdField(): void
    {
        $replyComment            = new \stdClass();
        $replyComment->id        = 20;
        $replyComment->parent_id = 10;

        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo->method('findById')->with(20)->willReturn($replyComment);

        $service = new CommentService($commentRepo);
        $input   = new CommentInput('music_video', 5, 'Too deep!', 20);

        try {
            $service->post($input, 7);
            $this->fail('Expected ValidationException was not thrown');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('parent_id'));
        }
    }

    /**
     * post() throws RuntimeException when the parent comment does not exist.
     *
     * Requirement: 4.10
     */
    public function testPostThrowsRuntimeExceptionWhenParentNotFound(): void
    {
        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo->method('findById')->with(999)->willReturn(null);

        $service = new CommentService($commentRepo);
        $input   = new CommentInput('music_video', 5, 'Orphan reply', 999);

        $this->expectException(\RuntimeException::class);

        $service->post($input, 7);
    }

    /**
     * markAsSpam() fires the mvp/comment_spam WordPress action.
     *
     * Requirement: 4.11
     */
    public function testMarkAsSpamFiresWordPressAction(): void
    {
        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo->method('updateStatus')->with(55, 'spam')->willReturn(true);

        WP_Mock::expectAction('mvp/comment_spam', 55);

        $service = new CommentService($commentRepo);
        $result  = $service->markAsSpam(55);

        $this->assertTrue($result);
    }

    /**
     * delete() soft-deletes a comment by setting its status to 'hidden'.
     *
     * Requirement: 4.9
     */
    public function testDeleteSetsStatusToHidden(): void
    {
        $commentRepo = $this->createMock(CommentRepository::class);
        $commentRepo
            ->expects($this->once())
            ->method('updateStatus')
            ->with(33, 'hidden')
            ->willReturn(true);

        $service = new CommentService($commentRepo);
        $result  = $service->delete(33, 1);

        $this->assertTrue($result);
    }

    // =========================================================================
    // FollowService
    // =========================================================================

    /**
     * follow() inserts the relationship and records an activity event.
     *
     * Requirement: 4.1
     */
    public function testFollowInsertsRelationshipAndRecordsActivity(): void
    {
        $followRepo = $this->createMock(FollowRepository::class);
        $followRepo
            ->expects($this->once())
            ->method('insert')
            ->with(1, 2)
            ->willReturn(true);

        $activityRepo = $this->createMock(ActivityRepository::class);
        $activityRepo
            ->expects($this->once())
            ->method('insert')
            ->with(1, 'followed_user', 'user', 2, 2)
            ->willReturn(10);

        WP_Mock::expectAction('mvp/followed_user', 1, 2);

        $service = new FollowService($followRepo, $activityRepo);
        $result  = $service->follow(1, 2);

        $this->assertTrue($result);
    }

    /**
     * follow() returns false and does NOT record activity when already following.
     *
     * Requirement: 4.1
     */
    public function testFollowReturnsFalseWhenAlreadyFollowing(): void
    {
        $followRepo = $this->createMock(FollowRepository::class);
        $followRepo->method('insert')->willReturn(false);

        $activityRepo = $this->createMock(ActivityRepository::class);
        $activityRepo->expects($this->never())->method('insert');

        $service = new FollowService($followRepo, $activityRepo);
        $result  = $service->follow(1, 2);

        $this->assertFalse($result);
    }

    /**
     * unfollow() removes the relationship.
     *
     * Requirement: 4.2
     */
    public function testUnfollowRemovesRelationship(): void
    {
        $followRepo = $this->createMock(FollowRepository::class);
        $followRepo
            ->expects($this->once())
            ->method('delete')
            ->with(1, 2)
            ->willReturn(true);

        $activityRepo = $this->createMock(ActivityRepository::class);

        $service = new FollowService($followRepo, $activityRepo);
        $result  = $service->unfollow(1, 2);

        $this->assertTrue($result);
    }

    /**
     * unfollow() returns false when the relationship did not exist.
     *
     * Requirement: 4.2
     */
    public function testUnfollowReturnsFalseWhenRelationshipAbsent(): void
    {
        $followRepo = $this->createMock(FollowRepository::class);
        $followRepo->method('delete')->willReturn(false);

        $activityRepo = $this->createMock(ActivityRepository::class);

        $service = new FollowService($followRepo, $activityRepo);
        $result  = $service->unfollow(1, 2);

        $this->assertFalse($result);
    }

    /**
     * isFollowing() delegates to FollowRepository::existsFollow().
     */
    public function testIsFollowingDelegatesToRepository(): void
    {
        $followRepo = $this->createMock(FollowRepository::class);
        $followRepo
            ->expects($this->once())
            ->method('existsFollow')
            ->with(3, 7)
            ->willReturn(true);

        $activityRepo = $this->createMock(ActivityRepository::class);

        $service = new FollowService($followRepo, $activityRepo);

        $this->assertTrue($service->isFollowing(3, 7));
    }
}

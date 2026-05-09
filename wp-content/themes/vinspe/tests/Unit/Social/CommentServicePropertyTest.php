<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Social;

use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Social\Models\CommentInput;
use Vinspe\Modules\Social\Repositories\CommentRepository;
use Vinspe\Modules\Social\Services\CommentService;
use Vinspe\Support\ValidationException;
use WP_Mock;

use function Eris\Generator\choose;
use function Eris\Generator\elements;

/**
 * Property 13: Restrição de Profundidade de Comentários
 *
 * Para qualquer comentário cujo parentId aponta para um comentário que já
 * possui um parent_id (profundidade 2), post() deve lançar ValidationException.
 *
 * Validates: Requirement 4.10
 */
final class CommentServicePropertyTest extends TestCase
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
     * Property 13: Replying to a depth-2 comment must throw ValidationException.
     *
     * Validates: Requirement 4.10
     */
    public function testReplyToDepth2CommentThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000), // userId
                choose(1, 1000), // parentId (the depth-2 comment)
                choose(1, 1000), // grandParentId (the depth-1 comment)
                choose(1, 500),  // objectId
                elements('music_video', 'review'),
            )
            ->then(function (
                int $userId,
                int $parentId,
                int $grandParentId,
                int $objectId,
                string $objectType,
            ): void {
                // The parent comment already has a parent_id (it is at depth 2).
                // Replying to it would create depth 3, which must be rejected.
                $parentComment           = new \stdClass();
                $parentComment->id       = $parentId;
                $parentComment->parent_id = $grandParentId; // non-null → depth 2

                $commentRepo = $this->createMock(CommentRepository::class);
                $commentRepo
                    ->method('findById')
                    ->with($parentId)
                    ->willReturn($parentComment);

                // insert() must never be called when depth validation fails.
                $commentRepo
                    ->expects($this->never())
                    ->method('insert');

                $service = new CommentService($commentRepo);

                $input = new CommentInput(
                    objectType: $objectType,
                    objectId:   $objectId,
                    text:       'This reply would exceed depth 2.',
                    parentId:   $parentId,
                );

                $this->expectException(ValidationException::class);

                $service->post($input, $userId);
            });
    }

    /**
     * Property 13 (inverse): Replying to a root comment (depth 1) must succeed.
     *
     * Validates: Requirement 4.10
     */
    public function testReplyToRootCommentSucceeds(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000), // userId
                choose(1, 1000), // parentId (root comment — no parent)
                choose(1, 500),  // objectId
                elements('music_video', 'review'),
            )
            ->then(function (
                int $userId,
                int $parentId,
                int $objectId,
                string $objectType,
            ): void {
                // The parent comment is a root comment (parent_id IS NULL).
                $parentComment            = new \stdClass();
                $parentComment->id        = $parentId;
                $parentComment->parent_id = null; // root → depth 1

                $newCommentId = $parentId + 1000;

                $commentRepo = $this->createMock(CommentRepository::class);
                $commentRepo
                    ->method('findById')
                    ->with($parentId)
                    ->willReturn($parentComment);
                $commentRepo
                    ->method('insert')
                    ->willReturn($newCommentId);

                $service = new CommentService($commentRepo);

                $input = new CommentInput(
                    objectType: $objectType,
                    objectId:   $objectId,
                    text:       'Valid reply at depth 2.',
                    parentId:   $parentId,
                );

                $result = $service->post($input, $userId);

                $this->assertSame(
                    $newCommentId,
                    $result,
                    'post() must return the new comment ID when depth is valid',
                );
            });
    }

    /**
     * Property 13: ValidationException must identify the 'parent_id' field.
     *
     * Validates: Requirement 4.10
     */
    public function testValidationExceptionIdentifiesParentIdField(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000), // userId
                choose(1, 1000), // parentId
                choose(1, 1000), // grandParentId
                choose(1, 500),  // objectId
            )
            ->then(function (
                int $userId,
                int $parentId,
                int $grandParentId,
                int $objectId,
            ): void {
                $parentComment            = new \stdClass();
                $parentComment->id        = $parentId;
                $parentComment->parent_id = $grandParentId;

                $commentRepo = $this->createMock(CommentRepository::class);
                $commentRepo
                    ->method('findById')
                    ->with($parentId)
                    ->willReturn($parentComment);

                $service = new CommentService($commentRepo);

                $input = new CommentInput(
                    objectType: 'music_video',
                    objectId:   $objectId,
                    text:       'Exceeds max depth.',
                    parentId:   $parentId,
                );

                try {
                    $service->post($input, $userId);
                    $this->fail('Expected ValidationException was not thrown');
                } catch (ValidationException $e) {
                    $this->assertTrue(
                        $e->hasError('parent_id'),
                        "ValidationException must identify the 'parent_id' field",
                    );
                }
            });
    }
}

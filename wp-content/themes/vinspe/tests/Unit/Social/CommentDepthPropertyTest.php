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
 * Para qualquer comentário C que já possui um parent_id (profundidade=1),
 * tentar criar um comentário com parent_id=C.id deve ser rejeitado.
 * Nenhum comentário com profundidade > 2 deve existir.
 *
 * **Validates: Requirements 4.10**
 */
final class CommentDepthPropertyTest extends TestCase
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
    // Property 13a — replying to a depth-2 comment must throw ValidationException
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.10**
     *
     * For any comment C that already has a parent_id (depth=1), attempting to
     * create a comment with parent_id=C.id must be rejected with a
     * ValidationException. No comment with depth > 2 should exist.
     */
    public function testReplyToDepth2CommentThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000), // userId
                choose(1, 1000), // parentId — the depth-2 comment
                choose(1, 1000), // grandParentId — the depth-1 comment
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
                // The parent comment already has a parent_id → it is at depth 2.
                // Replying to it would create depth 3, which must be rejected.
                $parentComment            = new \stdClass();
                $parentComment->id        = $parentId;
                $parentComment->parent_id = $grandParentId; // non-null → depth 2

                $commentRepo = $this->createMock(CommentRepository::class);
                $commentRepo
                    ->method('findById')
                    ->with($parentId)
                    ->willReturn($parentComment);

                // insert() must NEVER be called when depth validation fails.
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

    // -------------------------------------------------------------------------
    // Property 13b — ValidationException must identify the 'parent_id' field
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.10**
     *
     * When depth validation fails, the thrown ValidationException must
     * identify the 'parent_id' field so the API can return a precise error.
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

    // -------------------------------------------------------------------------
    // Property 13c — replying to a root comment (depth 1) must succeed
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.10**
     *
     * For any root comment (parent_id IS NULL), creating a reply is valid
     * (depth 2 is the maximum allowed). post() must return the new comment ID.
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
                // Root comment: parent_id IS NULL → depth 1.
                $rootComment            = new \stdClass();
                $rootComment->id        = $parentId;
                $rootComment->parent_id = null;

                $newCommentId = $parentId + 1000;

                $commentRepo = $this->createMock(CommentRepository::class);
                $commentRepo
                    ->method('findById')
                    ->with($parentId)
                    ->willReturn($rootComment);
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
                    'post() must return the new comment ID when depth is valid (depth 2)',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 13d — root comment (no parentId) always succeeds
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.10**
     *
     * A root comment (parentId = null) never triggers depth validation and
     * must always succeed regardless of the object type or object ID.
     */
    public function testRootCommentAlwaysSucceeds(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000), // userId
                choose(1, 500),  // objectId
                elements('music_video', 'review'),
            )
            ->then(function (int $userId, int $objectId, string $objectType): void {
                $newCommentId = $objectId + 500;

                $commentRepo = $this->createMock(CommentRepository::class);
                // findById must never be called for root comments.
                $commentRepo->expects($this->never())->method('findById');
                $commentRepo->method('insert')->willReturn($newCommentId);

                $service = new CommentService($commentRepo);

                $input = new CommentInput(
                    objectType: $objectType,
                    objectId:   $objectId,
                    text:       'Root comment — always valid.',
                    parentId:   null,
                );

                $result = $service->post($input, $userId);

                $this->assertSame(
                    $newCommentId,
                    $result,
                    'Root comment (no parentId) must always succeed',
                );
            });
    }
}

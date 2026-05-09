<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Social;

use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Social\Repositories\LikeRepository;
use Vinspe\Modules\Social\Services\LikeService;
use WP_Mock;

use function Eris\Generator\choose;
use function Eris\Generator\elements;
use function Eris\Generator\vector;

/**
 * Property 12: Invariante de Contagem Desnormalizada de Likes
 *
 * Para qualquer sequência de operações like/unlike, o número de chamadas a
 * incrementLikeCount deve ser igual ao número de likes bem-sucedidos (inserções
 * reais), e decrementLikeCount deve ser chamado exatamente uma vez por unlike
 * bem-sucedido.
 *
 * Validates: Requirements 4.6, 4.7, 4.8
 */
final class LikeServicePropertyTest extends TestCase
{
    use TestTrait;

    private const OBJECT_TYPES = ['music_video', 'review', 'playlist'];

    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
    }

    /**
     * Property 12: incrementLikeCount is called exactly once per successful like.
     *
     * Validates: Requirements 4.6, 4.8
     */
    public function testIncrementLikeCountCalledOncePerSuccessfulLike(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                vector(5, choose(1, 1000)),   // userIds
                elements(...self::OBJECT_TYPES),
                choose(1, 500),               // objectId
            )
            ->then(function (array $userIds, string $objectType, int $objectId): void {
                // Track which users have already liked (simulates INSERT IGNORE).
                $liked = [];

                $likeRepo = $this->createMock(LikeRepository::class);
                $likeRepo
                    ->method('insert')
                    ->willReturnCallback(
                        function (int $userId, string $type, int $id) use (&$liked): bool {
                            $key = "{$userId}:{$type}:{$id}";
                            if (isset($liked[$key])) {
                                return false; // duplicate — INSERT IGNORE
                            }
                            $liked[$key] = true;
                            return true;
                        }
                    );

                // Count how many UPDATE queries are executed (increment calls).
                $incrementCount = 0;

                $wpdb = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb
                    ->method('prepare')
                    ->willReturnCallback(
                        function (string $sql, ...$args): string {
                            return vsprintf(str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql), $args);
                        }
                    );
                $wpdb
                    ->method('query')
                    ->willReturnCallback(
                        function (string $sql) use (&$incrementCount): int {
                            if (str_contains($sql, 'like_count + 1')) {
                                $incrementCount++;
                            }
                            return 1;
                        }
                    );

                $service = new LikeService($likeRepo, $wpdb);

                // Act: each user likes the same object.
                $successfulLikes = 0;
                foreach ($userIds as $userId) {
                    $result = $service->like($userId, $objectType, $objectId);
                    if ($result) {
                        $successfulLikes++;
                    }
                }

                // Assert: incrementLikeCount called exactly once per successful like.
                $this->assertSame(
                    $successfulLikes,
                    $incrementCount,
                    'incrementLikeCount must be called exactly once per successful like insertion',
                );
            });
    }

    /**
     * Property 12: decrementLikeCount is called exactly once per successful unlike.
     *
     * Validates: Requirements 4.7, 4.8
     */
    public function testDecrementLikeCountCalledOncePerSuccessfulUnlike(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                vector(5, choose(1, 1000)),   // userIds
                elements(...self::OBJECT_TYPES),
                choose(1, 500),               // objectId
            )
            ->then(function (array $userIds, string $objectType, int $objectId): void {
                // Track which users have an active like.
                $liked = [];
                foreach ($userIds as $userId) {
                    $liked["{$userId}:{$objectType}:{$objectId}"] = true;
                }

                $likeRepo = $this->createMock(LikeRepository::class);
                $likeRepo
                    ->method('delete')
                    ->willReturnCallback(
                        function (int $userId, string $type, int $id) use (&$liked): bool {
                            $key = "{$userId}:{$type}:{$id}";
                            if (!isset($liked[$key])) {
                                return false; // nothing to delete
                            }
                            unset($liked[$key]);
                            return true;
                        }
                    );

                $decrementCount = 0;

                $wpdb = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb
                    ->method('prepare')
                    ->willReturnCallback(
                        function (string $sql, ...$args): string {
                            return vsprintf(str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql), $args);
                        }
                    );
                $wpdb
                    ->method('query')
                    ->willReturnCallback(
                        function (string $sql) use (&$decrementCount): int {
                            if (str_contains($sql, 'GREATEST')) {
                                $decrementCount++;
                            }
                            return 1;
                        }
                    );

                $service = new LikeService($likeRepo, $wpdb);

                // Act: each user unlikes the object.
                $successfulUnlikes = 0;
                foreach ($userIds as $userId) {
                    $result = $service->unlike($userId, $objectType, $objectId);
                    if ($result) {
                        $successfulUnlikes++;
                    }
                }

                // Assert: decrementLikeCount called exactly once per successful unlike.
                $this->assertSame(
                    $successfulUnlikes,
                    $decrementCount,
                    'decrementLikeCount must be called exactly once per successful unlike deletion',
                );
            });
    }

    /**
     * Property 12: duplicate likes are silently discarded (INSERT IGNORE semantics).
     *
     * Validates: Requirement 4.6
     */
    public function testDuplicateLikeDoesNotIncrementCount(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                choose(1, 1000),
                elements(...self::OBJECT_TYPES),
                choose(1, 500),
            )
            ->then(function (int $userId, string $objectType, int $objectId): void {
                $likeRepo = $this->createMock(LikeRepository::class);
                // First call inserts, second call is a duplicate.
                $likeRepo
                    ->method('insert')
                    ->willReturnOnConsecutiveCalls(true, false);

                $incrementCount = 0;

                $wpdb = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb
                    ->method('prepare')
                    ->willReturnCallback(
                        function (string $sql, ...$args): string {
                            return vsprintf(str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql), $args);
                        }
                    );
                $wpdb
                    ->method('query')
                    ->willReturnCallback(
                        function (string $sql) use (&$incrementCount): int {
                            if (str_contains($sql, 'like_count + 1')) {
                                $incrementCount++;
                            }
                            return 1;
                        }
                    );

                $service = new LikeService($likeRepo, $wpdb);

                $first  = $service->like($userId, $objectType, $objectId);
                $second = $service->like($userId, $objectType, $objectId);

                $this->assertTrue($first, 'First like must succeed');
                $this->assertFalse($second, 'Duplicate like must return false');
                $this->assertSame(1, $incrementCount, 'Increment must only happen once for a duplicate like');
            });
    }
}

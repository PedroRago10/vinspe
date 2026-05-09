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
 * Para qualquer objeto, após qualquer sequência de operações like/unlike,
 * like_count deve ser igual a COUNT(*) em mv_likes para aquele
 * (object_type, object_id).
 *
 * Concretamente: o número de chamadas a incrementLikeCount deve ser igual ao
 * número de likes bem-sucedidos (inserções reais), e decrementLikeCount deve
 * ser chamado exatamente uma vez por unlike bem-sucedido.
 *
 * **Validates: Requirements 4.6, 4.7, 4.8**
 */
final class LikeCountInvariantPropertyTest extends TestCase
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

    // -------------------------------------------------------------------------
    // Property 12a — like_count increments exactly once per successful like
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.6, 4.8**
     *
     * For any sequence of like() calls, the denormalized like_count increment
     * (UPDATE … like_count + 1) must be called exactly once per successful
     * insertion (INSERT IGNORE semantics: duplicates are silently discarded).
     */
    public function testLikeCountIncrementMatchesSuccessfulInsertions(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                vector(5, choose(1, 1000)),    // userIds
                elements(...self::OBJECT_TYPES),
                choose(1, 500),                // objectId
            )
            ->then(function (array $userIds, string $objectType, int $objectId): void {
                // Simulate INSERT IGNORE: first like per user succeeds, duplicates fail.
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

                $incrementCount = 0;

                $wpdb         = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb->method('prepare')->willReturnCallback(
                    fn(string $sql, ...$args) => vsprintf(
                        str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql),
                        $args,
                    )
                );
                $wpdb->method('query')->willReturnCallback(
                    function (string $sql) use (&$incrementCount): int {
                        if (str_contains($sql, 'like_count + 1')) {
                            $incrementCount++;
                        }
                        return 1;
                    }
                );

                $service = new LikeService($likeRepo, $wpdb);

                $successfulLikes = 0;
                foreach ($userIds as $userId) {
                    if ($service->like($userId, $objectType, $objectId)) {
                        $successfulLikes++;
                    }
                }

                // Invariant: increment count == number of successful insertions.
                $this->assertSame(
                    $successfulLikes,
                    $incrementCount,
                    'like_count must be incremented exactly once per successful like insertion',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 12b — like_count decrements exactly once per successful unlike
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.7, 4.8**
     *
     * For any sequence of unlike() calls, the denormalized like_count decrement
     * (UPDATE … GREATEST(like_count - 1, 0)) must be called exactly once per
     * successful deletion.
     */
    public function testLikeCountDecrementMatchesSuccessfulDeletions(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                vector(5, choose(1, 1000)),    // userIds
                elements(...self::OBJECT_TYPES),
                choose(1, 500),                // objectId
            )
            ->then(function (array $userIds, string $objectType, int $objectId): void {
                // Pre-populate: all users have an active like.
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
                                return false;
                            }
                            unset($liked[$key]);
                            return true;
                        }
                    );

                $decrementCount = 0;

                $wpdb         = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb->method('prepare')->willReturnCallback(
                    fn(string $sql, ...$args) => vsprintf(
                        str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql),
                        $args,
                    )
                );
                $wpdb->method('query')->willReturnCallback(
                    function (string $sql) use (&$decrementCount): int {
                        if (str_contains($sql, 'GREATEST')) {
                            $decrementCount++;
                        }
                        return 1;
                    }
                );

                $service = new LikeService($likeRepo, $wpdb);

                $successfulUnlikes = 0;
                foreach ($userIds as $userId) {
                    if ($service->unlike($userId, $objectType, $objectId)) {
                        $successfulUnlikes++;
                    }
                }

                // Invariant: decrement count == number of successful deletions.
                $this->assertSame(
                    $successfulUnlikes,
                    $decrementCount,
                    'like_count must be decremented exactly once per successful unlike deletion',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 12c — net like_count after mixed like/unlike sequence is correct
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.6, 4.7, 4.8**
     *
     * For any mixed sequence of like/unlike operations, the net change to
     * like_count (increments minus decrements) must equal the number of users
     * who end up having an active like on the object.
     */
    public function testNetLikeCountAfterMixedSequenceIsCorrect(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                vector(6, choose(1, 500)),     // userIds (may contain duplicates)
                elements(...self::OBJECT_TYPES),
                choose(1, 500),                // objectId
            )
            ->then(function (array $userIds, string $objectType, int $objectId): void {
                $liked = [];

                $likeRepo = $this->createMock(LikeRepository::class);
                $likeRepo->method('insert')->willReturnCallback(
                    function (int $userId, string $type, int $id) use (&$liked): bool {
                        $key = "{$userId}:{$type}:{$id}";
                        if (isset($liked[$key])) {
                            return false;
                        }
                        $liked[$key] = true;
                        return true;
                    }
                );
                $likeRepo->method('delete')->willReturnCallback(
                    function (int $userId, string $type, int $id) use (&$liked): bool {
                        $key = "{$userId}:{$type}:{$id}";
                        if (!isset($liked[$key])) {
                            return false;
                        }
                        unset($liked[$key]);
                        return true;
                    }
                );

                $netCount = 0;

                $wpdb         = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb->method('prepare')->willReturnCallback(
                    fn(string $sql, ...$args) => vsprintf(
                        str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql),
                        $args,
                    )
                );
                $wpdb->method('query')->willReturnCallback(
                    function (string $sql) use (&$netCount): int {
                        if (str_contains($sql, 'like_count + 1')) {
                            $netCount++;
                        } elseif (str_contains($sql, 'GREATEST')) {
                            $netCount--;
                        }
                        return 1;
                    }
                );

                $service = new LikeService($likeRepo, $wpdb);

                // First half: like; second half: unlike.
                $half = (int) ceil(count($userIds) / 2);
                foreach (array_slice($userIds, 0, $half) as $userId) {
                    $service->like($userId, $objectType, $objectId);
                }
                foreach (array_slice($userIds, $half) as $userId) {
                    $service->unlike($userId, $objectType, $objectId);
                }

                // Net count must equal the number of users with an active like.
                $expectedNet = count($liked);

                $this->assertSame(
                    $expectedNet,
                    $netCount,
                    'Net like_count change must equal the number of active likes after the sequence',
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 12d — duplicate like does not increment like_count
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 4.6**
     *
     * A duplicate like (INSERT IGNORE returns 0 rows affected) must NOT
     * trigger an increment of like_count.
     */
    public function testDuplicateLikeDoesNotIncrementLikeCount(): void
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
                // First call inserts, second is a duplicate.
                $likeRepo->method('insert')->willReturnOnConsecutiveCalls(true, false);

                $incrementCount = 0;

                $wpdb         = $this->createMock(\wpdb::class);
                $wpdb->prefix = 'wp_';
                $wpdb->method('prepare')->willReturnCallback(
                    fn(string $sql, ...$args) => vsprintf(
                        str_replace(['%i', '%d', '%s'], ['%s', '%d', '%s'], $sql),
                        $args,
                    )
                );
                $wpdb->method('query')->willReturnCallback(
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
                $this->assertSame(
                    1,
                    $incrementCount,
                    'like_count must only be incremented once, not for the duplicate',
                );
            });
    }
}

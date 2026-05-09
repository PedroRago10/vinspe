<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Lists;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Vinspe\Modules\Lists\Repositories\UserListItemRepository;
use Vinspe\Modules\Lists\Repositories\UserListRepository;
use Vinspe\Modules\Lists\Services\UserListService;
use WP_Mock;

/**
 * Unit tests for UserListService.
 *
 * Covers:
 *  - Requirement 5.3: addItem() with duplicate throws RuntimeException.
 *  - Requirement 5.4: reorder() updates positions correctly.
 *  - Requirement 5.8: private list is returned with visibility='private'.
 *  - Requirement 5.1: delete() delegates to UserListRepository::delete().
 *  - Requirement 13.7: unit tests for service classes.
 *
 * Note: UserListRepository and UserListItemRepository are declared final.
 * We use anonymous-class fakes backed by wpdb stubs to avoid mocking final
 * classes, following the same pattern used in other test suites in this project.
 */
final class UserListServiceTest extends TestCase
{
    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
    }

    // -------------------------------------------------------------------------
    // Fake factory helpers
    // -------------------------------------------------------------------------

    /**
     * Build a UserListRepository backed by a wpdb stub that returns $list
     * from get_row() and $deleteResult from delete().
     */
    private function buildListRepo(?object $list, bool $deleteResult = true): UserListRepository
    {
        $wpdb = new class ($list, $deleteResult) extends \wpdb {
            private ?object $row;
            private bool $deleteResult;

            public function __construct(?object $row, bool $deleteResult)
            {
                $this->row          = $row;
                $this->deleteResult = $deleteResult;
                $this->prefix       = 'wp_';
            }

            /** @phpstan-ignore-next-line */
            public function get_row($query = null, $output = OBJECT, $y = 0): ?object
            {
                return $this->row;
            }

            /** @phpstan-ignore-next-line */
            public function prepare($query, ...$args): string
            {
                return $query;
            }

            /** @phpstan-ignore-next-line */
            public function delete($table, $where, $where_format = null): int|false
            {
                return $this->deleteResult ? 1 : false;
            }

            /** @phpstan-ignore-next-line */
            public function insert($table, $data, $format = null): int|false
            {
                $this->insert_id = 1;
                return 1;
            }

            /** @phpstan-ignore-next-line */
            public function update($table, $data, $where, $format = null, $where_format = null): int|false
            {
                return 1;
            }
        };

        return new UserListRepository($wpdb);
    }

    /**
     * Build a UserListItemRepository backed by a wpdb stub.
     *
     * @param int|RuntimeException $insertResult  Return value or exception for insert().
     * @param bool                 $updateResult  Return value for updatePositions().
     */
    private function buildItemRepo(
        int|RuntimeException $insertResult = 1,
        bool $updateResult = true,
    ): UserListItemRepository {
        $wpdb = new class ($insertResult, $updateResult) extends \wpdb {
            private int|RuntimeException $insertResult;
            private bool $updateResult;
            public string|int $insert_id = 0;

            public function __construct(int|RuntimeException $insertResult, bool $updateResult)
            {
                $this->insertResult = $insertResult;
                $this->updateResult = $updateResult;
                $this->prefix       = 'wp_';
            }

            /** @phpstan-ignore-next-line */
            public function get_var($query = null, $x = 0, $y = 0): mixed
            {
                // Uniqueness check: 1 = duplicate, 0 = no duplicate.
                return ($this->insertResult instanceof RuntimeException) ? 1 : 0;
            }

            /** @phpstan-ignore-next-line */
            public function insert($table, $data, $format = null): int|false
            {
                if ($this->insertResult instanceof RuntimeException) {
                    return false;
                }
                $this->insert_id = $this->insertResult;
                return 1;
            }

            /** @phpstan-ignore-next-line */
            public function prepare($query, ...$args): string
            {
                return $query;
            }

            /** @phpstan-ignore-next-line */
            public function query($query): int|bool
            {
                // Used by updatePositions() for START TRANSACTION, UPDATE, COMMIT.
                return $this->updateResult ? 1 : false;
            }
        };

        return new UserListItemRepository($wpdb);
    }

    // -------------------------------------------------------------------------
    // addItem() — duplicate rejection (Requirement 5.3)
    // -------------------------------------------------------------------------

    public function testAddItemThrowsRuntimeExceptionWhenMusicVideoAlreadyInList(): void
    {
        $listId       = 10;
        $musicVideoId = 42;
        $userId       = 7;

        $list          = new \stdClass();
        $list->id      = $listId;
        $list->user_id = $userId;

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo(
            new RuntimeException("Music video {$musicVideoId} is already in list {$listId}."),
        );

        $service = new UserListService($listRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Music video {$musicVideoId} is already in list {$listId}.");

        $service->addItem($listId, $musicVideoId, $userId);
    }

    public function testAddItemThrowsRuntimeExceptionWhenListNotFound(): void
    {
        $listRepo = $this->buildListRepo(null);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('List 99 not found.');

        $service->addItem(99, 1, 1);
    }

    public function testAddItemThrowsRuntimeExceptionWhenUserDoesNotOwnList(): void
    {
        $list          = new \stdClass();
        $list->id      = 5;
        $list->user_id = 100; // different owner

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('User 999 does not own list 5.');

        $service->addItem(5, 1, 999);
    }

    public function testAddItemReturnsNewItemIdOnSuccess(): void
    {
        $listId       = 3;
        $musicVideoId = 7;
        $userId       = 2;
        $newItemId    = 55;

        $list          = new \stdClass();
        $list->id      = $listId;
        $list->user_id = $userId;

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo($newItemId);

        WP_Mock::expectAction('mvp/list_add', $listId, $musicVideoId, $userId);

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->addItem($listId, $musicVideoId, $userId);

        $this->assertSame($newItemId, $result);
    }

    // -------------------------------------------------------------------------
    // reorder() — position update (Requirement 5.4)
    // -------------------------------------------------------------------------

    public function testReorderDelegatesToItemRepositoryUpdatePositions(): void
    {
        $listId       = 1;
        $userId       = 5;
        $orderedMvIds = [3, 1, 2];

        $list          = new \stdClass();
        $list->id      = $listId;
        $list->user_id = $userId;

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo(updateResult: true);

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->reorder($listId, $orderedMvIds, $userId);

        $this->assertTrue($result);
    }

    public function testReorderThrowsWhenUserDoesNotOwnList(): void
    {
        $list          = new \stdClass();
        $list->id      = 1;
        $list->user_id = 10;

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);

        $this->expectException(RuntimeException::class);

        $service->reorder(1, [1, 2, 3], 999);
    }

    public function testReorderWithValidPositionsReturnsTrue(): void
    {
        $listId       = 5;
        $userId       = 3;
        $orderedMvIds = [10, 20, 30, 40];

        $list          = new \stdClass();
        $list->id      = $listId;
        $list->user_id = $userId;

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo(updateResult: true);

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->reorder($listId, $orderedMvIds, $userId);

        $this->assertTrue($result);
    }

    // -------------------------------------------------------------------------
    // getById() — private list visibility (Requirement 5.8)
    // -------------------------------------------------------------------------

    public function testGetByIdReturnsListWithPrivateVisibility(): void
    {
        $listId = 20;

        $list             = new \stdClass();
        $list->id         = $listId;
        $list->user_id    = 3;
        $list->visibility = 'private';
        $list->title      = 'Minha Lista Secreta';

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->getById($listId);

        $this->assertNotNull($result);
        $this->assertSame('private', $result->visibility);
    }

    public function testGetByIdReturnsNullWhenListDoesNotExist(): void
    {
        $listRepo = $this->buildListRepo(null);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->getById(9999);

        $this->assertNull($result);
    }

    public function testGetByIdReturnsListWithPublicVisibility(): void
    {
        $list             = new \stdClass();
        $list->id         = 7;
        $list->user_id    = 1;
        $list->visibility = 'public';
        $list->title      = 'Lista Pública';

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->getById(7);

        $this->assertNotNull($result);
        $this->assertSame('public', $result->visibility);
    }

    // -------------------------------------------------------------------------
    // delete() — delegates to repository (Requirement 5.1, 5.8)
    // -------------------------------------------------------------------------

    public function testDeleteCallsRepositoryDeleteAndReturnsTrue(): void
    {
        $listId = 8;
        $userId = 4;

        $list          = new \stdClass();
        $list->id      = $listId;
        $list->user_id = $userId;

        $listRepo = $this->buildListRepo($list, deleteResult: true);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);
        $result  = $service->delete($listId, $userId);

        $this->assertTrue($result);
    }

    public function testDeleteThrowsWhenListNotFound(): void
    {
        $listRepo = $this->buildListRepo(null);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('List 77 not found.');

        $service->delete(77, 1);
    }

    public function testDeleteThrowsWhenUserDoesNotOwnList(): void
    {
        $list          = new \stdClass();
        $list->id      = 5;
        $list->user_id = 10;

        $listRepo = $this->buildListRepo($list);
        $itemRepo = $this->buildItemRepo();

        $service = new UserListService($listRepo, $itemRepo);

        $this->expectException(RuntimeException::class);

        $service->delete(5, 999);
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Lists;

use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Vinspe\Modules\Lists\Repositories\UserListItemRepository;
use Vinspe\Modules\Lists\Repositories\UserListRepository;
use Vinspe\Modules\Lists\Services\UserListService;
use WP_Mock;

use function Eris\Generator\choose;

/**
 * Property-based tests for UserListService.
 *
 * **Property 14: Unicidade de Item em Lista**
 * **Validates: Requirements 5.3**
 *
 * For any (listId, musicVideoId) pair already present in a list,
 * calling addItem() a second time MUST throw a RuntimeException.
 * The uniqueness constraint is enforced by UserListItemRepository::insert().
 *
 * Note: UserListRepository and UserListItemRepository are declared final.
 * We use anonymous-class fakes that replicate the relevant public API so that
 * UserListService can be instantiated without a real database connection.
 */
final class UserListServicePropertyTest extends TestCase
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
    // Fake factory helpers
    // -------------------------------------------------------------------------

    /**
     * Build a fake UserListRepository that returns $list for findById().
     *
     * Because UserListRepository is final we cannot extend or mock it.
     * We instantiate it with a fake wpdb that satisfies the constructor
     * signature, then override the relevant method via a subclass workaround
     * using an anonymous class that wraps the service call directly.
     *
     * Instead, we build the service with a real UserListRepository backed by
     * a wpdb stub that returns the desired row.
     */
    private function buildListRepoReturning(?object $list): UserListRepository
    {
        $wpdb = $this->buildWpdbStub($list);
        return new UserListRepository($wpdb);
    }

    /**
     * Build a wpdb stub whose get_row() returns $list.
     */
    private function buildWpdbStub(?object $list): \wpdb
    {
        // wpdb is not final — we can create an anonymous subclass.
        $wpdb = new class ($list) extends \wpdb {
            private ?object $row;

            public function __construct(?object $row)
            {
                // Skip parent constructor (requires DB credentials).
                $this->row    = $row;
                $this->prefix = 'wp_';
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
        };

        return $wpdb;
    }

    /**
     * Build a fake UserListItemRepository backed by a wpdb stub.
     *
     * @param int|\RuntimeException $insertResult  The value to return (or throw) from insert().
     */
    private function buildItemRepo(int|\RuntimeException $insertResult): UserListItemRepository
    {
        $wpdb = new class ($insertResult) extends \wpdb {
            private int|\RuntimeException $result;
            public string|int $insert_id = 0;

            public function __construct(int|\RuntimeException $result)
            {
                $this->result = $result;
                $this->prefix = 'wp_';
            }

            /** @phpstan-ignore-next-line */
            public function get_var($query = null, $x = 0, $y = 0): mixed
            {
                // Uniqueness check: return 0 (no duplicate) or 1 (duplicate).
                if ($this->result instanceof \RuntimeException) {
                    return 1; // triggers the duplicate branch in the repo
                }
                return 0; // no duplicate
            }

            /** @phpstan-ignore-next-line */
            public function insert($table, $data, $format = null): int|false
            {
                if ($this->result instanceof \RuntimeException) {
                    return false;
                }
                $this->insert_id = $this->result;
                return 1;
            }

            /** @phpstan-ignore-next-line */
            public function prepare($query, ...$args): string
            {
                return $query;
            }
        };

        return new UserListItemRepository($wpdb);
    }

    // -------------------------------------------------------------------------
    // Property 14 — Unicidade de Item em Lista
    // -------------------------------------------------------------------------

    /**
     * For any listId in [1, 1000] and any musicVideoId in [1, 1000],
     * when UserListItemRepository::insert() detects a duplicate (simulated by
     * wpdb returning count=1), UserListService::addItem() must throw a
     * RuntimeException.
     *
     * **Property 14: Unicidade de Item em Lista**
     * **Validates: Requirements 5.3**
     */
    public function testAddItemPropagatesRuntimeExceptionOnDuplicate(): void
    {
        $this->forAll(
            choose(1, 1000),  // listId
            choose(1, 1000),  // musicVideoId
            choose(1, 1000),  // userId
        )
        ->then(function (int $listId, int $musicVideoId, int $userId): void {
            // Arrange: list exists and belongs to the user.
            $list          = new \stdClass();
            $list->id      = $listId;
            $list->user_id = $userId;

            $listRepo = $this->buildListRepoReturning($list);

            // Simulate duplicate: wpdb returns count=1 → insert() throws.
            $itemRepo = $this->buildItemRepo(new RuntimeException(
                sprintf('Music video %d is already in list %d.', $musicVideoId, $listId),
            ));

            $service = new UserListService($listRepo, $itemRepo);

            // Assert: the exception is propagated.
            $this->expectException(RuntimeException::class);
            $service->addItem($listId, $musicVideoId, $userId);
        });
    }

    /**
     * For any listId and musicVideoId, when the item does NOT already exist,
     * addItem() must return the new item ID without throwing.
     *
     * **Property 14: Unicidade de Item em Lista (positive case)**
     * **Validates: Requirements 5.3**
     */
    public function testAddItemReturnsItemIdWhenNoDuplicate(): void
    {
        $this->forAll(
            choose(1, 1000),  // listId
            choose(1, 1000),  // musicVideoId
            choose(1, 1000),  // userId
            choose(1, 9999),  // expected new item ID
        )
        ->then(function (int $listId, int $musicVideoId, int $userId, int $newItemId): void {
            // Arrange: list exists and belongs to the user.
            $list          = new \stdClass();
            $list->id      = $listId;
            $list->user_id = $userId;

            $listRepo = $this->buildListRepoReturning($list);

            // No duplicate: insert() succeeds and returns the new item ID.
            $itemRepo = $this->buildItemRepo($newItemId);

            // do_action is called after a successful insert.
            WP_Mock::expectAction('mvp/list_add', $listId, $musicVideoId, $userId);

            $service = new UserListService($listRepo, $itemRepo);

            $result = $service->addItem($listId, $musicVideoId, $userId);

            $this->assertSame($newItemId, $result);
        });
    }
}

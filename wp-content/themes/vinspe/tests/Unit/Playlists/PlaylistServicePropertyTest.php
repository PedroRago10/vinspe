<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Playlists;

use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Vinspe\Modules\Playlists\Repositories\PlaylistItemRepository;
use Vinspe\Modules\Playlists\Repositories\PlaylistRepository;
use Vinspe\Modules\Playlists\Services\PlaylistService;
use WP_Mock;

use function Eris\Generator\choose;

/**
 * Property-based tests for PlaylistService.
 *
 * **Property 14: Unicidade de Item em Playlist**
 * **Validates: Requirements 5.3**
 *
 * For any (playlistId, musicVideoId) pair already present in a playlist,
 * calling addItem() a second time MUST throw a RuntimeException.
 * The uniqueness constraint is enforced by PlaylistItemRepository::insert().
 *
 * Note: PlaylistRepository and PlaylistItemRepository are declared final.
 * We use anonymous-class fakes that replicate the relevant public API so that
 * PlaylistService can be instantiated without a real database connection.
 */
final class PlaylistServicePropertyTest extends TestCase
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
     * Build a fake PlaylistRepository that returns $playlist for findById().
     *
     * Because PlaylistRepository is final we cannot extend or mock it.
     * We instantiate it with a fake wpdb that satisfies the constructor
     * signature, then override the relevant method via a subclass workaround
     * using an anonymous class that wraps the service call directly.
     *
     * Instead, we build the service with a real PlaylistRepository backed by
     * a wpdb stub that returns the desired row.
     */
    private function buildPlaylistRepoReturning(?object $playlist): PlaylistRepository
    {
        $wpdb = $this->buildWpdbStub($playlist);
        return new PlaylistRepository($wpdb);
    }

    /**
     * Build a wpdb stub whose get_row() returns $playlist.
     */
    private function buildWpdbStub(?object $playlist): \wpdb
    {
        // wpdb is not final — we can create an anonymous subclass.
        $wpdb = new class ($playlist) extends \wpdb {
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
     * Build a fake PlaylistItemRepository backed by a wpdb stub.
     *
     * @param int|\RuntimeException $insertResult  The value to return (or throw) from insert().
     */
    private function buildItemRepo(int|\RuntimeException $insertResult): PlaylistItemRepository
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

        return new PlaylistItemRepository($wpdb);
    }

    // -------------------------------------------------------------------------
    // Property 14 — Unicidade de Item em Playlist
    // -------------------------------------------------------------------------

    /**
     * For any playlistId in [1, 1000] and any musicVideoId in [1, 1000],
     * when PlaylistItemRepository::insert() detects a duplicate (simulated by
     * wpdb returning count=1), PlaylistService::addItem() must throw a
     * RuntimeException.
     *
     * **Property 14: Unicidade de Item em Playlist**
     * **Validates: Requirements 5.3**
     */
    public function testAddItemPropagatesRuntimeExceptionOnDuplicate(): void
    {
        $this->forAll(
            choose(1, 1000),  // playlistId
            choose(1, 1000),  // musicVideoId
            choose(1, 1000),  // userId
        )
        ->then(function (int $playlistId, int $musicVideoId, int $userId): void {
            // Arrange: playlist exists and belongs to the user.
            $playlist          = new \stdClass();
            $playlist->id      = $playlistId;
            $playlist->user_id = $userId;

            $playlistRepo = $this->buildPlaylistRepoReturning($playlist);

            // Simulate duplicate: wpdb returns count=1 → insert() throws.
            $itemRepo = $this->buildItemRepo(new RuntimeException(
                sprintf('Music video %d is already in playlist %d.', $musicVideoId, $playlistId),
            ));

            $service = new PlaylistService($playlistRepo, $itemRepo);

            // Assert: the exception is propagated.
            $this->expectException(RuntimeException::class);
            $service->addItem($playlistId, $musicVideoId, $userId);
        });
    }

    /**
     * For any playlistId and musicVideoId, when the item does NOT already exist,
     * addItem() must return the new item ID without throwing.
     *
     * **Property 14: Unicidade de Item em Playlist (positive case)**
     * **Validates: Requirements 5.3**
     */
    public function testAddItemReturnsItemIdWhenNoDuplicate(): void
    {
        $this->forAll(
            choose(1, 1000),  // playlistId
            choose(1, 1000),  // musicVideoId
            choose(1, 1000),  // userId
            choose(1, 9999),  // expected new item ID
        )
        ->then(function (int $playlistId, int $musicVideoId, int $userId, int $newItemId): void {
            // Arrange: playlist exists and belongs to the user.
            $playlist          = new \stdClass();
            $playlist->id      = $playlistId;
            $playlist->user_id = $userId;

            $playlistRepo = $this->buildPlaylistRepoReturning($playlist);

            // No duplicate: insert() succeeds and returns the new item ID.
            $itemRepo = $this->buildItemRepo($newItemId);

            // do_action is called after a successful insert.
            WP_Mock::expectAction('mvp/playlist_add', $playlistId, $musicVideoId, $userId);

            $service = new PlaylistService($playlistRepo, $itemRepo);

            $result = $service->addItem($playlistId, $musicVideoId, $userId);

            $this->assertSame($newItemId, $result);
        });
    }
}

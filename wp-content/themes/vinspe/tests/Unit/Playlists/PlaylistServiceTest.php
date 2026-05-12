<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Playlists;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Vinspe\Modules\Playlists\Repositories\PlaylistItemRepository;
use Vinspe\Modules\Playlists\Repositories\PlaylistRepository;
use Vinspe\Modules\Playlists\Services\PlaylistService;
use WP_Mock;

/**
 * Unit tests for PlaylistService.
 *
 * Covers:
 *  - Requirement 5.3: addItem() with duplicate throws RuntimeException.
 *  - Requirement 5.4: reorder() updates positions correctly.
 *  - Requirement 5.8: private playlist is returned with visibility='private'.
 *  - Requirement 5.1: delete() delegates to PlaylistRepository::delete().
 *  - Requirement 13.7: unit tests for service classes.
 *
 * Note: PlaylistRepository and PlaylistItemRepository are declared final.
 * We use anonymous-class fakes backed by wpdb stubs to avoid mocking final
 * classes, following the same pattern used in other test suites in this project.
 */
final class PlaylistServiceTest extends TestCase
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
     * Build a PlaylistRepository backed by a wpdb stub that returns $playlist
     * from get_row() and $deleteResult from delete().
     */
    private function buildPlaylistRepo(?object $playlist, bool $deleteResult = true): PlaylistRepository
    {
        $wpdb = new class ($playlist, $deleteResult) extends \wpdb {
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

        return new PlaylistRepository($wpdb);
    }

    /**
     * Build a PlaylistItemRepository backed by a wpdb stub.
     *
     * @param int|RuntimeException $insertResult  Return value or exception for insert().
     * @param bool                 $updateResult  Return value for updatePositions().
     */
    private function buildItemRepo(
        int|RuntimeException $insertResult = 1,
        bool $updateResult = true,
    ): PlaylistItemRepository {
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

        return new PlaylistItemRepository($wpdb);
    }

    // -------------------------------------------------------------------------
    // addItem() — duplicate rejection (Requirement 5.3)
    // -------------------------------------------------------------------------

    public function testAddItemThrowsRuntimeExceptionWhenMusicVideoAlreadyInPlaylist(): void
    {
        $playlistId   = 10;
        $musicVideoId = 42;
        $userId       = 7;

        $playlist          = new \stdClass();
        $playlist->id      = $playlistId;
        $playlist->user_id = $userId;

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo(
            new RuntimeException("Music video {$musicVideoId} is already in playlist {$playlistId}."),
        );

        $service = new PlaylistService($playlistRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Music video {$musicVideoId} is already in playlist {$playlistId}.");

        $service->addItem($playlistId, $musicVideoId, $userId);
    }

    public function testAddItemThrowsRuntimeExceptionWhenPlaylistNotFound(): void
    {
        $playlistRepo = $this->buildPlaylistRepo(null);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Playlist 99 not found.');

        $service->addItem(99, 1, 1);
    }

    public function testAddItemThrowsRuntimeExceptionWhenUserDoesNotOwnPlaylist(): void
    {
        $playlist          = new \stdClass();
        $playlist->id      = 5;
        $playlist->user_id = 100; // different owner

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('User 999 does not own playlist 5.');

        $service->addItem(5, 1, 999);
    }

    public function testAddItemReturnsNewItemIdOnSuccess(): void
    {
        $playlistId   = 3;
        $musicVideoId = 7;
        $userId       = 2;
        $newItemId    = 55;

        $playlist          = new \stdClass();
        $playlist->id      = $playlistId;
        $playlist->user_id = $userId;

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo($newItemId);

        WP_Mock::expectAction('mvp/playlist_add', $playlistId, $musicVideoId, $userId);

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->addItem($playlistId, $musicVideoId, $userId);

        $this->assertSame($newItemId, $result);
    }

    // -------------------------------------------------------------------------
    // reorder() — position update (Requirement 5.4)
    // -------------------------------------------------------------------------

    public function testReorderDelegatesToItemRepositoryUpdatePositions(): void
    {
        $playlistId   = 1;
        $userId       = 5;
        $orderedMvIds = [3, 1, 2];

        $playlist          = new \stdClass();
        $playlist->id      = $playlistId;
        $playlist->user_id = $userId;

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo(updateResult: true);

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->reorder($playlistId, $orderedMvIds, $userId);

        $this->assertTrue($result);
    }

    public function testReorderThrowsWhenUserDoesNotOwnPlaylist(): void
    {
        $playlist          = new \stdClass();
        $playlist->id      = 1;
        $playlist->user_id = 10;

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);

        $this->expectException(RuntimeException::class);

        $service->reorder(1, [1, 2, 3], 999);
    }

    public function testReorderWithValidPositionsReturnsTrue(): void
    {
        $playlistId   = 5;
        $userId       = 3;
        $orderedMvIds = [10, 20, 30, 40];

        $playlist          = new \stdClass();
        $playlist->id      = $playlistId;
        $playlist->user_id = $userId;

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo(updateResult: true);

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->reorder($playlistId, $orderedMvIds, $userId);

        $this->assertTrue($result);
    }

    // -------------------------------------------------------------------------
    // getById() — private playlist visibility (Requirement 5.8)
    // -------------------------------------------------------------------------

    public function testGetByIdReturnsPlaylistWithPrivateVisibility(): void
    {
        $playlistId = 20;

        $playlist             = new \stdClass();
        $playlist->id         = $playlistId;
        $playlist->user_id    = 3;
        $playlist->visibility = 'private';
        $playlist->title      = 'My Secret Playlist';

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->getById($playlistId);

        $this->assertNotNull($result);
        $this->assertSame('private', $result->visibility);
    }

    public function testGetByIdReturnsNullWhenPlaylistDoesNotExist(): void
    {
        $playlistRepo = $this->buildPlaylistRepo(null);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->getById(9999);

        $this->assertNull($result);
    }

    public function testGetByIdReturnsPlaylistWithPublicVisibility(): void
    {
        $playlist             = new \stdClass();
        $playlist->id         = 7;
        $playlist->user_id    = 1;
        $playlist->visibility = 'public';
        $playlist->title      = 'Public Playlist';

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->getById(7);

        $this->assertNotNull($result);
        $this->assertSame('public', $result->visibility);
    }

    // -------------------------------------------------------------------------
    // delete() — delegates to repository (Requirement 5.1, 5.8)
    // -------------------------------------------------------------------------

    public function testDeleteCallsRepositoryDeleteAndReturnsTrue(): void
    {
        $playlistId = 8;
        $userId     = 4;

        $playlist          = new \stdClass();
        $playlist->id      = $playlistId;
        $playlist->user_id = $userId;

        $playlistRepo = $this->buildPlaylistRepo($playlist, deleteResult: true);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);
        $result  = $service->delete($playlistId, $userId);

        $this->assertTrue($result);
    }

    public function testDeleteThrowsWhenPlaylistNotFound(): void
    {
        $playlistRepo = $this->buildPlaylistRepo(null);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Playlist 77 not found.');

        $service->delete(77, 1);
    }

    public function testDeleteThrowsWhenUserDoesNotOwnPlaylist(): void
    {
        $playlist          = new \stdClass();
        $playlist->id      = 5;
        $playlist->user_id = 10;

        $playlistRepo = $this->buildPlaylistRepo($playlist);
        $itemRepo     = $this->buildItemRepo();

        $service = new PlaylistService($playlistRepo, $itemRepo);

        $this->expectException(RuntimeException::class);

        $service->delete(5, 999);
    }
}

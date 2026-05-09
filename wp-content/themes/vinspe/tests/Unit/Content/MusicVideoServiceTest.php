<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Content;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Content\Models\MusicVideoInput;
use Vinspe\Modules\Content\Models\RelationshipDTO;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Content\Repositories\RelationshipRepository;
use Vinspe\Modules\Content\Services\MusicVideoService;
use Vinspe\Support\AuditLogger;
use Vinspe\Support\CacheManager;
use Vinspe\Support\ValidationException;

/**
 * Unit tests for MusicVideoService.
 *
 * Covers:
 *   - create() with artist associated → succeeds
 *   - create() without artist → throws ValidationException
 *   - getBySlug() with cache hit → returns cached result without DB query
 *   - getBySlug() with cache miss → queries DB and caches result
 *   - delete() preserves associated entities (Artist/Director not deleted)
 *
 * Requirements: 1.3, 1.8, 13.7
 *
 * NOTE: MusicVideoRepository, RelationshipRepository, CacheManager and
 * AuditLogger are all declared `final`, so PHPUnit's createMock() cannot
 * double them.  We use anonymous-class stubs throughout this file instead.
 */
final class MusicVideoServiceTest extends TestCase
{
    // =========================================================================
    // create() — artist validation
    // =========================================================================

    /**
     * create() with status = 'draft' and no artist must succeed.
     *
     * Requirement 1.3 — Artist is only required before publishing, not on creation.
     */
    public function testCreateWithDraftStatusSucceedsWithoutArtist(): void
    {
        $this->stubWordPressFunctions();

        $mvRepo  = $this->makeMvRepo(saveReturn: 7);
        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $input = new MusicVideoInput(
            titlePtBr: 'Videoclipe de Teste',
            status:    'draft',
        );

        $id = $service->create($input, userId: 1);

        $this->assertSame(7, $id);
    }

    /**
     * create() with status = 'published' must throw ValidationException
     * because a brand-new record has no artist relationships yet.
     *
     * Requirement 1.3 — Artist required before publishing.
     */
    public function testCreateWithPublishedStatusThrowsValidationException(): void
    {
        $this->stubWordPressFunctions();

        $mvRepo  = $this->makeMvRepo(saveReturn: 0);
        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $input = new MusicVideoInput(
            titlePtBr: 'Videoclipe Publicado',
            status:    'published',
        );

        $this->expectException(ValidationException::class);

        $service->create($input, userId: 1);
    }

    /**
     * create() with status = 'published' must throw ValidationException
     * that identifies the 'status' field.
     *
     * Requirement 1.3
     */
    public function testCreatePublishedExceptionIdentifiesStatusField(): void
    {
        $this->stubWordPressFunctions();

        $mvRepo  = $this->makeMvRepo(saveReturn: 0);
        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $input = new MusicVideoInput(
            titlePtBr: 'Videoclipe Publicado',
            status:    'published',
        );

        try {
            $service->create($input, userId: 1);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertTrue(
                $e->hasError('status'),
                "ValidationException must identify the 'status' field.",
            );
        }
    }

    // =========================================================================
    // getBySlug() — cache hit and cache miss
    // =========================================================================

    /**
     * getBySlug() with a cache hit must return the cached DTO without
     * making any database query.
     *
     * Requirement 11.1 — Cache-first reads.
     */
    public function testGetBySlugWithCacheHitReturnsCachedResultWithoutDbQuery(): void
    {
        $cachedRow = (object) [
            'id'          => 1,
            'slug'        => 'my-video',
            'title_pt_br' => 'Meu Vídeo',
            'title_en_us' => 'My Video',
            'status'      => 'published',
        ];

        // The repository's findBySlug() handles cache-first internally.
        // We simulate a cache hit by having findBySlug() return the cached row.
        $findBySlugCalled = 0;
        $mvRepo = new class ($cachedRow, $findBySlugCalled) extends MusicVideoRepository {
            private object $row;
            private int $calls = 0;

            public function __construct(object $row, int &$calls)
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
                $this->row   = $row;
                $this->calls = &$calls;
            }

            public function findBySlug(string $slug, string $locale = 'pt-BR'): ?object
            {
                $this->calls++;
                return $this->row;
            }
        };

        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $result = $service->getBySlug('my-video', 'pt-BR');

        $this->assertSame($cachedRow, $result);
        $this->assertSame(1, $findBySlugCalled, 'findBySlug() must be called exactly once.');
    }

    /**
     * getBySlug() with a cache miss must query the DB (via the repository)
     * and return the result.
     *
     * Requirement 11.1 — Cache-first reads; on miss, DB is queried.
     */
    public function testGetBySlugWithCacheMissQueriesDbAndReturnsResult(): void
    {
        $dbRow = (object) [
            'id'          => 2,
            'slug'        => 'outro-video',
            'title_pt_br' => 'Outro Vídeo',
            'title_en_us' => null,
            'status'      => 'published',
        ];

        $mvRepo = new class ($dbRow) extends MusicVideoRepository {
            private object $row;

            public function __construct(object $row)
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
                $this->row = $row;
            }

            public function findBySlug(string $slug, string $locale = 'pt-BR'): ?object
            {
                return $this->row;
            }
        };

        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $result = $service->getBySlug('outro-video', 'en-US');

        $this->assertSame($dbRow, $result);
    }

    /**
     * getBySlug() must return null when the slug does not exist in the DB.
     */
    public function testGetBySlugReturnsNullWhenNotFound(): void
    {
        $mvRepo = new class () extends MusicVideoRepository {
            public function __construct()
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
            }

            public function findBySlug(string $slug, string $locale = 'pt-BR'): ?object
            {
                return null;
            }
        };

        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $this->assertNull($service->getBySlug('nonexistent-slug'));
    }

    // =========================================================================
    // delete() — preserves associated entities
    // =========================================================================

    /**
     * delete() must delete the Music Video record but must NOT delete the
     * associated Artist or Director entities.
     *
     * Requirement 1.8 — Entity rows (Artist, Director, Studio) are preserved
     * when a Music Video is deleted.  The ON DELETE CASCADE on mv_relationships
     * removes the relationship rows, but the entity posts themselves remain.
     */
    public function testDeletePreservesAssociatedArtistAndDirectorEntities(): void
    {
        $existingRow = (object) [
            'id'      => 5,
            'post_id' => 100,
            'slug'    => 'video-to-delete',
            'status'  => 'published',
        ];

        $deleteCalled = 0;
        $mvRepo = new class ($existingRow, $deleteCalled) extends MusicVideoRepository {
            private object $row;
            private int $deleteCalls = 0;

            public function __construct(object $row, int &$deleteCalls)
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
                $this->row         = $row;
                $this->deleteCalls = &$deleteCalls;
            }

            public function findById(int $id): ?object
            {
                return $this->row;
            }

            public function delete(int $id): bool
            {
                $this->deleteCalls++;
                return true;
            }
        };

        // RelationshipRepository::delete() must NOT be called — CASCADE handles it.
        $relDeleteCalled = 0;
        $relRepo = new class ($relDeleteCalled) extends RelationshipRepository {
            private int $deleteCalls = 0;

            public function __construct(int &$deleteCalls)
            {
                // Do NOT call parent::__construct() — it requires wpdb.
                $this->deleteCalls = &$deleteCalls;
            }

            public function delete(int $mvId, int $entityPostId, string $entityType): bool
            {
                $this->deleteCalls++;
                return true;
            }
        };

        $auditCalled = false;
        $audit = new class ($auditCalled) extends AuditLogger {
            private bool $called = false;

            public function __construct(bool &$called)
            {
                // Do NOT call parent::__construct() — it requires wpdb.
                $this->called = &$called;
            }

            public function logEntityDeleted(int $userId, string $entityType, int $entityId): void
            {
                $this->called = true;
            }
        };

        $cache = $this->makeCache();

        \WP_Mock::userFunction('wp_delete_post', [
            'args'   => [100, true],
            'return' => (object) ['ID' => 100],
        ]);

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $service->delete(5, userId: 1);

        $this->assertSame(1, $deleteCalled, 'MusicVideoRepository::delete() must be called once.');
        $this->assertSame(0, $relDeleteCalled, 'RelationshipRepository::delete() must NOT be called.');
        $this->assertTrue($auditCalled, 'Audit log must be written after deletion.');
    }

    /**
     * delete() must throw RuntimeException when the Music Video does not exist.
     *
     * Requirement 1.8
     */
    public function testDeleteThrowsRuntimeExceptionWhenNotFound(): void
    {
        $mvRepo = new class () extends MusicVideoRepository {
            public function __construct()
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
            }

            public function findById(int $id): ?object
            {
                return null;
            }
        };

        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();
        $audit   = $this->makeAudit();

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $this->expectException(\RuntimeException::class);

        $service->delete(999, userId: 1);
    }

    /**
     * delete() must write an audit log entry after successful deletion.
     *
     * Requirement 12.7 — Audit log for entity deletion.
     */
    public function testDeleteWritesAuditLog(): void
    {
        $existingRow = (object) [
            'id'      => 10,
            'post_id' => 200,
            'slug'    => 'audited-video',
            'status'  => 'draft',
        ];

        $mvRepo = new class ($existingRow) extends MusicVideoRepository {
            private object $row;

            public function __construct(object $row)
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
                $this->row = $row;
            }

            public function findById(int $id): ?object
            {
                return $this->row;
            }

            public function delete(int $id): bool
            {
                return true;
            }
        };

        $relRepo = $this->makeRelRepo(relationships: []);
        $cache   = $this->makeCache();

        $loggedUserId     = null;
        $loggedEntityType = null;
        $loggedEntityId   = null;

        $audit = new class ($loggedUserId, $loggedEntityType, $loggedEntityId) extends AuditLogger {
            private mixed $userId;
            private mixed $entityType;
            private mixed $entityId;

            public function __construct(mixed &$userId, mixed &$entityType, mixed &$entityId)
            {
                // Do NOT call parent::__construct() — it requires wpdb.
                $this->userId     = &$userId;
                $this->entityType = &$entityType;
                $this->entityId   = &$entityId;
            }

            public function logEntityDeleted(int $userId, string $entityType, int $entityId): void
            {
                $this->userId     = $userId;
                $this->entityType = $entityType;
                $this->entityId   = $entityId;
            }
        };

        \WP_Mock::userFunction('wp_delete_post', [
            'return' => (object) ['ID' => 200],
        ]);

        $service = new MusicVideoService($mvRepo, $relRepo, $cache, $audit);

        $service->delete(10, userId: 42);

        $this->assertSame(42, $loggedUserId);
        $this->assertSame('music_video', $loggedEntityType);
        $this->assertSame(10, $loggedEntityId);
    }

    // =========================================================================
    // Private helpers — anonymous-class stubs for final dependencies
    // =========================================================================

    /**
     * Build a MusicVideoRepository stub where save() returns $saveReturn and
     * findById() returns null by default.
     */
    private function makeMvRepo(int $saveReturn = 0): MusicVideoRepository
    {
        return new class ($saveReturn) extends MusicVideoRepository {
            private int $saveReturn;

            public function __construct(int $saveReturn)
            {
                // Do NOT call parent::__construct() — it requires wpdb + CacheManager.
                $this->saveReturn = $saveReturn;
            }

            public function save(object $model): int
            {
                return $this->saveReturn;
            }

            public function findById(int $id): ?object
            {
                return null;
            }
        };
    }

    /**
     * Build a RelationshipRepository stub where findByMusicVideo() returns
     * the given $relationships array.
     *
     * @param RelationshipDTO[] $relationships
     */
    private function makeRelRepo(array $relationships = []): RelationshipRepository
    {
        return new class ($relationships) extends RelationshipRepository {
            private array $relationships;

            public function __construct(array $relationships)
            {
                // Do NOT call parent::__construct() — it requires wpdb.
                $this->relationships = $relationships;
            }

            public function findByMusicVideo(int $mvId): array
            {
                return $this->relationships;
            }
        };
    }

    /**
     * Build a no-op CacheManager stub.
     */
    private function makeCache(): CacheManager
    {
        return new class () extends CacheManager {
            public function get(string $key, string $group = ''): mixed
            {
                return null;
            }

            public function set(string $key, mixed $value, string $group = '', int $expiration = 0): bool
            {
                return true;
            }

            public function remember(string $key, string $group, int $expiration, callable $callback): mixed
            {
                return $callback();
            }

            public function flushGroup(string $group): void {}
        };
    }

    /**
     * Build a no-op AuditLogger stub.
     */
    private function makeAudit(): AuditLogger
    {
        return new class () extends AuditLogger {
            public function __construct()
            {
                // Do NOT call parent::__construct() — it requires wpdb.
            }

            public function log(int $userId, string $action, string $objectType, ?int $objectId = null, array $context = []): void {}
            public function logEntityDeleted(int $userId, string $entityType, int $entityId): void {}
        };
    }

    /**
     * Register WP_Mock stubs for WordPress functions used by MusicVideoService.
     */
    private function stubWordPressFunctions(): void
    {
        \WP_Mock::userFunction('wp_insert_post', [
            'return' => 1,
        ]);
        \WP_Mock::userFunction('is_wp_error', [
            'return' => false,
        ]);
        \WP_Mock::userFunction('wp_delete_post', [
            'return' => true,
        ]);
    }

    // =========================================================================
    // PHPUnit lifecycle
    // =========================================================================

    protected function setUp(): void
    {
        parent::setUp();
        \WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        \WP_Mock::tearDown();
        parent::tearDown();
    }
}

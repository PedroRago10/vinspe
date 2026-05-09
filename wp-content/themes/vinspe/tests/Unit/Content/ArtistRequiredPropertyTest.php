<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Content;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Content\Models\MusicVideoInput;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Content\Repositories\RelationshipRepository;
use Vinspe\Modules\Content\Services\MusicVideoService;
use Vinspe\Support\AuditLogger;
use Vinspe\Support\CacheManager;
use Vinspe\Support\ValidationException;

/**
 * Property-based test: Validacao de Artista Obrigatorio.
 *
 * **Validates: Requirements 1.3**
 *
 * Property 2: For any MusicVideoInput without an artist (status = 'published'),
 *             create() must throw ValidationException.
 *             With at least one artist (status = 'draft' or 'pending'),
 *             create() must succeed.
 */
final class ArtistRequiredPropertyTest extends TestCase
{
    use TestTrait;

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

    // -------------------------------------------------------------------------
    // Property 2a — Any input with status='published' must throw
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.3**
     *
     * For any MusicVideoInput with status = 'published', create() must throw
     * ValidationException because a brand-new record has no artist relationships.
     * This holds for any title value.
     */
    public function testCreateWithPublishedStatusAlwaysThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\string(),
            )
            ->then(function (string $rawTitle): void {
                $title = trim($rawTitle);
                if ($title === '') {
                    $title = 'Título Padrão';
                }

                $input   = new MusicVideoInput(titlePtBr: $title, status: 'published');
                $service = $this->buildServiceWithNoArtists();

                $thrown = false;
                try {
                    $service->create($input, userId: 1);
                } catch (ValidationException $e) {
                    $thrown = true;
                    $this->assertTrue(
                        $e->hasError('status'),
                        "ValidationException must identify the 'status' field.",
                    );
                }

                $this->assertTrue(
                    $thrown,
                    "create() must throw ValidationException for status='published' without an artist.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 2b — Any input with status='draft' must NOT throw due to artist
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.3**
     *
     * For any MusicVideoInput with status = 'draft', create() must NOT throw
     * a ValidationException related to the missing artist.
     * The artist requirement only applies to 'published' status.
     */
    public function testCreateWithDraftStatusNeverThrowsDueToMissingArtist(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                Generator\string(),
            )
            ->then(function (string $rawTitle): void {
                $title = trim($rawTitle);
                if ($title === '') {
                    $title = 'Título Padrão';
                }

                $input   = new MusicVideoInput(titlePtBr: $title, status: 'draft');
                $service = $this->buildServiceWithNoArtists();

                $artistValidationThrown = false;
                try {
                    $service->create($input, userId: 1);
                } catch (ValidationException $e) {
                    if ($e->hasError('status')) {
                        $artistValidationThrown = true;
                    }
                } catch (\Throwable) {
                    // Other exceptions (e.g. RuntimeException from WP mock) are acceptable.
                }

                $this->assertFalse(
                    $artistValidationThrown,
                    "create() must not throw a status/artist ValidationException for status='draft'.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 2c — Any input with status='pending' must NOT throw due to artist
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.3**
     *
     * For any MusicVideoInput with status = 'pending', create() must NOT throw
     * a ValidationException related to the missing artist.
     */
    public function testCreateWithPendingStatusNeverThrowsDueToMissingArtist(): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                Generator\string(),
            )
            ->then(function (string $rawTitle): void {
                $title = trim($rawTitle);
                if ($title === '') {
                    $title = 'Título Padrão';
                }

                $input   = new MusicVideoInput(titlePtBr: $title, status: 'pending');
                $service = $this->buildServiceWithNoArtists();

                $artistValidationThrown = false;
                try {
                    $service->create($input, userId: 1);
                } catch (ValidationException $e) {
                    if ($e->hasError('status')) {
                        $artistValidationThrown = true;
                    }
                } catch (\Throwable) {
                    // Other exceptions are acceptable.
                }

                $this->assertFalse(
                    $artistValidationThrown,
                    "create() must not throw a status/artist ValidationException for status='pending'.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Build a MusicVideoService with mocked dependencies where
     * RelationshipRepository always returns an empty array (no artists).
     *
     * MusicVideoRepository::save() returns 0 (triggers rollback path), but
     * the ValidationException is thrown before save() is reached for
     * status='published'.
     */
    private function buildServiceWithNoArtists(): MusicVideoService
    {
        $mvRepo = $this->createMock(MusicVideoRepository::class);
        $mvRepo->method('save')->willReturn(0);

        $relRepo = $this->createMock(RelationshipRepository::class);
        $relRepo->method('findByMusicVideo')->willReturn([]);

        $cache = $this->createMock(CacheManager::class);
        $cache->method('get')->willReturn(null);
        $cache->method('set')->willReturn(true);
        $cache->method('remember')->willReturnCallback(
            static fn (string $key, string $group, int $ttl, callable $cb) => $cb(),
        );

        $audit = $this->createMock(AuditLogger::class);

        \WP_Mock::userFunction('wp_insert_post', ['return' => 1]);
        \WP_Mock::userFunction('is_wp_error', ['return' => false]);
        \WP_Mock::userFunction('wp_delete_post', ['return' => true]);

        return new MusicVideoService($mvRepo, $relRepo, $cache, $audit);
    }
}

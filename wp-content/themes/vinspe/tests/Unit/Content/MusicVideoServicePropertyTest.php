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
use Vinspe\Modules\i18n\Services\TranslationService;
use Vinspe\Support\AuditLogger;
use Vinspe\Support\CacheManager;
use Vinspe\Support\ValidationException;

/**
 * Property-based tests for MusicVideoService.
 *
 * Covers:
 *   - Property 2: Validação de Artista Obrigatório na Publicação (Task 3.7)
 *   - Property 3: Round-trip de Locale em Títulos (Task 3.8)
 */
final class MusicVideoServicePropertyTest extends TestCase
{
    use TestTrait;

    // =========================================================================
    // Property 2 — Validação de Artista Obrigatório na Publicação (Task 3.7)
    // =========================================================================

    /**
     * **Validates: Requirements 1.3**
     *
     * Property 2: Validação de Artista Obrigatório na Publicação
     *
     * For any MusicVideoInput with status = 'published', create() must throw
     * ValidationException because a brand-new record has no artist relationships
     * yet.  This holds regardless of the title content.
     */
    public function testCreateWithPublishedStatusAlwaysThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // Generate non-empty strings for the pt-BR title.
                Generator\string(),
            )
            ->then(function (string $rawTitle): void {
                // Ensure the title is non-empty (required field).
                $title = trim($rawTitle);
                if ($title === '') {
                    $title = 'Título Padrão';
                }

                $input = new MusicVideoInput(
                    titlePtBr: $title,
                    status:    'published',
                );

                $service = $this->buildServiceWithNoArtists();

                $thrown = false;
                try {
                    $service->create($input, userId: 1);
                } catch (ValidationException $e) {
                    $thrown = true;
                    $this->assertTrue(
                        $e->hasError('status'),
                        "ValidationException must identify the 'status' field when publishing without an artist.",
                    );
                }

                $this->assertTrue(
                    $thrown,
                    "Expected ValidationException when creating a published MusicVideo without an artist.",
                );
            });
    }

    /**
     * **Validates: Requirements 1.3**
     *
     * Property 2 (inverse): For any MusicVideoInput with status = 'draft' or
     * 'pending', create() must NOT throw a ValidationException due to missing
     * artist — the artist requirement only applies to 'published' status.
     *
     * @dataProvider nonPublishedStatusProvider
     */
    public function testCreateWithNonPublishedStatusNeverThrowsDueToMissingArtist(string $status): void
    {
        $this
            ->limitTo(50)
            ->forAll(
                Generator\string(),
            )
            ->then(function (string $rawTitle) use ($status): void {
                $title = trim($rawTitle);
                if ($title === '') {
                    $title = 'Título Padrão';
                }

                $input = new MusicVideoInput(
                    titlePtBr: $title,
                    status:    $status,
                );

                $service = $this->buildServiceWithNoArtists();

                $artistValidationThrown = false;
                try {
                    $service->create($input, userId: 1);
                } catch (ValidationException $e) {
                    // Only fail the property if the exception is about the artist/status rule.
                    if ($e->hasError('status')) {
                        $artistValidationThrown = true;
                    }
                } catch (\Throwable) {
                    // Other exceptions (e.g. RuntimeException from wp_insert_post mock)
                    // are acceptable — we only care that no artist-related
                    // ValidationException is thrown.
                }

                $this->assertFalse(
                    $artistValidationThrown,
                    "create() must not throw a status/artist ValidationException for status='{$status}'.",
                );
            });
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonPublishedStatusProvider(): array
    {
        return [
            'draft'   => ['draft'],
            'pending' => ['pending'],
        ];
    }

    // =========================================================================
    // Property 3 — Round-trip de Locale em Títulos (Task 3.8)
    // =========================================================================

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * Property 3a: For any Music Video row with both title_pt_br and title_en_us
     * set to non-empty strings, TranslationService::getTitle() with locale 'pt-BR'
     * must return title_pt_br, and with locale 'en-US' must return title_en_us.
     */
    public function testGetTitleWithBothLocalesSetReturnsCorrectTitle(): void
    {
        $translator = new TranslationService();

        $this
            ->limitTo(100)
            ->forAll(
                // Generate two independent non-empty strings for the two locale titles.
                Generator\string(),
                Generator\string(),
            )
            ->then(function (string $rawPtBr, string $rawEnUs) use ($translator): void {
                $titlePtBr = trim($rawPtBr);
                $titleEnUs = trim($rawEnUs);

                // Skip degenerate cases where both titles are empty.
                if ($titlePtBr === '' && $titleEnUs === '') {
                    $this->addToAssertionCount(1);
                    return;
                }

                // Ensure at least the pt-BR title is non-empty (it is the primary).
                if ($titlePtBr === '') {
                    $titlePtBr = 'Título PT';
                }
                if ($titleEnUs === '') {
                    $titleEnUs = 'Title EN';
                }

                // Build a row object as the repository would return it.
                $row = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => $titleEnUs,
                ];

                // pt-BR locale must return title_pt_br.
                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($row, 'pt-BR'),
                    "getTitle() with 'pt-BR' must return title_pt_br.",
                );

                // en-US locale must return title_en_us when it is set.
                $this->assertSame(
                    $titleEnUs,
                    $translator->getTitle($row, 'en-US'),
                    "getTitle() with 'en-US' must return title_en_us when it is set.",
                );
            });
    }

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * Property 3b: For any Music Video row where title_en_us is null (or empty),
     * TranslationService::getTitle() with locale 'en-US' must fall back to
     * title_pt_br.
     */
    public function testGetTitleWithNullEnUsFallsBackToPtBr(): void
    {
        $translator = new TranslationService();

        $this
            ->limitTo(100)
            ->forAll(
                Generator\string(),
            )
            ->then(function (string $rawPtBr) use ($translator): void {
                $titlePtBr = trim($rawPtBr);

                if ($titlePtBr === '') {
                    $titlePtBr = 'Título PT Fallback';
                }

                // Row with title_en_us explicitly null — fallback must apply.
                $rowNull = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => null,
                ];

                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($rowNull, 'en-US'),
                    "getTitle() with 'en-US' must fall back to title_pt_br when title_en_us is null.",
                );

                // Row with title_en_us as empty string — fallback must also apply.
                $rowEmpty = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => '',
                ];

                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($rowEmpty, 'en-US'),
                    "getTitle() with 'en-US' must fall back to title_pt_br when title_en_us is empty.",
                );
            });
    }

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * Property 3c: For any Music Video row, requesting the title with locale
     * 'pt-BR' must always return title_pt_br (never the en-US value), even when
     * title_en_us is set.
     */
    public function testGetTitleWithPtBrLocaleAlwaysReturnsPtBrTitle(): void
    {
        $translator = new TranslationService();

        $this
            ->limitTo(100)
            ->forAll(
                Generator\string(),
                Generator\string(),
            )
            ->then(function (string $rawPtBr, string $rawEnUs) use ($translator): void {
                $titlePtBr = trim($rawPtBr);
                $titleEnUs = trim($rawEnUs);

                if ($titlePtBr === '') {
                    $titlePtBr = 'Título PT';
                }

                $row = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => $titleEnUs !== '' ? $titleEnUs : null,
                ];

                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($row, 'pt-BR'),
                    "getTitle() with 'pt-BR' must always return title_pt_br.",
                );
            });
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Build a MusicVideoService with mocked dependencies where RelationshipRepository
     * always returns an empty array (no artists associated).
     *
     * The MusicVideoRepository mock is configured to return a fake post ID from
     * save() so that the service can proceed past the repository call.
     * The CacheManager and AuditLogger mocks are no-ops.
     *
     * WordPress functions (wp_insert_post, wp_delete_post, is_wp_error) are
     * stubbed via WP_Mock; sanitize_title is provided by the test bootstrap.
     */
    private function buildServiceWithNoArtists(): MusicVideoService
    {
        // Mock MusicVideoRepository — save() returns 0 to trigger the rollback
        // path, but we only care about the ValidationException thrown before save().
        $mvRepo = $this->createMock(MusicVideoRepository::class);
        $mvRepo->method('save')->willReturn(0);

        // Mock RelationshipRepository — findByMusicVideo() returns empty array
        // (no artists), which is the condition under test for Property 2.
        $relRepo = $this->createMock(RelationshipRepository::class);
        $relRepo->method('findByMusicVideo')->willReturn([]);

        // Mock CacheManager — no-op.
        $cache = $this->createMock(CacheManager::class);
        $cache->method('get')->willReturn(null);
        $cache->method('set')->willReturn(true);
        $cache->method('remember')->willReturnCallback(
            static fn (string $key, string $group, int $ttl, callable $cb) => $cb(),
        );

        // Mock AuditLogger — no-op.
        $audit = $this->createMock(AuditLogger::class);

        // Stub WordPress functions used by MusicVideoService::create().
        \WP_Mock::userFunction('wp_insert_post', [
            'return' => 1,
        ]);
        \WP_Mock::userFunction('is_wp_error', [
            'return' => false,
        ]);
        \WP_Mock::userFunction('wp_delete_post', [
            'return' => true,
        ]);

        return new MusicVideoService($mvRepo, $relRepo, $cache, $audit);
    }
}

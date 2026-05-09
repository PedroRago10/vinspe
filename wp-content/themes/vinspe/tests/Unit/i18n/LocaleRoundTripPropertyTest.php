<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\i18n;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\i18n\Services\TranslationService;

/**
 * Property-based tests for TranslationService locale round-trip.
 *
 * **Validates: Requirements 10.6**
 *
 * Property 3: Round-trip de Locale em Titulos
 *   - For any title_pt_br and title_en_us (non-empty strings), getTitle() with
 *     locale='pt-BR' always returns title_pt_br.
 *   - For any title_pt_br and title_en_us (non-empty strings), getTitle() with
 *     locale='en-US' always returns title_en_us.
 *   - When title_en_us is null (or empty), getTitle() with locale='en-US'
 *     falls back to title_pt_br.
 */
final class LocaleRoundTripPropertyTest extends TestCase
{
    use TestTrait;

    private TranslationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new TranslationService();
    }

    // -------------------------------------------------------------------------
    // Property 3a — pt-BR locale always returns title_pt_br
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 10.6**
     *
     * For any non-empty title_pt_br and title_en_us strings, requesting
     * locale='pt-BR' must return exactly title_pt_br.
     */
    public function testPtBrLocaleAlwaysReturnsPtBrTitle(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\string(),
                Generator\string(),
            )
            ->when(
                fn (string $ptBr, string $enUs): bool =>
                    $ptBr !== '' && $enUs !== '',
            )
            ->then(function (string $ptBr, string $enUs): void {
                $row = [
                    'title_pt_br' => $ptBr,
                    'title_en_us' => $enUs,
                ];

                $result = $this->service->getTitle($row, 'pt-BR');

                $this->assertSame(
                    $ptBr,
                    $result,
                    "getTitle() with locale='pt-BR' must return title_pt_br.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3b — en-US locale returns title_en_us when set
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 10.6**
     *
     * For any non-empty title_pt_br and title_en_us strings, requesting
     * locale='en-US' must return exactly title_en_us.
     */
    public function testEnUsLocaleAlwaysReturnsEnUsTitle(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\string(),
                Generator\string(),
            )
            ->when(
                fn (string $ptBr, string $enUs): bool =>
                    $ptBr !== '' && $enUs !== '',
            )
            ->then(function (string $ptBr, string $enUs): void {
                $row = [
                    'title_pt_br' => $ptBr,
                    'title_en_us' => $enUs,
                ];

                $result = $this->service->getTitle($row, 'en-US');

                $this->assertSame(
                    $enUs,
                    $result,
                    "getTitle() with locale='en-US' must return title_en_us.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3c — en-US falls back to title_pt_br when title_en_us is null
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 10.6**
     *
     * When title_en_us is null, getTitle() with locale='en-US' must fall back
     * to title_pt_br for any non-empty title_pt_br string.
     */
    public function testEnUsLocaleWithNullEnUsFallsBackToPtBr(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\string(),
            )
            ->when(
                fn (string $ptBr): bool => $ptBr !== '',
            )
            ->then(function (string $ptBr): void {
                $row = [
                    'title_pt_br' => $ptBr,
                    'title_en_us' => null,
                ];

                $result = $this->service->getTitle($row, 'en-US');

                $this->assertSame(
                    $ptBr,
                    $result,
                    "getTitle() with locale='en-US' and null title_en_us must fall back to title_pt_br.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3d — en-US falls back to title_pt_br when title_en_us is empty
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 10.6**
     *
     * When title_en_us is an empty string, getTitle() with locale='en-US'
     * must fall back to title_pt_br for any non-empty title_pt_br string.
     */
    public function testEnUsLocaleWithEmptyEnUsFallsBackToPtBr(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                Generator\string(),
            )
            ->when(
                fn (string $ptBr): bool => $ptBr !== '',
            )
            ->then(function (string $ptBr): void {
                $row = [
                    'title_pt_br' => $ptBr,
                    'title_en_us' => '',
                ];

                $result = $this->service->getTitle($row, 'en-US');

                $this->assertSame(
                    $ptBr,
                    $result,
                    "getTitle() with locale='en-US' and empty title_en_us must fall back to title_pt_br.",
                );
            });
    }
}

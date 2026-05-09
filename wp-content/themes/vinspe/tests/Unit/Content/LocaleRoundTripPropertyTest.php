<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Content;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\i18n\Services\TranslationService;

/**
 * Property-based test: Round-trip de Locale em Títulos.
 *
 * **Validates: Requirements 1.10, 10.6**
 *
 * Property 3: For any MusicVideo row with title_pt_br and title_en_us set,
 *   - retrieving with locale 'pt-BR' returns title_pt_br
 *   - retrieving with locale 'en-US' returns title_en_us
 *   - when title_en_us is null, 'en-US' falls back to title_pt_br
 */
final class LocaleRoundTripPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 3a — Both locales set: each locale returns its own title
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * For any row with both title_pt_br and title_en_us set to non-empty strings,
     * getTitle() with 'pt-BR' must return title_pt_br and with 'en-US' must
     * return title_en_us.
     */
    public function testBothLocalesSetReturnCorrectTitle(): void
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

                // Ensure both titles are non-empty for this property.
                if ($titlePtBr === '') {
                    $titlePtBr = 'Título PT';
                }
                if ($titleEnUs === '') {
                    $titleEnUs = 'Title EN';
                }

                $row = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => $titleEnUs,
                ];

                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($row, 'pt-BR'),
                    "getTitle('pt-BR') must return title_pt_br.",
                );

                $this->assertSame(
                    $titleEnUs,
                    $translator->getTitle($row, 'en-US'),
                    "getTitle('en-US') must return title_en_us when it is set.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3b — title_en_us is null: en-US falls back to title_pt_br
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * For any row where title_en_us is null, getTitle() with locale 'en-US'
     * must fall back to title_pt_br.
     */
    public function testNullEnUsFallsBackToPtBr(): void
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

                $row = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => null,
                ];

                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($row, 'en-US'),
                    "getTitle('en-US') must fall back to title_pt_br when title_en_us is null.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3c — title_en_us is empty string: en-US falls back to title_pt_br
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * For any row where title_en_us is an empty string, getTitle() with locale
     * 'en-US' must fall back to title_pt_br (empty string is treated as absent).
     */
    public function testEmptyEnUsFallsBackToPtBr(): void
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

                $row = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => '',
                ];

                $this->assertSame(
                    $titlePtBr,
                    $translator->getTitle($row, 'en-US'),
                    "getTitle('en-US') must fall back to title_pt_br when title_en_us is empty.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3d — pt-BR locale always returns title_pt_br regardless of en-US
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * For any row, getTitle() with locale 'pt-BR' must always return title_pt_br,
     * regardless of whether title_en_us is set or not.
     */
    public function testPtBrLocaleAlwaysReturnsPtBrTitle(): void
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
                    "getTitle('pt-BR') must always return title_pt_br.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 3e — Round-trip: storing and retrieving preserves values
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.10, 10.6**
     *
     * For any pair of non-empty locale titles, building a row and retrieving
     * each locale must return the exact value that was stored — no mutation.
     */
    public function testRoundTripPreservesExactValues(): void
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
                    $titlePtBr = 'Título PT Round-trip';
                }
                if ($titleEnUs === '') {
                    $titleEnUs = 'Title EN Round-trip';
                }

                $row = (object) [
                    'title_pt_br' => $titlePtBr,
                    'title_en_us' => $titleEnUs,
                ];

                // Round-trip: store → retrieve must be identity.
                $retrievedPtBr = $translator->getTitle($row, 'pt-BR');
                $retrievedEnUs = $translator->getTitle($row, 'en-US');

                $this->assertSame(
                    $titlePtBr,
                    $retrievedPtBr,
                    "Round-trip for 'pt-BR' must preserve the exact stored value.",
                );

                $this->assertSame(
                    $titleEnUs,
                    $retrievedEnUs,
                    "Round-trip for 'en-US' must preserve the exact stored value.",
                );
            });
    }
}

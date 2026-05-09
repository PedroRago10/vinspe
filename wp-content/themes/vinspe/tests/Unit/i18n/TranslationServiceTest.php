<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\i18n;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\i18n\Services\TranslationService;

/**
 * Unit tests for TranslationService.
 *
 * Covers:
 *   - Requirement 10.6: Display content in the active locale with fallback to pt-BR.
 *   - Requirement 10.7: Store translations in locale columns without duplicating records.
 *
 * Tests verify that getTitle(), getDescription(), and getField() resolve the
 * correct locale column and fall back to pt-BR when the requested locale's
 * value is absent or empty.
 */
final class TranslationServiceTest extends TestCase
{
    private TranslationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new TranslationService();
    }

    // =========================================================================
    // getTitle() — array rows
    // =========================================================================

    /**
     * getTitle() returns the pt-BR title when locale='pt-BR'.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsPtBrTitleForPtBrLocale(): void
    {
        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $this->assertSame('Título em Português', $this->service->getTitle($row, 'pt-BR'));
    }

    /**
     * getTitle() returns the en-US title when locale='en-US' and title_en_us is set.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsEnUsTitleForEnUsLocaleWhenSet(): void
    {
        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $this->assertSame('Title in English', $this->service->getTitle($row, 'en-US'));
    }

    /**
     * getTitle() falls back to pt-BR when locale='en-US' and title_en_us is null.
     *
     * Requirement 10.6
     */
    public function testGetTitleFallsBackToPtBrWhenEnUsTitleIsNull(): void
    {
        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => null,
        ];

        $this->assertSame('Título em Português', $this->service->getTitle($row, 'en-US'));
    }

    /**
     * getTitle() falls back to pt-BR when locale='en-US' and title_en_us is empty string.
     *
     * Requirement 10.6
     */
    public function testGetTitleFallsBackToPtBrWhenEnUsTitleIsEmpty(): void
    {
        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => '',
        ];

        $this->assertSame('Título em Português', $this->service->getTitle($row, 'en-US'));
    }

    /**
     * getTitle() returns empty string when both locale columns are absent.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsEmptyStringWhenBothColumnsAbsent(): void
    {
        $this->assertSame('', $this->service->getTitle([], 'en-US'));
    }

    /**
     * getTitle() returns empty string when both locale columns are null.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsEmptyStringWhenBothColumnsAreNull(): void
    {
        $row = [
            'title_pt_br' => null,
            'title_en_us' => null,
        ];

        $this->assertSame('', $this->service->getTitle($row, 'en-US'));
    }

    /**
     * getTitle() uses pt-BR as default locale when no locale argument is given.
     *
     * Requirement 10.6
     */
    public function testGetTitleUsesPtBrAsDefaultLocale(): void
    {
        $row = [
            'title_pt_br' => 'Título Padrão',
            'title_en_us' => 'Default Title',
        ];

        $this->assertSame('Título Padrão', $this->service->getTitle($row));
    }

    // =========================================================================
    // getTitle() — object rows
    // =========================================================================

    /**
     * getTitle() works with object rows (stdClass) as well as arrays.
     *
     * Requirement 10.6
     */
    public function testGetTitleWorksWithObjectRow(): void
    {
        $row = (object) [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => null,
        ];

        $this->assertSame('Título em Português', $this->service->getTitle($row, 'en-US'));
    }

    /**
     * getTitle() returns the en-US title from an object row when available.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsEnUsTitleFromObjectRow(): void
    {
        $row = (object) [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $this->assertSame('Title in English', $this->service->getTitle($row, 'en-US'));
    }

    // =========================================================================
    // getDescription() — fallback behaviour
    // =========================================================================

    /**
     * getDescription() returns the pt-BR description for pt-BR locale.
     *
     * Requirement 10.6
     */
    public function testGetDescriptionReturnsPtBrDescriptionForPtBrLocale(): void
    {
        $row = [
            'description_pt_br' => 'Descrição em Português',
            'description_en_us' => 'Description in English',
        ];

        $this->assertSame('Descrição em Português', $this->service->getDescription($row, 'pt-BR'));
    }

    /**
     * getDescription() returns the en-US description when available.
     *
     * Requirement 10.6
     */
    public function testGetDescriptionReturnsEnUsDescriptionWhenAvailable(): void
    {
        $row = [
            'description_pt_br' => 'Descrição em Português',
            'description_en_us' => 'Description in English',
        ];

        $this->assertSame('Description in English', $this->service->getDescription($row, 'en-US'));
    }

    /**
     * getDescription() falls back to pt-BR when en-US description is null.
     *
     * Requirement 10.6
     */
    public function testGetDescriptionFallsBackToPtBrWhenEnUsIsNull(): void
    {
        $row = [
            'description_pt_br' => 'Descrição em Português',
            'description_en_us' => null,
        ];

        $this->assertSame('Descrição em Português', $this->service->getDescription($row, 'en-US'));
    }

    /**
     * getDescription() returns empty string when both columns are absent.
     *
     * Requirement 10.6
     */
    public function testGetDescriptionReturnsEmptyStringWhenBothColumnsAbsent(): void
    {
        $this->assertSame('', $this->service->getDescription([], 'en-US'));
    }

    // =========================================================================
    // getField() — arbitrary field names
    // =========================================================================

    /**
     * getField() resolves an arbitrary field name with the correct locale suffix.
     *
     * Requirement 10.7
     */
    public function testGetFieldResolvesArbitraryFieldWithLocale(): void
    {
        $row = [
            'subtitle_pt_br' => 'Subtítulo PT',
            'subtitle_en_us' => 'Subtitle EN',
        ];

        $this->assertSame('Subtitle EN', $this->service->getField($row, 'subtitle', 'en-US'));
        $this->assertSame('Subtítulo PT', $this->service->getField($row, 'subtitle', 'pt-BR'));
    }

    /**
     * getField() falls back to pt-BR for an arbitrary field when en-US is absent.
     *
     * Requirement 10.6
     */
    public function testGetFieldFallsBackToPtBrForArbitraryField(): void
    {
        $row = [
            'subtitle_pt_br' => 'Subtítulo PT',
            'subtitle_en_us' => null,
        ];

        $this->assertSame('Subtítulo PT', $this->service->getField($row, 'subtitle', 'en-US'));
    }

    /**
     * getField() returns empty string when both locale columns are absent.
     *
     * Requirement 10.6
     */
    public function testGetFieldReturnsEmptyStringWhenBothColumnsAbsent(): void
    {
        $this->assertSame('', $this->service->getField([], 'nonexistent', 'en-US'));
    }

    // =========================================================================
    // normalizeLocale() — column suffix mapping
    // =========================================================================

    /**
     * normalizeLocale() maps 'pt-BR' to 'pt_br'.
     *
     * Requirement 10.7
     */
    public function testNormalizeLocaleMapsPtBrToPtBrSuffix(): void
    {
        $this->assertSame('pt_br', $this->service->normalizeLocale('pt-BR'));
    }

    /**
     * normalizeLocale() maps 'en-US' to 'en_us'.
     *
     * Requirement 10.7
     */
    public function testNormalizeLocaleMapsEnUsToEnUsSuffix(): void
    {
        $this->assertSame('en_us', $this->service->normalizeLocale('en-US'));
    }

    /**
     * normalizeLocale() applies best-effort normalisation for unknown locales.
     *
     * Requirement 10.7
     */
    public function testNormalizeLocaleAppliesBestEffortForUnknownLocale(): void
    {
        $this->assertSame('fr_fr', $this->service->normalizeLocale('fr-FR'));
    }

    // =========================================================================
    // DEFAULT_LOCALE constant
    // =========================================================================

    /**
     * DEFAULT_LOCALE must be 'pt-BR'.
     *
     * Requirement 10.6
     */
    public function testDefaultLocaleIsPtBr(): void
    {
        $this->assertSame('pt-BR', TranslationService::DEFAULT_LOCALE);
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\i18n;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\i18n\Services\LocaleDetector;
use Vinspe\Modules\i18n\Services\TranslationService;

/**
 * Unit tests for LocaleDetector and TranslationService.
 *
 * Covers:
 *  - Requirement 10.1: Detect preferred language from Accept-Language header.
 *  - Requirement 10.6: Display content in the active locale with fallback to pt-BR.
 */
final class i18nServicesTest extends TestCase
{
    // =========================================================================
    // LocaleDetector
    // =========================================================================

    /**
     * detect() returns 'pt-BR' when Accept-Language is 'pt-BR,pt;q=0.9'.
     *
     * Requirement 10.1
     */
    public function testDetectReturnsPtBrForPtBrAcceptLanguage(): void
    {
        // Isolate from user meta and URL by ensuring no logged-in user and
        // no URL prefix, then inject the header via $_SERVER.
        $detector = new LocaleDetector();

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt-BR,pt;q=0.9';
        unset($_SERVER['REQUEST_URI']);

        // Stub WordPress functions used inside detect().
        \WP_Mock::userFunction('get_current_user_id', ['return' => 0]);
        \WP_Mock::userFunction('sanitize_text_field', [
            'return_arg' => 0,
        ]);
        \WP_Mock::userFunction('wp_unslash', [
            'return_arg' => 0,
        ]);

        $locale = $detector->detect();

        $this->assertSame('pt-BR', $locale);
    }

    /**
     * detect() returns 'en-US' when Accept-Language is 'en-US,en;q=0.9'.
     *
     * Requirement 10.1
     */
    public function testDetectReturnsEnUsForEnUsAcceptLanguage(): void
    {
        $detector = new LocaleDetector();

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
        unset($_SERVER['REQUEST_URI']);

        \WP_Mock::userFunction('get_current_user_id', ['return' => 0]);
        \WP_Mock::userFunction('sanitize_text_field', [
            'return_arg' => 0,
        ]);
        \WP_Mock::userFunction('wp_unslash', [
            'return_arg' => 0,
        ]);

        $locale = $detector->detect();

        $this->assertSame('en-US', $locale);
    }

    /**
     * detect() falls back to 'pt-BR' when Accept-Language is unknown.
     *
     * Requirement 10.1
     */
    public function testDetectFallsBackToPtBrForUnknownAcceptLanguage(): void
    {
        $detector = new LocaleDetector();

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-FR,fr;q=0.9';
        unset($_SERVER['REQUEST_URI']);

        \WP_Mock::userFunction('get_current_user_id', ['return' => 0]);
        \WP_Mock::userFunction('sanitize_text_field', [
            'return_arg' => 0,
        ]);
        \WP_Mock::userFunction('wp_unslash', [
            'return_arg' => 0,
        ]);

        $locale = $detector->detect();

        $this->assertSame('pt-BR', $locale);
    }

    // =========================================================================
    // TranslationService
    // =========================================================================

    /**
     * getTitle() returns the pt-BR title when locale='pt-BR'.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsPtBrTitleForPtBrLocale(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $result = $service->getTitle($row, 'pt-BR');

        $this->assertSame('Título em Português', $result);
    }

    /**
     * getTitle() returns the en-US title when locale='en-US' and title_en_us is set.
     *
     * Requirement 10.6
     */
    public function testGetTitleReturnsEnUsTitleForEnUsLocaleWhenSet(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $result = $service->getTitle($row, 'en-US');

        $this->assertSame('Title in English', $result);
    }

    /**
     * getTitle() falls back to pt-BR title when locale='en-US' and title_en_us is null.
     *
     * Requirement 10.6
     */
    public function testGetTitleFallsBackToPtBrWhenEnUsTitleIsNull(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => null,
        ];

        $result = $service->getTitle($row, 'en-US');

        $this->assertSame('Título em Português', $result);
    }

    // =========================================================================
    // Teardown — clean up $_SERVER entries injected during tests
    // =========================================================================

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE'], $_SERVER['REQUEST_URI']);
        \WP_Mock::tearDown();
        parent::tearDown();
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\i18n;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\i18n\Services\LocaleDetector;
use Vinspe\Modules\i18n\Services\TranslationService;
use WP_Mock;

/**
 * Unit tests for LocaleDetector and TranslationService locale fallback.
 *
 * Covers:
 *   - Requirement 10.1: Detect preferred language from Accept-Language header.
 *   - Requirement 10.2: Use registered user's stored locale preference.
 *   - Requirement 10.6: Display content in the active locale with fallback to pt-BR.
 */
final class LocaleDetectorTest extends TestCase
{
    private LocaleDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        WP_Mock::setUp();
        $this->detector = new LocaleDetector();
    }

    protected function tearDown(): void
    {
        unset(
            $_SERVER['HTTP_ACCEPT_LANGUAGE'],
            $_SERVER['REQUEST_URI'],
        );
        WP_Mock::tearDown();
        parent::tearDown();
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Stub the WordPress functions that LocaleDetector::detect() calls.
     * Sets up no logged-in user (userId = 0) and passthrough for sanitize/unslash.
     */
    private function stubNoLoggedInUser(): void
    {
        WP_Mock::userFunction('get_current_user_id', ['return' => 0]);
        WP_Mock::userFunction('sanitize_text_field', ['return_arg' => 0]);
        WP_Mock::userFunction('wp_unslash', ['return_arg' => 0]);
    }

    /**
     * Stub a logged-in user with a specific locale preference.
     */
    private function stubLoggedInUserWithLocale(int $userId, string $locale): void
    {
        WP_Mock::userFunction('get_current_user_id', ['return' => $userId]);
        WP_Mock::userFunction('get_user_meta', [
            'args'   => [$userId, 'vinspe_locale', true],
            'return' => $locale,
        ]);
        WP_Mock::userFunction('sanitize_text_field', ['return_arg' => 0]);
        WP_Mock::userFunction('wp_unslash', ['return_arg' => 0]);
    }

    // =========================================================================
    // detect() — Accept-Language header (Requirement 10.1)
    // =========================================================================

    /**
     * detect() returns 'pt-BR' when Accept-Language is 'pt-BR,pt;q=0.9'.
     *
     * Requirement 10.1
     */
    public function testDetectReturnsPtBrForPtBrAcceptLanguageHeader(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt-BR,pt;q=0.9';

        $this->assertSame('pt-BR', $this->detector->detect());
    }

    /**
     * detect() returns 'en-US' when Accept-Language is 'en-US,en;q=0.9'.
     *
     * Requirement 10.1
     */
    public function testDetectReturnsEnUsForEnUsAcceptLanguageHeader(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';

        $this->assertSame('en-US', $this->detector->detect());
    }

    /**
     * detect() returns 'en-US' when Accept-Language is just 'en' (partial tag).
     *
     * Requirement 10.1
     */
    public function testDetectReturnsEnUsForPartialEnTag(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en';

        $this->assertSame('en-US', $this->detector->detect());
    }

    /**
     * detect() returns 'pt-BR' when Accept-Language is just 'pt' (partial tag).
     *
     * Requirement 10.1
     */
    public function testDetectReturnsPtBrForPartialPtTag(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt';

        $this->assertSame('pt-BR', $this->detector->detect());
    }

    /**
     * detect() respects quality factors: higher q-value wins.
     * 'fr-FR;q=0.9,en-US;q=0.8' — neither is supported, falls back to pt-BR.
     *
     * Requirement 10.1
     */
    public function testDetectFallsBackToPtBrWhenNoSupportedLocaleInHeader(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-FR,fr;q=0.9';

        $this->assertSame('pt-BR', $this->detector->detect());
    }

    /**
     * detect() returns 'pt-BR' when Accept-Language header is absent.
     *
     * Requirement 10.1
     */
    public function testDetectFallsBackToPtBrWhenNoAcceptLanguageHeader(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI'], $_SERVER['HTTP_ACCEPT_LANGUAGE']);

        $this->assertSame('pt-BR', $this->detector->detect());
    }

    /**
     * detect() picks the highest-quality supported locale from a mixed header.
     * 'fr-FR;q=1.0,en-US;q=0.8,pt-BR;q=0.5' → 'en-US' (first supported).
     *
     * Requirement 10.1
     */
    public function testDetectPicksHighestQualitySupportedLocale(): void
    {
        $this->stubNoLoggedInUser();
        unset($_SERVER['REQUEST_URI']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-FR,en-US;q=0.8,pt-BR;q=0.5';

        $this->assertSame('en-US', $this->detector->detect());
    }

    // =========================================================================
    // detect() — URL prefix (Requirement 10.1)
    // =========================================================================

    /**
     * detect() returns 'pt-BR' when REQUEST_URI starts with /pt-br/.
     *
     * Requirement 10.1
     */
    public function testDetectReturnsPtBrForPtBrUrlPrefix(): void
    {
        $this->stubNoLoggedInUser();
        $_SERVER['REQUEST_URI']          = '/pt-br/musicas/';
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US'; // header would say en-US, but URL wins

        $this->assertSame('pt-BR', $this->detector->detect());
    }

    /**
     * detect() returns 'en-US' when REQUEST_URI starts with /en/.
     *
     * Requirement 10.1
     */
    public function testDetectReturnsEnUsForEnUrlPrefix(): void
    {
        $this->stubNoLoggedInUser();
        $_SERVER['REQUEST_URI']          = '/en/music-videos/';
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt-BR'; // header would say pt-BR, but URL wins

        $this->assertSame('en-US', $this->detector->detect());
    }

    /**
     * detect() returns 'en-US' for the exact path /en (no trailing slash).
     *
     * Requirement 10.1
     */
    public function testDetectReturnsEnUsForEnUrlPrefixWithoutTrailingSlash(): void
    {
        $this->stubNoLoggedInUser();
        $_SERVER['REQUEST_URI'] = '/en';
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);

        $this->assertSame('en-US', $this->detector->detect());
    }

    /**
     * detect() falls back to Accept-Language when URL has no recognised prefix.
     *
     * Requirement 10.1
     */
    public function testDetectFallsBackToHeaderWhenUrlHasNoPrefix(): void
    {
        $this->stubNoLoggedInUser();
        $_SERVER['REQUEST_URI']          = '/musicas/';
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US';

        $this->assertSame('en-US', $this->detector->detect());
    }

    // =========================================================================
    // detect() — user preference (Requirement 10.2)
    // =========================================================================

    /**
     * detect() returns the user's stored locale preference when logged in,
     * even if the URL prefix and Accept-Language header say otherwise.
     *
     * Requirement 10.2
     */
    public function testDetectReturnsUserPreferenceOverUrlAndHeader(): void
    {
        $this->stubLoggedInUserWithLocale(42, 'en-US');
        $_SERVER['REQUEST_URI']          = '/pt-br/musicas/';
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt-BR';

        $this->assertSame('en-US', $this->detector->detect());
    }

    /**
     * detect() returns 'pt-BR' when the user's stored preference is 'pt-BR'.
     *
     * Requirement 10.2
     */
    public function testDetectReturnsPtBrFromUserPreference(): void
    {
        $this->stubLoggedInUserWithLocale(7, 'pt-BR');
        $_SERVER['REQUEST_URI']          = '/en/music-videos/';
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US';

        $this->assertSame('pt-BR', $this->detector->detect());
    }

    /**
     * detect() falls back to URL/header when the user's stored preference is
     * an unsupported locale.
     *
     * Requirement 10.2
     */
    public function testDetectFallsBackToUrlWhenUserPreferenceIsUnsupported(): void
    {
        // User has an unsupported locale stored.
        WP_Mock::userFunction('get_current_user_id', ['return' => 5]);
        WP_Mock::userFunction('get_user_meta', [
            'args'   => [5, 'vinspe_locale', true],
            'return' => 'fr-FR',
        ]);
        WP_Mock::userFunction('sanitize_text_field', ['return_arg' => 0]);
        WP_Mock::userFunction('wp_unslash', ['return_arg' => 0]);

        $_SERVER['REQUEST_URI'] = '/en/music-videos/';
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);

        $this->assertSame('en-US', $this->detector->detect());
    }

    // =========================================================================
    // detectFromAcceptLanguage() — direct unit tests
    // =========================================================================

    /**
     * detectFromAcceptLanguage() returns null for an empty string.
     */
    public function testDetectFromAcceptLanguageReturnsNullForEmptyString(): void
    {
        $this->assertNull($this->detector->detectFromAcceptLanguage(''));
    }

    /**
     * detectFromAcceptLanguage() returns 'pt-BR' for 'pt-BR'.
     *
     * Requirement 10.1
     */
    public function testDetectFromAcceptLanguageReturnsPtBrForExactMatch(): void
    {
        $this->assertSame('pt-BR', $this->detector->detectFromAcceptLanguage('pt-BR'));
    }

    /**
     * detectFromAcceptLanguage() returns 'en-US' for 'en-US'.
     *
     * Requirement 10.1
     */
    public function testDetectFromAcceptLanguageReturnsEnUsForExactMatch(): void
    {
        $this->assertSame('en-US', $this->detector->detectFromAcceptLanguage('en-US'));
    }

    /**
     * detectFromAcceptLanguage() returns null when no supported locale matches.
     *
     * Requirement 10.1
     */
    public function testDetectFromAcceptLanguageReturnsNullWhenNoMatch(): void
    {
        $this->assertNull($this->detector->detectFromAcceptLanguage('fr-FR,de;q=0.8'));
    }

    // =========================================================================
    // detectFromUrl() — direct unit tests
    // =========================================================================

    /**
     * detectFromUrl() returns null for an empty string.
     */
    public function testDetectFromUrlReturnsNullForEmptyString(): void
    {
        $this->assertNull($this->detector->detectFromUrl(''));
    }

    /**
     * detectFromUrl() returns 'pt-BR' for '/pt-br/'.
     */
    public function testDetectFromUrlReturnsPtBrForPtBrPrefix(): void
    {
        $this->assertSame('pt-BR', $this->detector->detectFromUrl('/pt-br/'));
    }

    /**
     * detectFromUrl() returns 'en-US' for '/en/'.
     */
    public function testDetectFromUrlReturnsEnUsForEnPrefix(): void
    {
        $this->assertSame('en-US', $this->detector->detectFromUrl('/en/'));
    }

    /**
     * detectFromUrl() returns null for a path without a recognised prefix.
     */
    public function testDetectFromUrlReturnsNullForUnrecognisedPrefix(): void
    {
        $this->assertNull($this->detector->detectFromUrl('/fr/musiques/'));
    }

    /**
     * detectFromUrl() strips query strings before matching.
     */
    public function testDetectFromUrlStripsQueryString(): void
    {
        $this->assertSame('en-US', $this->detector->detectFromUrl('/en/music-videos/?page=2'));
    }

    // =========================================================================
    // TranslationService — fallback to pt-BR (Requirement 10.6)
    // =========================================================================

    /**
     * TranslationService::getTitle() falls back to pt-BR when en-US translation
     * is null.
     *
     * Requirement 10.6
     */
    public function testTranslationServiceFallsBackToPtBrWhenEnUsTitleIsNull(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => null,
        ];

        $this->assertSame('Título em Português', $service->getTitle($row, 'en-US'));
    }

    /**
     * TranslationService::getTitle() falls back to pt-BR when en-US translation
     * is an empty string.
     *
     * Requirement 10.6
     */
    public function testTranslationServiceFallsBackToPtBrWhenEnUsTitleIsEmpty(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => '',
        ];

        $this->assertSame('Título em Português', $service->getTitle($row, 'en-US'));
    }

    /**
     * TranslationService::getTitle() returns the en-US title when it exists.
     *
     * Requirement 10.6
     */
    public function testTranslationServiceReturnsEnUsTitleWhenAvailable(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $this->assertSame('Title in English', $service->getTitle($row, 'en-US'));
    }

    /**
     * TranslationService::getTitle() returns the pt-BR title for pt-BR locale.
     *
     * Requirement 10.6
     */
    public function testTranslationServiceReturnsPtBrTitleForPtBrLocale(): void
    {
        $service = new TranslationService();

        $row = [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => 'Title in English',
        ];

        $this->assertSame('Título em Português', $service->getTitle($row, 'pt-BR'));
    }

    /**
     * TranslationService::getTitle() returns empty string when both columns
     * are absent.
     *
     * Requirement 10.6
     */
    public function testTranslationServiceReturnsEmptyStringWhenBothColumnsAbsent(): void
    {
        $service = new TranslationService();

        $row = [];

        $this->assertSame('', $service->getTitle($row, 'en-US'));
    }

    /**
     * TranslationService::getTitle() works with object rows as well as arrays.
     *
     * Requirement 10.6
     */
    public function testTranslationServiceWorksWithObjectRow(): void
    {
        $service = new TranslationService();

        $row = (object) [
            'title_pt_br' => 'Título em Português',
            'title_en_us' => null,
        ];

        $this->assertSame('Título em Português', $service->getTitle($row, 'en-US'));
    }
}

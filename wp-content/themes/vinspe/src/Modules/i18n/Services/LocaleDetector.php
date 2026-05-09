<?php

declare(strict_types=1);

namespace Vinspe\Modules\i18n\Services;

/**
 * Locale detection service.
 *
 * Determines the active locale for the current request by evaluating
 * the following sources in priority order:
 *
 *   1. Registered user preference  — stored in user meta `vinspe_locale`.
 *   2. URL prefix                  — /pt-br/ → pt-BR, /en/ → en-US.
 *   3. Accept-Language header      — first match against SUPPORTED_LOCALES.
 *   4. Fallback                    — DEFAULT_LOCALE ('pt-BR').
 *
 * Requirements:
 *   10.1 — Detect preferred language from Accept-Language header on first visit.
 *   10.2 — Use registered user's stored locale preference in subsequent sessions.
 */
final class LocaleDetector
{
    /** Locales supported by the platform. */
    public const SUPPORTED_LOCALES = ['pt-BR', 'en-US'];

    /** Locale used when no other source yields a supported value. */
    public const DEFAULT_LOCALE = 'pt-BR';

    /**
     * URL path prefixes mapped to their canonical locale tag.
     *
     * Keys are the lowercase path segments (without slashes) as they appear
     * in the URL; values are the corresponding BCP-47 locale tags.
     */
    public const URL_PREFIXES = [
        'pt-br' => 'pt-BR',
        'en'    => 'en-US',
    ];

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Detect and return the active locale for the current request.
     *
     * Evaluation order (first match wins):
     *   1. Registered user preference (wp user meta `vinspe_locale`).
     *   2. URL prefix (/pt-br/ or /en/).
     *   3. Accept-Language HTTP header.
     *   4. DEFAULT_LOCALE fallback.
     *
     * @return string A supported BCP-47 locale tag (e.g. 'pt-BR', 'en-US').
     */
    public function detect(): string
    {
        // 1. Registered user preference.
        $userId = function_exists('get_current_user_id') ? get_current_user_id() : 0;

        if ($userId > 0) {
            $userLocale = function_exists('get_user_meta')
                ? get_user_meta($userId, 'vinspe_locale', true)
                : '';

            if (is_string($userLocale) && $this->isSupported($userLocale)) {
                return $userLocale;
            }
        }

        // 2. URL prefix.
        $requestUri = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))
            : '';

        if ($requestUri !== '') {
            $fromUrl = $this->detectFromUrl($requestUri);
            if ($fromUrl !== null) {
                return $fromUrl;
            }
        }

        // 3. Accept-Language header.
        $acceptLanguage = isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE']))
            : '';

        if ($acceptLanguage !== '') {
            $fromHeader = $this->detectFromAcceptLanguage($acceptLanguage);
            if ($fromHeader !== null) {
                return $fromHeader;
            }
        }

        // 4. Fallback.
        return self::DEFAULT_LOCALE;
    }

    /**
     * Parse an Accept-Language header value and return the first locale that
     * matches a supported locale.
     *
     * The header is expected to follow RFC 7231 syntax, e.g.:
     *   'en-US,en;q=0.9,pt-BR;q=0.8'
     *
     * Matching is performed in the order the tags appear in the header (after
     * sorting by quality factor, highest first). Partial language tags (e.g.
     * 'en') are expanded to their canonical locale when unambiguous.
     *
     * @param string $header Raw value of the HTTP Accept-Language header.
     *
     * @return string|null First supported locale found, or null if none match.
     */
    public function detectFromAcceptLanguage(string $header): ?string
    {
        if ($header === '') {
            return null;
        }

        // Parse each language tag and its optional quality factor.
        $tags = $this->parseAcceptLanguageHeader($header);

        foreach ($tags as $tag) {
            // Exact match (case-insensitive normalised to canonical form).
            $normalised = $this->normaliseLocaleTag($tag);
            if ($normalised !== null) {
                return $normalised;
            }
        }

        return null;
    }

    /**
     * Inspect the URL path and return the locale indicated by its prefix.
     *
     * Recognised prefixes (defined in URL_PREFIXES):
     *   /pt-br/… → 'pt-BR'
     *   /en/…    → 'en-US'
     *
     * @param string $requestUri Value of $_SERVER['REQUEST_URI'].
     *
     * @return string|null Matched locale, or null when no prefix is found.
     */
    public function detectFromUrl(string $requestUri): ?string
    {
        if ($requestUri === '') {
            return null;
        }

        // Strip query string and fragment so we only inspect the path.
        $path = strtok($requestUri, '?#');

        if ($path === false || $path === '') {
            return null;
        }

        foreach (self::URL_PREFIXES as $prefix => $locale) {
            // Match /prefix/ at the start of the path (case-insensitive).
            if (
                stripos($path, '/' . $prefix . '/') === 0
                || strtolower($path) === '/' . $prefix
            ) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * Persist the locale preference for a registered user.
     *
     * Stores the given locale in the `vinspe_locale` user meta key so that
     * subsequent requests can retrieve it via detect() (priority 1).
     *
     * @param int    $userId WordPress user ID.
     * @param string $locale BCP-47 locale tag to store (e.g. 'pt-BR').
     *
     * @return bool True on success, false when the locale is unsupported or
     *              the meta update fails.
     */
    public function setUserLocale(int $userId, string $locale): bool
    {
        if (!$this->isSupported($locale)) {
            return false;
        }

        if (!function_exists('update_user_meta')) {
            return false;
        }

        $result = update_user_meta($userId, 'vinspe_locale', $locale);

        // update_user_meta returns false when the value is unchanged (no-op)
        // or on failure. A meta_id integer or true means success.
        return $result !== false;
    }

    /**
     * Check whether the given locale tag is supported by the platform.
     *
     * @param string $locale BCP-47 locale tag to check (e.g. 'pt-BR').
     *
     * @return bool True if the locale is in SUPPORTED_LOCALES.
     */
    public function isSupported(string $locale): bool
    {
        return in_array($locale, self::SUPPORTED_LOCALES, strict: true);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Parse an Accept-Language header into an ordered list of language tags.
     *
     * Tags are sorted by their quality factor (q-value) in descending order.
     * Tags without an explicit q-value are treated as q=1.0.
     *
     * @param string $header Raw Accept-Language header value.
     *
     * @return list<string> Language tags sorted by preference (highest first).
     */
    private function parseAcceptLanguageHeader(string $header): array
    {
        $entries = array_map('trim', explode(',', $header));
        $weighted = [];

        foreach ($entries as $entry) {
            if ($entry === '') {
                continue;
            }

            $parts = array_map('trim', explode(';', $entry));
            $tag   = $parts[0];
            $q     = 1.0;

            foreach (array_slice($parts, 1) as $param) {
                if (stripos($param, 'q=') === 0) {
                    $q = (float) substr($param, 2);
                    break;
                }
            }

            $weighted[] = ['tag' => $tag, 'q' => $q];
        }

        // Stable sort: higher q-value first; preserve original order on ties.
        usort($weighted, static fn (array $a, array $b): int => $b['q'] <=> $a['q']);

        return array_column($weighted, 'tag');
    }

    /**
     * Attempt to normalise a raw language tag to a canonical supported locale.
     *
     * Matching strategy (in order):
     *   1. Case-insensitive exact match against SUPPORTED_LOCALES.
     *   2. Prefix match: if the tag starts with the primary language subtag of
     *      a supported locale (e.g. 'en' matches 'en-US', 'pt' matches 'pt-BR').
     *
     * @param string $tag Raw language tag from the Accept-Language header.
     *
     * @return string|null Canonical locale string, or null if no match found.
     */
    private function normaliseLocaleTag(string $tag): ?string
    {
        // 1. Case-insensitive exact match.
        foreach (self::SUPPORTED_LOCALES as $locale) {
            if (strcasecmp($tag, $locale) === 0) {
                return $locale;
            }
        }

        // 2. Primary language subtag prefix match (e.g. 'en' → 'en-US').
        $primaryTag = strtolower(explode('-', $tag)[0]);

        foreach (self::SUPPORTED_LOCALES as $locale) {
            $primaryLocale = strtolower(explode('-', $locale)[0]);
            if ($primaryTag === $primaryLocale) {
                return $locale;
            }
        }

        return null;
    }
}

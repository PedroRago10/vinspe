<?php
declare(strict_types=1);

/**
 * Vinspe i18n helpers
 *
 * vinspe_lang()         — returns 'en' or 'pt'
 * vt(key, ...$args)     — translate key, optionally sprintf
 * vtp(key, n, ...$args) — translate plural key
 * vinspe_lang_url(url)  — convert current-lang URL to equivalent in other lang
 * vinspe_alternate_url()— returns current page URL in the other language
 * vinspe_home_url(path) — like home_url() but prepends /en/ when lang=en
 */

// ---------------------------------------------------------------------------
// Load translations once
// ---------------------------------------------------------------------------

/** @var array<string,string|array<string>> $VINSPE_EN_STRINGS */
global $VINSPE_EN_STRINGS;

if (empty($VINSPE_EN_STRINGS)) {
    $VINSPE_EN_STRINGS = (array) require __DIR__ . '/en.php';
}

// ---------------------------------------------------------------------------
// Language detection
// ---------------------------------------------------------------------------

function vinspe_lang(): string
{
    static $lang = null;

    if ($lang !== null) {
        return $lang;
    }

    // Check query var first (set by template_include hook)
    $fromQV = (string) get_query_var('vinspe_lang', '');
    if ($fromQV === 'en') {
        $lang = 'en';
        return $lang;
    }

    // Fallback: inspect REQUEST_URI
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $lang = (str_starts_with($uri, '/en/') || $uri === '/en') ? 'en' : 'pt';

    return $lang;
}

// ---------------------------------------------------------------------------
// Translation lookup
// ---------------------------------------------------------------------------

/**
 * Translate a key. Falls back to the key itself if not found.
 * Accepts optional sprintf arguments.
 */
function vt(string $key, mixed ...$args): string
{
    if (vinspe_lang() === 'pt') {
        // In Portuguese, keys are used as-is by the caller (PT strings live in templates)
        // This path should rarely be called — templates use vt() only for interpolation.
        // Return empty to signal "use default PT string" — callers handle this.
        return '';
    }

    global $VINSPE_EN_STRINGS;
    $str = $VINSPE_EN_STRINGS[$key] ?? '';

    if (is_array($str)) {
        // Plural form — use vtp() instead
        $str = $str[1] ?? $key;
    }

    if ($str === '') {
        return $key; // fallback: show key
    }

    return $args ? sprintf($str, ...$args) : $str;
}

/**
 * Translate with plural form.
 * @param string $key  Translation key (value must be [singular, plural])
 * @param int    $n    Count to decide singular/plural
 * @param mixed  ...$args  sprintf args (typically $n first)
 */
function vtp(string $key, int $n, mixed ...$args): string
{
    if (vinspe_lang() === 'pt') {
        return '';
    }

    global $VINSPE_EN_STRINGS;
    $forms = $VINSPE_EN_STRINGS[$key] ?? ['%d item', '%d items'];

    if (!is_array($forms)) {
        $forms = [$forms, $forms];
    }

    $str = $n === 1 ? ($forms[0] ?? '') : ($forms[1] ?? '');

    if ($str === '') {
        return $key;
    }

    $sprintfArgs = $args ?: [$n];
    return sprintf($str, ...$sprintfArgs);
}

/**
 * Helper to output: if EN → vt(key), else PT string.
 * Usage: vto('feed.title', 'Feed') — echos EN or PT string.
 */
function vto(string $key, string $pt, mixed ...$args): string
{
    if (vinspe_lang() === 'en') {
        return vt($key, ...$args);
    }
    return $args ? sprintf($pt, ...$args) : $pt;
}

/**
 * Like vto() but for plurals.
 * Usage: vtop('plural.review', $n, 'avaliação', 'avaliações', $n)
 */
function vtop(string $key, int $n, string $ptSingular, string $ptPlural, mixed ...$args): string
{
    if (vinspe_lang() === 'en') {
        return vtp($key, $n, ...$args ?: [$n]);
    }
    $ptStr = $n === 1 ? $ptSingular : $ptPlural;
    $sprintfArgs = $args ?: [$n];
    return sprintf($ptStr, ...$sprintfArgs);
}

// ---------------------------------------------------------------------------
// URL helpers
// ---------------------------------------------------------------------------

/** URL slug map PT → EN */
function vinspe_url_map(): array
{
    return [
        // Pages
        'videoclipes' => 'music-videos',
        'rankings'    => 'rankings',
        'listas'      => 'lists',
        'feed'        => 'feed',
        'contribuir'  => 'contribute',
        'pessoas'     => 'people',
        'artistas'    => 'artists',
        'diretores'   => 'directors',
        'produtoras'  => 'studios',
        // Detail prefixes
        'videoclipe'  => 'music-video',
        'artista'     => 'artist',
        'diretor'     => 'director',
        'produtora'   => 'studio',
        'lista'       => 'list',
        'perfil'      => 'profile',
        // Auth
        'entrar'           => 'login',
        'criar-conta'      => 'register',
        'recuperar-senha'  => 'forgot-password',
        'redefinir-senha'  => 'reset-password',
    ];
}

/** Reverse map EN → PT */
function vinspe_url_map_reverse(): array
{
    return array_flip(vinspe_url_map());
}

/**
 * Given a PT path like /videoclipes or /videoclipe/bad-romance,
 * return the EN path: /en/music-videos or /en/music-video/bad-romance.
 */
function vinspe_pt_to_en(string $ptPath): string
{
    // Root → /en/
    if ($ptPath === '/' || $ptPath === '') {
        return '/en/';
    }
    $ptPath = ltrim($ptPath, '/');
    $parts  = explode('/', $ptPath, 2);
    $map    = vinspe_url_map();
    $enSlug = $map[$parts[0]] ?? $parts[0];
    $rest   = isset($parts[1]) && $parts[1] !== '' ? '/' . $parts[1] : '';
    return '/en/' . $enSlug . $rest;
}

/**
 * Given an EN path like /en/music-videos or /en/music-video/bad-romance,
 * return the PT path: /videoclipes or /videoclipe/bad-romance.
 */
function vinspe_en_to_pt(string $enPath): string
{
    // /en/ or /en → root PT
    if ($enPath === '/en/' || $enPath === '/en') {
        return '/';
    }
    // Strip /en/ prefix
    $enPath = preg_replace('#^/?en/?#', '', $enPath) ?? $enPath;
    if ($enPath === '') {
        return '/';
    }
    $parts  = explode('/', $enPath, 2);
    $map    = vinspe_url_map_reverse();
    $ptSlug = $map[$parts[0]] ?? $parts[0];
    $rest   = isset($parts[1]) && $parts[1] !== '' ? '/' . $parts[1] : '';
    return '/' . $ptSlug . $rest;
}

/**
 * Like home_url() but language-aware.
 * In EN, automatically prefixes /en/ and converts slug.
 *
 * Usage:
 *   vinspe_url('/videoclipes')  → PT: http://site/videoclipes
 *                               → EN: http://site/en/music-videos
 */
function vinspe_url(string $ptPath = '/'): string
{
    if (vinspe_lang() === 'en') {
        if ($ptPath === '/') {
            return home_url('/en/');
        }
        return home_url(vinspe_pt_to_en($ptPath));
    }
    return home_url($ptPath);
}

/**
 * Returns the alternate language URL for the current page.
 * Builds the URL completely manually — bypasses ALL WordPress filters.
 */
function vinspe_alternate_url(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    // Strip query string
    $uriPath = strtok($uri, '?') ?: '/';

    // Get the raw site base (scheme + host + port) without calling home_url()
    $scheme   = is_ssl() ? 'https' : 'http';
    $host     = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $rawBase  = $scheme . '://' . $host;

    if (vinspe_lang() === 'en') {
        // EN → PT: strip /en/ prefix and convert EN slug back to PT
        $ptPath = vinspe_en_to_pt($uriPath);
        return $rawBase . $ptPath;
    }

    // PT → EN
    $enPath = vinspe_pt_to_en($uriPath);
    return $rawBase . $enPath;
}

// ---------------------------------------------------------------------------
// WordPress home_url() filter — auto-convert all links when lang=en
// ---------------------------------------------------------------------------

/**
 * Intercepts home_url() calls site-wide ONLY during template rendering.
 * Converts PT paths to /en/{en-slug} when language is EN.
 *
 * Safety gates:
 *  - Only runs during is_main_query() front-end rendering (after template_redirect)
 *  - Skips /wp-*, /en/*, admin, REST, auth paths
 *  - Skips paths with query strings or unknown PT slugs
 */
add_filter('home_url', static function (string $url, string $path, ?string $orig_scheme, ?int $blog_id): string {
    // Only intercept during actual front-end template output
    // did_action('template_redirect') ensures WP routing is fully resolved
    if (!did_action('template_redirect')) {
        return $url;
    }

    if (vinspe_lang() !== 'en') {
        return $url;
    }

    // No path or root only — skip, don't touch root
    if ($path === '' || $path === '/') {
        return $url;
    }

    // Skip paths that shouldn't be converted
    if (
        str_starts_with($path, '/wp-')       ||
        str_starts_with($path, '/en/')        ||
        str_starts_with($path, '/?')          ||
        str_starts_with($path, '#')           ||
        str_contains($path, 'wp-login')       ||
        str_contains($path, 'wp-admin')       ||
        str_contains($path, 'rest_route')
    ) {
        return $url;
    }

    // Skip query strings
    if (str_contains($path, '?') || str_contains($path, '#')) {
        return $url;
    }

    // Get the first path segment
    $ptPath  = ltrim($path, '/');
    $parts   = explode('/', $ptPath, 2);
    $segment = $parts[0];

    // Only convert known PT slugs
    $map = vinspe_url_map();
    if (!isset($map[$segment])) {
        return $url;
    }

    $enSlug = $map[$segment];
    $rest   = isset($parts[1]) && $parts[1] !== '' ? '/' . $parts[1] : '';
    $enPath = '/en/' . $enSlug . $rest;

    // Rebuild: replace just the path in the URL
    $parsed = parse_url($url);
    if ($parsed === false) {
        return $url;
    }
    $scheme = ($parsed['scheme'] ?? 'http') . '://';
    $host   = $parsed['host'] ?? '';
    $port   = isset($parsed['port']) ? ':' . $parsed['port'] : '';

    return $scheme . $host . $port . $enPath;
}, 10, 4);

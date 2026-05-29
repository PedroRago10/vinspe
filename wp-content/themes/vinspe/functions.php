<?php

declare(strict_types=1);

/**
 * Vinspe Theme — Bootstrap Principal
 *
 * Carrega o autoloader do Composer, instancia o Container de DI e
 * registra todos os módulos da plataforma.
 *
 * Requirement 13.1 — Módulos independentes por domínio.
 * Requirement 13.4 — CPTs, taxonomias e hooks registrados em Bootstrap por módulo.
 * Requirement 13.6 — Autoloading PSR-4 via Composer.
 */

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------

// i18n helpers (must load before modules so vt() is available)
require_once get_template_directory() . '/lang/helpers.php';

$autoloader = get_template_directory() . '/vendor/autoload.php';

if (!file_exists($autoloader)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__(
            'Vinspe: Composer autoloader not found. Run "composer install" inside the theme directory.',
            'vinspe'
        );
        echo '</p></div>';
    });

    return;
}

require_once $autoloader;

// ---------------------------------------------------------------------------
// Container e módulos
// ---------------------------------------------------------------------------

use Vinspe\Container;
use Vinspe\Modules\Admin\Bootstrap as AdminBootstrap;
use Vinspe\Modules\Content\Bootstrap as ContentBootstrap;
use Vinspe\Modules\Importer\Bootstrap as ImporterBootstrap;
use Vinspe\Modules\Playlists\Bootstrap as PlaylistsBootstrap;
use Vinspe\Modules\Reviews\Bootstrap as ReviewsBootstrap;
use Vinspe\Modules\Social\Bootstrap as SocialBootstrap;
use Vinspe\Modules\UGC\Bootstrap as UGCBootstrap;
use Vinspe\Modules\Ads\Bootstrap as AdsBootstrap;
use Vinspe\Modules\API\Bootstrap as APIBootstrap;
use Vinspe\Modules\i18n\Bootstrap as I18nBootstrap;
use Vinspe\Modules\Auth\Bootstrap as AuthBootstrap;
use Vinspe\Modules\Settings\Bootstrap as SettingsBootstrap;
use Vinspe\Support\AuditLogger;
use Vinspe\Support\CacheManager;

$container = new Container();

// Register shared infrastructure singletons.
$container->singleton(
    CacheManager::class,
    static fn (): CacheManager => new CacheManager(),
);

$container->singleton(
    AuditLogger::class,
    static fn (): AuditLogger => new AuditLogger($GLOBALS['wpdb']),
);

/**
 * Lista de classes de bootstrap de cada módulo.
 * A ordem importa: módulos com dependências devem vir depois dos que eles dependem.
 *
 * @var list<class-string>
 */
$moduleClasses = [
    AuthBootstrap::class,
    I18nBootstrap::class,
    ContentBootstrap::class,
    ImporterBootstrap::class,
    ReviewsBootstrap::class,
    SocialBootstrap::class,
    PlaylistsBootstrap::class,
    UGCBootstrap::class,
    AdsBootstrap::class,
    APIBootstrap::class,
    SettingsBootstrap::class,
    AdminBootstrap::class,  // Admin module — registra menus e CSS do painel
];

// Instancia todos os módulos e chama register() para popular o container.
$moduleInstances = [];

foreach ($moduleClasses as $moduleClass) {
    $instance = new $moduleClass($container);
    $instance->register();
    $moduleInstances[] = $instance;
}

// Chama boot() dentro do hook 'init' para que CPTs, taxonomias e REST routes
// sejam registrados no momento correto do ciclo de vida do WordPress.
add_action('init', static function () use ($moduleInstances): void {
    foreach ($moduleInstances as $instance) {
        $instance->boot();
    }
}, 0);

// ---------------------------------------------------------------------------
// Suporte ao tema
// ---------------------------------------------------------------------------

add_action('after_setup_theme', static function (): void {
    // Suporte a recursos nativos do WordPress.
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', [
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
        'style',
        'script',
    ]);
    add_theme_support('custom-logo');
    add_theme_support('responsive-embeds');

    // Registra menus de navegação.
    register_nav_menus([
        'primary' => __('Menu Principal', 'vinspe'),
        'footer'  => __('Menu Rodapé', 'vinspe'),
    ]);
});

// ---------------------------------------------------------------------------
// Enqueue de assets (Vite)
// ---------------------------------------------------------------------------

add_action('wp_enqueue_scripts', static function (): void {
    $themeUri  = get_template_directory_uri();
    $themePath = get_template_directory();
    $manifest  = $themePath . '/assets/dist/.vite/manifest.json';

    if (!file_exists($manifest)) {
        // Assets ainda não compilados — enfileira arquivos de desenvolvimento.
        return;
    }

    /** @var array<string, array{file: string, css?: list<string>}> $manifestData */
    $manifestData = json_decode((string) file_get_contents($manifest), true);

    if (!is_array($manifestData)) {
        return;
    }

    $mainScript = $manifestData['js/main.js']
        ?? $manifestData['assets/src/js/main.js']
        ?? null;

    $mainStyle = $manifestData['css/main.css']
        ?? $manifestData['assets/src/css/main.css']
        ?? null;

    // Enfileira o JS principal.
    if (isset($mainScript['file'])) {
        wp_enqueue_script(
            'vinspe-main',
            $themeUri . '/assets/dist/' . $mainScript['file'],
            [],
            null,
            true
        );

        $userTheme = '';
        if (is_user_logged_in()) {
            $storedTheme = (string) get_user_meta(get_current_user_id(), 'vinspe_theme', true);
            $userTheme   = in_array($storedTheme, ['dark', 'light'], true) ? $storedTheme : '';
        }

        wp_add_inline_script(
            'vinspe-main',
            'window.vinspeCfg = ' . wp_json_encode([
                'restUrl'      => rest_url('mvp/v1'),
                'nonce'        => wp_create_nonce('wp_rest'),
                'isLoggedIn'   => is_user_logged_in(),
                'userTheme'    => $userTheme,
                'lang'         => vinspe_lang(),
                'alternateUrl' => vinspe_alternate_url(),
                'loginUrl'     => vinspe_url('/entrar'),
            ]) . ';',
            'before',
        );

        $isEn = vinspe_lang() === 'en';

        wp_add_inline_script(
            'vinspe-main',
            'window.vinspeLang = ' . wp_json_encode(vinspe_lang()) . ';' . "\n" .
            'window.vinspei18n = ' . wp_json_encode([
                'loading'             => $isEn ? 'Loading...'                                : __('Carregando...', 'vinspe'),
                'switchToLight'       => $isEn ? 'Switch to light mode'                     : __('Mudar para modo claro', 'vinspe'),
                'switchToDark'        => $isEn ? 'Switch to dark mode'                      : __('Mudar para modo escuro', 'vinspe'),
                'reviewSaved'         => $isEn ? 'Review saved successfully!'               : __('Avaliacao salva com sucesso!', 'vinspe'),
                'reviewError'         => $isEn ? 'Error saving review. Please try again.'   : __('Erro ao salvar avaliacao. Tente novamente.', 'vinspe'),
                'following'           => $isEn ? 'Following'                                : __('Seguindo', 'vinspe'),
                'follow'              => $isEn ? 'Follow'                                   : __('Seguir', 'vinspe'),
                'removeFromFavorites' => $isEn ? 'Remove from favorites'                    : __('Remover dos favoritos', 'vinspe'),
                'addToFavorites'      => $isEn ? 'Add to favorites'                         : __('Adicionar aos favoritos', 'vinspe'),
                'videoPlaying'        => $isEn ? 'Playing video...'                         : __('Reproduzindo video...', 'vinspe'),
                'closeNav'            => $isEn ? 'Close navigation menu'                    : __('Fechar menu de navegacao', 'vinspe'),
                'openNav'             => $isEn ? 'Open navigation menu'                     : __('Abrir menu de navegacao', 'vinspe'),
                // Additional strings for JS modules
                'createList'          => $isEn ? 'Create list'       : 'Criar lista',
                'editList'            => $isEn ? 'Edit list'         : 'Editar lista',
                'deleteList'          => $isEn ? 'Delete list'       : 'Excluir lista',
                'deleteConfirm'       => $isEn ? 'Delete this list?' : 'Excluir esta lista?',
                'listCreated'         => $isEn ? 'List created!'     : 'Lista criada!',
                'listUpdated'         => $isEn ? 'List updated!'     : 'Lista atualizada!',
                'listDeleted'         => $isEn ? 'List deleted!'     : 'Lista excluída!',
                'cancel'              => $isEn ? 'Cancel'            : 'Cancelar',
                'save'                => $isEn ? 'Save'              : 'Salvar',
                'send'                => $isEn ? 'Submit'            : 'Enviar',
                'commentPlaceholder'  => $isEn ? 'Leave a comment…'  : 'Deixe um comentário…',
                'deleteComment'       => $isEn ? 'Remove comment'    : 'Remover comentário',
                'loadMore'            => $isEn ? 'Load more'         : 'Carregar mais',
                'noResults'           => $isEn ? 'No results found.' : 'Nenhum resultado encontrado.',
            ]) . ';',
            'before',
        );
    }

    // Enfileira o CSS principal.
    $styleFile = $mainStyle['file'] ?? ($mainScript['css'][0] ?? null);

    if ($styleFile !== null) {
        wp_enqueue_style(
            'vinspe-style',
            $themeUri . '/assets/dist/' . $styleFile,
            [],
            null
        );
    }
});

// ---------------------------------------------------------------------------
// Favicon
// ---------------------------------------------------------------------------

// Remove o favicon padrão do WordPress (site_icon) para usar o do tema.
add_filter('get_site_icon_url', static function (string $url): string {
    return $url ?: get_template_directory_uri() . '/assets/src/images/favicon.ico';
});

// Garante que o <link rel="icon"> do tema tenha prioridade.
add_action('wp_head', static function (): void {
    $uri = get_template_directory_uri();
    echo '<link rel="icon" type="image/x-icon" href="' . esc_url($uri . '/assets/src/images/favicon.ico') . '">' . "\n";
    echo '<link rel="icon" type="image/png" sizes="32x32" href="' . esc_url($uri . '/assets/src/images/favicon-32x32.png') . '">' . "\n";
}, 1);

// ---------------------------------------------------------------------------
// Roteamento: /videoclipe/{slug} → single-music_video.php
//             /videoclipes       → page-videoclipes.php
// ---------------------------------------------------------------------------

add_action('init', static function (): void {
    add_rewrite_rule('^videoclipes/?$', 'index.php?vinspe_listings=1', 'top');
    add_rewrite_rule('^rankings/?$',    'index.php?vinspe_rankings=1', 'top');
    add_rewrite_rule('^listas/?$',      'index.php?vinspe_lists=1',    'top');
    add_rewrite_rule('^feed/?$',        'index.php?vinspe_feed=1',     'top');
    add_rewrite_rule('^contribuir/?$',  'index.php?vinspe_contribuir=1', 'top');
    add_rewrite_rule('^lista/([a-z0-9-]+)/?$',  'index.php?vinspe_list_slug=$matches[1]',    'top');
    add_rewrite_rule('^perfil/([^/]+)/?$',       'index.php?vinspe_perfil_slug=$matches[1]', 'top');
    // Auth routes
    add_rewrite_rule('^entrar/?$',           'index.php?vinspe_auth=login',    'top');
    add_rewrite_rule('^criar-conta/?$',      'index.php?vinspe_auth=register', 'top');
    add_rewrite_rule('^recuperar-senha/?$',  'index.php?vinspe_auth=recover',  'top');
    add_rewrite_rule('^redefinir-senha/?$',  'index.php?vinspe_auth=reset',    'top');
    // Pessoas unified page
    add_rewrite_rule('^pessoas/?$',    'index.php?vinspe_pessoas=1',            'top');
    // English routes — /en/{slug}
    add_rewrite_rule('^en/?$',                              'index.php?vinspe_lang=en', 'top');
    add_rewrite_rule('^en/music-videos/?$',                 'index.php?vinspe_lang=en&vinspe_listings=1', 'top');
    add_rewrite_rule('^en/rankings/?$',                     'index.php?vinspe_lang=en&vinspe_rankings=1', 'top');
    add_rewrite_rule('^en/lists/?$',                        'index.php?vinspe_lang=en&vinspe_lists=1', 'top');
    add_rewrite_rule('^en/feed/?$',                         'index.php?vinspe_lang=en&vinspe_feed=1', 'top');
    add_rewrite_rule('^en/contribute/?$',                   'index.php?vinspe_lang=en&vinspe_contribuir=1', 'top');
    add_rewrite_rule('^en/people/?$',                       'index.php?vinspe_lang=en&vinspe_pessoas=1', 'top');
    add_rewrite_rule('^en/artists/?$',                      'index.php?vinspe_lang=en&vinspe_entity_list=artist', 'top');
    add_rewrite_rule('^en/directors/?$',                    'index.php?vinspe_lang=en&vinspe_entity_list=director', 'top');
    add_rewrite_rule('^en/studios/?$',                      'index.php?vinspe_lang=en&vinspe_entity_list=studio', 'top');
    add_rewrite_rule('^en/artist/([^/]+)/?$',               'index.php?vinspe_lang=en&vinspe_entity_type=artist&vinspe_entity_slug=$matches[1]', 'top');
    add_rewrite_rule('^en/director/([^/]+)/?$',             'index.php?vinspe_lang=en&vinspe_entity_type=director&vinspe_entity_slug=$matches[1]', 'top');
    add_rewrite_rule('^en/studio/([^/]+)/?$',               'index.php?vinspe_lang=en&vinspe_entity_type=studio&vinspe_entity_slug=$matches[1]', 'top');
    add_rewrite_rule('^en/list/([a-z0-9-]+)/?$',            'index.php?vinspe_lang=en&vinspe_list_slug=$matches[1]', 'top');
    add_rewrite_rule('^en/profile/([^/]+)/?$',              'index.php?vinspe_lang=en&vinspe_perfil_slug=$matches[1]', 'top');
    add_rewrite_rule('^en/music-video/([^/]+)/?$',          'index.php?vinspe_lang=en&vinspe_mv_slug=$matches[1]', 'top');
    add_rewrite_rule('^en/login/?$',                        'index.php?vinspe_lang=en&vinspe_auth=login', 'top');
    add_rewrite_rule('^en/register/?$',                     'index.php?vinspe_lang=en&vinspe_auth=register', 'top');
    add_rewrite_rule('^en/forgot-password/?$',              'index.php?vinspe_lang=en&vinspe_auth=recover', 'top');
    add_rewrite_rule('^en/reset-password/?$',               'index.php?vinspe_lang=en&vinspe_auth=reset', 'top');
    // Entity listing pages
    add_rewrite_rule('^artistas/?$',   'index.php?vinspe_entity_list=artist',   'top');
    add_rewrite_rule('^diretores/?$',  'index.php?vinspe_entity_list=director', 'top');
    add_rewrite_rule('^produtoras/?$', 'index.php?vinspe_entity_list=studio',   'top');
    // Entity detail pages
    add_rewrite_rule('^artista/([^/]+)/?$',   'index.php?vinspe_entity_type=artist&vinspe_entity_slug=$matches[1]',   'top');
    add_rewrite_rule('^diretor/([^/]+)/?$',   'index.php?vinspe_entity_type=director&vinspe_entity_slug=$matches[1]', 'top');
    add_rewrite_rule('^produtora/([^/]+)/?$', 'index.php?vinspe_entity_type=studio&vinspe_entity_slug=$matches[1]',   'top');
});

add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'vinspe_listings';
    $vars[] = 'vinspe_rankings';
    $vars[] = 'vinspe_lists';
    $vars[] = 'vinspe_feed';
    $vars[] = 'vinspe_contribuir';
    $vars[] = 'vinspe_list_slug';
    $vars[] = 'vinspe_perfil_slug';
    $vars[] = 'vinspe_auth';
    $vars[] = 'vinspe_lang';
    $vars[] = 'vinspe_mv_slug';
    $vars[] = 'vinspe_pessoas';
    $vars[] = 'vinspe_entity_list';
    $vars[] = 'vinspe_entity_type';
    $vars[] = 'vinspe_entity_slug';
    return $vars;
});

add_filter('template_include', static function (string $template): string {
    // Set lang from query var so vinspe_lang() helper picks it up
    $qvLang = (string) get_query_var('vinspe_lang', '');
    if ($qvLang === 'en') {
        // Override REQUEST_URI-based detection when QV is set
        add_filter('query_vars', static fn($v) => $v); // no-op, lang already queued
    }

    // EN home: /en/
    if ($qvLang === 'en'
        && !(bool) get_query_var('vinspe_listings', false)
        && !(bool) get_query_var('vinspe_rankings', false)
        && !(bool) get_query_var('vinspe_lists', false)
        && !(bool) get_query_var('vinspe_feed', false)
        && !(bool) get_query_var('vinspe_contribuir', false)
        && !(bool) get_query_var('vinspe_pessoas', false)
        && '' === (string) get_query_var('vinspe_entity_list', '')
        && '' === (string) get_query_var('vinspe_entity_type', '')
        && '' === (string) get_query_var('vinspe_list_slug', '')
        && '' === (string) get_query_var('vinspe_perfil_slug', '')
        && '' === (string) get_query_var('vinspe_mv_slug', '')
        && '' === (string) get_query_var('vinspe_auth', '')
    ) {
        $custom = get_template_directory() . '/front-page.php';
        if (file_exists($custom)) return $custom;
    }

    // EN music-video detail: /en/music-video/{slug}
    $enMvSlug = (string) get_query_var('vinspe_mv_slug', '');
    if ($enMvSlug !== '') {
        // Resolve post by slug then fall through to single-music_video.php
        $post = get_page_by_path($enMvSlug, OBJECT, 'music_video');
        if ($post) {
            global $wp_query;
            $wp_query->is_singular   = true;
            $wp_query->queried_object = $post;
            $GLOBALS['post']         = $post;
            setup_postdata($post);
            $custom = get_template_directory() . '/single-music_video.php';
            if (file_exists($custom)) return $custom;
        }
    }

    // Listing page: /videoclipes
    if ((bool) get_query_var('vinspe_listings', false)) {
        $custom = get_template_directory() . '/page-videoclipes.php';
        if (file_exists($custom)) return $custom;
    }

    // Rankings page: /rankings
    if ((bool) get_query_var('vinspe_rankings', false)) {
        $custom = get_template_directory() . '/page-rankings.php';
        if (file_exists($custom)) return $custom;
    }

    // Feed page: /feed
    if ((bool) get_query_var('vinspe_feed', false)) {
        $custom = get_template_directory() . '/page-feed.php';
        if (file_exists($custom)) return $custom;
    }

    // Contribuir page: /contribuir
    if ((bool) get_query_var('vinspe_contribuir', false)) {
        $custom = get_template_directory() . '/page-contribuir.php';
        if (file_exists($custom)) return $custom;
    }

    // Lists page: /listas
    if ((bool) get_query_var('vinspe_lists', false)) {
        $custom = get_template_directory() . '/page-listas.php';
        if (file_exists($custom)) return $custom;
    }

    // List detail: /lista/{slug}
    $listSlug = (string) get_query_var('vinspe_list_slug', '');
    if ($listSlug !== '') {
        $custom = get_template_directory() . '/page-lista-detalhe.php';
        if (file_exists($custom)) return $custom;
    }

    // Profile page: /perfil/{slug}
    $perfilSlug = (string) get_query_var('vinspe_perfil_slug', '');
    if ($perfilSlug !== '') {
        $custom = get_template_directory() . '/page-perfil.php';
        if (file_exists($custom)) return $custom;
    }

    // Auth pages: /entrar, /criar-conta, /recuperar-senha
    $authMode = (string) get_query_var('vinspe_auth', '');    if (in_array($authMode, ['login', 'register', 'recover'], true)) {
        // Redirect if already logged in
        if (is_user_logged_in()) {
            wp_redirect(home_url('/'));
            exit;
        }
        $custom = get_template_directory() . '/page-auth.php';
        if (file_exists($custom)) return $custom;
    }
    // Detail page: /videoclipe/{slug}
    if (is_singular('music_video')) {
        $custom = get_template_directory() . '/single-music_video.php';
        if (file_exists($custom)) return $custom;
    }

    // Entity listing pages: /artistas, /diretores, /produtoras
    $entityList = (string) get_query_var('vinspe_entity_list', '');
    if (in_array($entityList, ['artist', 'director', 'studio'], true)) {
        $custom = get_template_directory() . '/page-entity-list.php';
        if (file_exists($custom)) return $custom;
    }

    // Pessoas unified page: /pessoas
    if ((bool) get_query_var('vinspe_pessoas', false)) {
        $custom = get_template_directory() . '/page-pessoas.php';
        if (file_exists($custom)) return $custom;
    }

    // Entity detail pages: /artista/{slug}, /diretor/{slug}, /produtora/{slug}
    $entityType = (string) get_query_var('vinspe_entity_type', '');
    $entitySlug = (string) get_query_var('vinspe_entity_slug', '');
    if (in_array($entityType, ['artist', 'director', 'studio'], true) && $entitySlug !== '') {
        $custom = get_template_directory() . '/page-entity-detail.php';
        if (file_exists($custom)) return $custom;
    }

    return $template;
});

// ── Custom login/register URLs ──────────────────────────────────────────────
// Substitui os links do WordPress pelas nossas páginas customizadas

add_filter('login_url', static function (string $url, string $redirect): string {
    $custom = home_url('/entrar');
    if ($redirect) $custom = add_query_arg('redirect_to', urlencode($redirect), $custom);
    return $custom;
}, 10, 2);

add_filter('register_url', static fn(): string => home_url('/criar-conta'));

add_filter('lostpassword_url', static fn(): string => home_url('/recuperar-senha'));

// Intercepta o link de reset no corpo do email — aponta para nossa UI
add_filter('retrieve_password_message', static function (string $message, string $key, string $userLogin): string {
    $resetUrl = home_url(add_query_arg([
        'key'   => $key,
        'login' => rawurlencode($userLogin),
    ], '/redefinir-senha'));

    // Substitui qualquer URL de wp-login.php no email
    $message = preg_replace(
        '#https?://[^\s]+wp-login\.php\?action=rp[^\s]*#',
        $resetUrl,
        $message
    );
    return $message;
}, 10, 3);

// Redireciona /wp-login.php?action=register para /criar-conta
add_action('login_init', static function (): void {
    $action = $_GET['action'] ?? '';
    if ($action === 'register') {
        wp_redirect(home_url('/criar-conta'));
        exit;
    }
    if ($action === 'lostpassword') {
        wp_redirect(home_url('/recuperar-senha'));
        exit;
    }
    // Link de reset vindo do email → nossa página de redefinição
    if ($action === 'rp' || $action === 'resetpass') {
        $key   = sanitize_text_field($_GET['key']   ?? '');
        $login = sanitize_text_field($_GET['login'] ?? '');
        $url   = home_url(add_query_arg(['key' => $key, 'login' => rawurlencode($login)], '/redefinir-senha'));
        wp_redirect($url);
        exit;
    }
    // Login padrão → nossa página
    if (empty($action) || $action === 'login') {
        $redirect = $_GET['redirect_to'] ?? home_url('/');
        $url = home_url('/entrar');
        if ($redirect) $url = add_query_arg('redirect_to', urlencode($redirect), $url);
        wp_redirect($url);
        exit;
    }
});

// ---------------------------------------------------------------------------
// Email Verification
// ---------------------------------------------------------------------------

/**
 * Send a verification email to a newly registered user.
 *
 * @param string $email       User email address.
 * @param string $displayName User display name.
 * @param string $token       Verification token.
 */
function vinspe_send_verification_email(string $email, string $displayName, string $token): void
{
    $verifyUrl = home_url('/entrar?verify_email=' . urlencode($token));
    $siteName  = get_bloginfo('name');
    $isEn      = vinspe_lang() === 'en';

    $subject = $isEn
        ? "[{$siteName}] Confirm your email"
        : "[{$siteName}] Confirme seu e-mail";

    $body = $isEn
        ? "Hi {$displayName},\n\nThank you for creating your account on {$siteName}!\n\nPlease confirm your email by clicking the link below:\n\n{$verifyUrl}\n\nThis link expires in 48 hours.\n\nIf you didn't create this account, you can safely ignore this email.\n\n— {$siteName} Team"
        : "Olá {$displayName},\n\nObrigado por criar sua conta no {$siteName}!\n\nPor favor, confirme seu e-mail clicando no link abaixo:\n\n{$verifyUrl}\n\nEste link expira em 48 horas.\n\nSe você não criou esta conta, pode ignorar este e-mail com segurança.\n\n— Equipe {$siteName}";

    $headers = ['Content-Type: text/plain; charset=UTF-8'];

    wp_mail($email, $subject, $body, $headers);
}

/**
 * Mark all existing users (created before this feature) as verified.
 * Runs once on theme activation.
 */
add_action('after_switch_theme', static function (): void {
    // Legacy users don't have the verify token, so they're already treated as verified.
    // This hook is kept as a no-op placeholder for future migrations.
});

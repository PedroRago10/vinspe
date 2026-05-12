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
use Vinspe\Support\CacheManager;

$container = new Container();

// Register shared infrastructure singletons.
$container->singleton(
    CacheManager::class,
    static fn (): CacheManager => new CacheManager(),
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
                'restUrl'    => rest_url('mvp/v1'),
                'nonce'      => wp_create_nonce('wp_rest'),
                'isLoggedIn' => is_user_logged_in(),
                'userTheme'  => $userTheme,
            ]) . ';',
            'before',
        );

        wp_add_inline_script(
            'vinspe-main',
            'window.vinspei18n = ' . wp_json_encode([
                'loading'             => __('Carregando...', 'vinspe'),
                'switchToLight'       => __('Mudar para modo claro', 'vinspe'),
                'switchToDark'        => __('Mudar para modo escuro', 'vinspe'),
                'reviewSaved'         => __('Avaliacao salva com sucesso!', 'vinspe'),
                'reviewError'         => __('Erro ao salvar avaliacao. Tente novamente.', 'vinspe'),
                'following'           => __('Seguindo', 'vinspe'),
                'follow'              => __('Seguir', 'vinspe'),
                'removeFromFavorites' => __('Remover dos favoritos', 'vinspe'),
                'addToFavorites'      => __('Adicionar aos favoritos', 'vinspe'),
                'videoPlaying'        => __('Reproduzindo video...', 'vinspe'),
                'closeNav'            => __('Fechar menu de navegacao', 'vinspe'),
                'openNav'             => __('Abrir menu de navegacao', 'vinspe'),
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

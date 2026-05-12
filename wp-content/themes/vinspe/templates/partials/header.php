<?php

declare(strict_types=1);

$nav_items = [
    ['label' => __('Inicio', 'vinspe'), 'url' => home_url('/')],
    ['label' => __('Videoclipes', 'vinspe'), 'url' => home_url('/videoclipes')],
    ['label' => __('Rankings', 'vinspe'), 'url' => home_url('/rankings')],
    ['label' => __('Listas', 'vinspe'), 'url' => home_url('/listas')],
    ['label' => __('Feed', 'vinspe'), 'url' => home_url('/feed')],
    ['label' => __('Contribuir', 'vinspe'), 'url' => home_url('/contribuir')],
];
?>
<a class="skip-link" href="#main-content"><?php esc_html_e('Pular para o conteudo', 'vinspe'); ?></a>

<header class="site-header" role="banner">
    <div class="site-header__inner">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="site-brand" aria-label="<?php esc_attr_e('Vinspe - Inicio', 'vinspe'); ?>" data-spa-link>
            <!-- <span class="site-brand__mark" aria-hidden="true">
            </span> -->
            <!-- <span class="site-brand__word">Vinspe</span> -->
                <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="" loading="eager" decoding="async">
        </a>

        <nav id="primary-nav" class="site-header__nav" aria-label="<?php esc_attr_e('Navegacao principal', 'vinspe'); ?>">
            <ul class="site-header__nav-list" role="list">
                <?php foreach ($nav_items as $item) : ?>
                    <li><a class="site-header__nav-link" href="<?php echo esc_url($item['url']); ?>" data-spa-link><?php echo esc_html($item['label']); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <div class="site-header__actions">
            <form class="site-header__search" role="search" action="<?php echo esc_url(home_url('/busca')); ?>" method="get" data-global-search aria-label="<?php esc_attr_e('Busca global', 'vinspe'); ?>">
                <label for="header-search" class="sr-only"><?php esc_html_e('Buscar', 'vinspe'); ?></label>
                <input id="header-search" class="site-header__search-input" type="search" name="q" autocomplete="off" aria-autocomplete="list" aria-controls="search-suggestions" placeholder="<?php esc_attr_e('Buscar clipes, artistas, listas...', 'vinspe'); ?>" value="<?php echo esc_attr((string) get_query_var('q', '')); ?>">
                <button class="site-header__search-btn" type="submit" aria-label="<?php esc_attr_e('Buscar', 'vinspe'); ?>">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.35-4.35"></path>
                    </svg>
                </button>
                <ul id="search-suggestions" class="site-header__suggestions" role="listbox" hidden></ul>
            </form>

            <a class="btn-icon btn-icon--sm" href="<?php echo esc_url(home_url('/en/')); ?>" hreflang="en" aria-label="<?php esc_attr_e('Switch to English', 'vinspe'); ?>">
                <span class="site-header__lang-label" aria-hidden="true">EN</span>
            </a>

            <button type="button" class="btn-icon btn-icon--sm theme-toggle" id="theme-toggle" aria-label="<?php esc_attr_e('Alternar tema', 'vinspe'); ?>" aria-pressed="false">
                <svg class="theme-toggle__icon theme-toggle__icon--light" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"></path>
                </svg>
                <svg class="theme-toggle__icon theme-toggle__icon--dark" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8z"></path>
                </svg>
            </button>

            <?php if (is_user_logged_in()) : ?>
                <?php $current_user = wp_get_current_user(); ?>
                <a class="site-header__avatar-link" href="<?php echo esc_url(home_url('/perfil/' . $current_user->user_login)); ?>" aria-label="<?php echo esc_attr(sprintf(__('Perfil de %s', 'vinspe'), $current_user->display_name)); ?>" data-spa-link>
                    <?php $user_id = (int) $current_user->ID; $size = 36; include __DIR__ . '/user-avatar.php'; ?>
                </a>
            <?php else : ?>
                <a class="btn btn--primary btn--sm site-header__login" href="<?php echo esc_url(wp_login_url()); ?>"><?php esc_html_e('Entrar', 'vinspe'); ?></a>
            <?php endif; ?>

            <button type="button" class="btn-icon btn-icon--sm nav-toggle" id="nav-toggle" aria-label="<?php esc_attr_e('Abrir menu', 'vinspe'); ?>" aria-expanded="false" aria-controls="mobile-nav-drawer">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
        </div>
    </div>
</header>

<nav id="mobile-nav-drawer" class="mobile-nav-drawer" aria-label="<?php esc_attr_e('Menu mobile', 'vinspe'); ?>" aria-hidden="true">
    <ul class="mobile-nav-drawer__list" role="list">
        <?php foreach ($nav_items as $item) : ?>
            <li><a class="mobile-nav-drawer__link" href="<?php echo esc_url($item['url']); ?>" data-spa-link><?php echo esc_html($item['label']); ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>

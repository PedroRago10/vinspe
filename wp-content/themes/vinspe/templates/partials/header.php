<?php

declare(strict_types=1);

/**
 * Partial template: Site header.
 *
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — Keyboard navigation + ARIA.
 */
?>
<header class="site-header" role="banner">
    <div class="container site-header__inner">

        <!-- Logo -->
        <a href="<?php echo esc_url(home_url('/')); ?>" class="site-header__logo" aria-label="<?php esc_attr_e('Vinspe — Página inicial', 'vinspe'); ?>">
            <?php
            if (has_custom_logo()) {
                the_custom_logo();
            } else {
                echo '<span class="site-header__logo-text">' . esc_html(get_bloginfo('name')) . '</span>';
            }
            ?>
        </a>

        <!-- Search form (inline, desktop) -->
        <form
            class="site-header__search"
            role="search"
            action="<?php echo esc_url(home_url('/busca')); ?>"
            method="get"
            aria-label="<?php esc_attr_e('Buscar videoclipes', 'vinspe'); ?>"
        >
            <label for="header-search" class="sr-only"><?php esc_html_e('Buscar', 'vinspe'); ?></label>
            <input
                id="header-search"
                type="search"
                name="q"
                class="site-header__search-input"
                placeholder="<?php esc_attr_e('Buscar videoclipes, artistas…', 'vinspe'); ?>"
                autocomplete="off"
                aria-autocomplete="list"
                aria-controls="search-suggestions"
                value="<?php echo esc_attr(get_query_var('q', '')); ?>"
            />
            <button type="submit" class="site-header__search-btn" aria-label="<?php esc_attr_e('Enviar busca', 'vinspe'); ?>">
                <svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
            </button>
            <ul
                id="search-suggestions"
                class="site-header__suggestions"
                role="listbox"
                aria-label="<?php esc_attr_e('Sugestões de busca', 'vinspe'); ?>"
                hidden
            ></ul>
        </form>

        <!-- Actions -->
        <div class="site-header__actions">

            <!-- Theme toggle -->
            <button
                type="button"
                class="btn-icon theme-toggle"
                id="theme-toggle"
                aria-label="<?php esc_attr_e('Alternar tema claro/escuro', 'vinspe'); ?>"
                aria-pressed="false"
            >
                <svg class="theme-toggle__icon theme-toggle__icon--light" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                </svg>
                <svg class="theme-toggle__icon theme-toggle__icon--dark" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                </svg>
            </button>

            <?php if (is_user_logged_in()) : ?>
                <?php $current_user = wp_get_current_user(); ?>
                <a
                    href="<?php echo esc_url(home_url('/perfil/' . $current_user->user_login)); ?>"
                    class="site-header__avatar-link"
                    aria-label="<?php echo esc_attr(sprintf(__('Perfil de %s', 'vinspe'), $current_user->display_name)); ?>"
                >
                    <?php echo get_avatar($current_user->ID, 36, '', '', ['class' => 'site-header__avatar']); ?>
                </a>
            <?php else : ?>
                <a href="<?php echo esc_url(wp_login_url()); ?>" class="btn btn--sm btn--outline">
                    <?php esc_html_e('Entrar', 'vinspe'); ?>
                </a>
            <?php endif; ?>

            <!-- Mobile menu toggle -->
            <button
                type="button"
                class="btn-icon nav-toggle"
                id="nav-toggle"
                aria-label="<?php esc_attr_e('Abrir menu de navegação', 'vinspe'); ?>"
                aria-expanded="false"
                aria-controls="primary-nav"
            >
                <svg aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                </svg>
            </button>

        </div><!-- /.site-header__actions -->

    </div><!-- /.container -->
</header>

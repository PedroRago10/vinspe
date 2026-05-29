<?php

declare(strict_types=1);

$isEn = vinspe_lang() === 'en';

$nav_items = [
    ['label' => $isEn ? vt('nav.home')       : __('Inicio', 'vinspe'),      'url' => vinspe_url('/')],
    ['label' => $isEn ? vt('nav.videos')     : __('Videoclipes', 'vinspe'), 'url' => vinspe_url('/videoclipes')],
    ['label' => $isEn ? vt('nav.rankings')   : __('Rankings', 'vinspe'),    'url' => vinspe_url('/rankings')],
    ['label' => $isEn ? vt('nav.lists')      : __('Listas', 'vinspe'),      'url' => vinspe_url('/listas')],
    ['label' => $isEn ? vt('nav.people')     : __('Pessoas', 'vinspe'),     'url' => vinspe_url('/pessoas')],
    ['label' => $isEn ? vt('nav.feed')       : __('Feed', 'vinspe'),        'url' => vinspe_url('/feed')],
    ['label' => $isEn ? vt('nav.contribute') : __('Contribuir', 'vinspe'),  'url' => vinspe_url('/contribuir')],
];
?>
<a class="skip-link" href="#main-content"><?php esc_html_e('Pular para o conteudo', 'vinspe'); ?></a>

<header class="site-header" role="banner">
    <div class="site-header__inner">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="site-brand" aria-label="<?php esc_attr_e('Vinspe - Inicio', 'vinspe'); ?>" data-spa-link>
            <!-- Logo dark (default) -->
            <img class="site-brand__logo site-brand__logo--dark" src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="Vinspe" loading="eager" decoding="async">
            <!-- Logo light mode — SVG com V vermelho e texto escuro -->
            <img class="site-brand__logo site-brand__logo--light" src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo-light.png'); ?>" alt="Vinspe" loading="eager" decoding="async">
        </a>

        <nav id="primary-nav" class="site-header__nav" aria-label="<?php esc_attr_e('Navegacao principal', 'vinspe'); ?>">
            <ul class="site-header__nav-list" role="list">
                <?php foreach ($nav_items as $item) : ?>
                    <li><a class="site-header__nav-link" href="<?php echo esc_url($item['url']); ?>" data-spa-link><?php echo esc_html($item['label']); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <div class="site-header__actions">
            <!-- Search trigger — clique abre o modal, Cmd+K também funciona -->
            <button type="button" class="site-header__search-trigger" data-search-trigger aria-label="<?php esc_attr_e('Buscar', 'vinspe'); ?>" aria-keyshortcuts="Control+k Meta+k">
                <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
                </svg>
                <span class="site-header__search-label"><?php echo esc_html($isEn ? vt('nav.search') : 'Buscar'); ?></span>
                <kbd class="site-header__search-kbd" aria-hidden="true">⌘K</kbd>
            </button>

            <a class="btn-icon btn-icon--sm site-header__lang-btn" href="<?php echo esc_url(vinspe_alternate_url()); ?>" aria-label="<?php echo $isEn ? 'Mudar para Português' : 'Switch to English'; ?>">
                <span class="site-header__lang-label" aria-hidden="true"><?php echo $isEn ? 'PT' : 'EN'; ?></span>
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
                <!-- Sino de notificações -->
                <div class="notif-bell-wrap" id="notif-bell-wrap">
                    <button type="button" class="btn-icon btn-icon--sm notif-bell" id="notif-bell" aria-label="<?php esc_attr_e('Notificações', 'vinspe'); ?>" aria-haspopup="true" aria-expanded="false">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        <span class="notif-bell__badge" id="notif-badge" hidden aria-hidden="true"></span>
                    </button>
                    <div class="notif-dropdown" id="notif-dropdown" hidden aria-label="<?php esc_attr_e('Notificações', 'vinspe'); ?>">
                        <div class="notif-dropdown__header">
                            <h3 class="notif-dropdown__title"><?php echo esc_html($isEn ? vt('notif.title') : 'Notificações'); ?></h3>
                            <button type="button" class="notif-dropdown__mark-all" id="notif-mark-all"><?php echo esc_html($isEn ? vt('notif.mark_all') : 'Marcar todas como lidas'); ?></button>
                        </div>
                        <div class="notif-dropdown__list" id="notif-list" aria-live="polite">
                            <div class="notif-dropdown__loading">
                                <span><?php esc_html_e('Carregando...', 'vinspe'); ?></span>
                            </div>
                        </div>
                        <a href="<?php echo esc_url(vinspe_url('/perfil/' . $current_user->user_login)); ?>" class="notif-dropdown__footer">
                            <?php echo esc_html($isEn ? vt('notif.view_profile') : 'Ver perfil completo'); ?>
                        </a>
                    </div>
                </div>

                <div class="site-header__user-menu" id="user-menu-wrap">
                    <button
                        type="button"
                        class="site-header__avatar-btn"
                        id="user-menu-trigger"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-label="<?php echo esc_attr(sprintf(__('Menu de %s', 'vinspe'), $current_user->display_name)); ?>"
                    >
                        <?php $user_id = (int) $current_user->ID; $size = 36; include __DIR__ . '/user-avatar.php'; ?>
                    </button>

                    <div class="user-menu-dropdown" id="user-menu-dropdown" hidden role="menu" aria-label="Menu do usuário">
                        <!-- Cabeçalho com info do usuário -->
                        <div class="user-menu-dropdown__header">
                            <div class="user-menu-dropdown__avatar-wrap">
                                <?php $size = 44; include __DIR__ . '/user-avatar.php'; ?>
                            </div>
                            <div class="user-menu-dropdown__user-info">
                                <strong class="user-menu-dropdown__name"><?php echo esc_html($current_user->display_name); ?></strong>
                                <span class="user-menu-dropdown__login">@<?php echo esc_html($current_user->user_login); ?></span>
                            </div>
                        </div>

                        <div class="user-menu-dropdown__divider"></div>

                        <!-- Navegação -->
                        <nav class="user-menu-dropdown__nav" role="none">
                            <a class="user-menu-dropdown__item" href="<?php echo esc_url(vinspe_url('/perfil/' . $current_user->user_login)); ?>" role="menuitem">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                <span><?php echo esc_html($isEn ? vt('user.my_profile') : 'Meu perfil'); ?></span>
                            </a>
                            <a class="user-menu-dropdown__item" href="<?php echo esc_url(vinspe_url('/feed')); ?>" role="menuitem">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                <span><?php echo esc_html($isEn ? 'Feed' : 'Feed'); ?></span>
                            </a>
                            <a class="user-menu-dropdown__item" href="<?php echo esc_url(vinspe_url('/listas')); ?>" role="menuitem">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                                <span><?php echo esc_html($isEn ? vt('user.my_lists') : 'Minhas listas'); ?></span>
                            </a>
                            <a class="user-menu-dropdown__item" href="<?php echo esc_url(vinspe_url('/contribuir')); ?>" role="menuitem">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                <span><?php echo esc_html($isEn ? vt('user.contribute') : 'Contribuir'); ?></span>
                            </a>
                        </nav>

                        <div class="user-menu-dropdown__divider"></div>

                        <nav class="user-menu-dropdown__nav" role="none">
                            <a class="user-menu-dropdown__item" href="<?php echo esc_url(vinspe_url('/perfil/' . $current_user->user_login . '?tab=settings')); ?>" role="menuitem">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                                <span><?php echo esc_html($isEn ? vt('user.settings') : 'Configurações'); ?></span>
                            </a>
                            <a class="user-menu-dropdown__item user-menu-dropdown__item--danger"
                               href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"
                               role="menuitem">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            <span><?php echo esc_html($isEn ? vt('user.signout') : 'Sair'); ?></span>
                            </a>
                        </nav>
                    </div>
                </div>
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

    <?php if (is_user_logged_in()) : ?>
        <?php $drawer_user = wp_get_current_user(); ?>
        <!-- Perfil do usuário no topo do drawer -->
        <div class="mobile-nav-drawer__user">
            <a href="<?php echo esc_url(vinspe_url('/perfil/' . $drawer_user->user_login)); ?>" class="mobile-nav-drawer__user-info" data-spa-link>
                <?php
                $drawer_avatar = (string) get_user_meta((int) $drawer_user->ID, 'vinspe_avatar_url', true);
                $drawer_initial = mb_strtoupper(mb_substr($drawer_user->display_name ?: '?', 0, 1));
                ?>
                <?php if ($drawer_avatar !== '') : ?>
                    <img src="<?php echo esc_url($drawer_avatar); ?>" alt="" class="mobile-nav-drawer__avatar" width="40" height="40">
                <?php else : ?>
                    <div class="mobile-nav-drawer__avatar mobile-nav-drawer__avatar--fallback" aria-hidden="true"><?php echo esc_html($drawer_initial); ?></div>
                <?php endif; ?>
                <div class="mobile-nav-drawer__user-text">
                    <strong class="mobile-nav-drawer__user-name"><?php echo esc_html($drawer_user->display_name); ?></strong>
                    <span class="mobile-nav-drawer__user-login">@<?php echo esc_html($drawer_user->user_login); ?></span>
                </div>
                <svg class="mobile-nav-drawer__user-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
            </a>
        </div>
        <div class="mobile-nav-drawer__divider" aria-hidden="true"></div>
    <?php endif; ?>

    <ul class="mobile-nav-drawer__list" role="list">
        <?php foreach ($nav_items as $item) : ?>
            <li><a class="mobile-nav-drawer__link" href="<?php echo esc_url($item['url']); ?>" data-spa-link><?php echo esc_html($item['label']); ?></a></li>
        <?php endforeach; ?>
    </ul>

    <?php if (is_user_logged_in()) : ?>
        <div class="mobile-nav-drawer__divider" aria-hidden="true"></div>
        <div class="mobile-nav-drawer__footer">
            <a href="<?php echo esc_url(vinspe_url('/perfil/' . $drawer_user->user_login . '?tab=settings')); ?>" class="mobile-nav-drawer__footer-link" data-spa-link>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <?php echo esc_html($isEn ? 'Settings' : 'Configurações'); ?>
            </a>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" class="mobile-nav-drawer__footer-link mobile-nav-drawer__footer-link--danger">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <?php echo esc_html($isEn ? 'Sign out' : 'Sair da conta'); ?>
            </a>
        </div>
    <?php else : ?>
        <div class="mobile-nav-drawer__divider" aria-hidden="true"></div>
        <div class="mobile-nav-drawer__footer">
            <a href="<?php echo esc_url(vinspe_url('/entrar')); ?>" class="mobile-nav-drawer__footer-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                <?php echo esc_html($isEn ? 'Sign in' : 'Entrar'); ?>
            </a>
            <a href="<?php echo esc_url(vinspe_url('/criar-conta')); ?>" class="mobile-nav-drawer__footer-link mobile-nav-drawer__footer-link--primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                <?php echo esc_html($isEn ? 'Create account' : 'Criar conta'); ?>
            </a>
        </div>
    <?php endif; ?>

</nav>

<!-- ══ SEARCH MODAL ══ -->
<div id="search-modal" class="search-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Busca global', 'vinspe'); ?>" aria-hidden="true">
    <div class="search-modal__backdrop" aria-hidden="true"></div>
    <div class="search-modal__panel">
        <div class="search-modal__input-wrap">
            <svg class="search-modal__input-icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
            </svg>
            <input
                id="search-modal-input"
                type="search"
                class="search-modal__input"
                placeholder="<?php echo esc_attr($isEn ? vt('search.placeholder') : __('Buscar videoclipes, artistas, diretores…', 'vinspe')); ?>"
                autocomplete="off"
                spellcheck="false"
                aria-autocomplete="list"
                aria-controls="search-listbox"
            >
            <button type="button" class="search-modal__close" aria-label="<?php esc_attr_e('Fechar busca', 'vinspe'); ?>">
                <kbd>Esc</kbd>
            </button>
        </div>
        <div id="search-modal-results" class="search-modal__results" aria-live="polite"></div>
    </div>
</div>

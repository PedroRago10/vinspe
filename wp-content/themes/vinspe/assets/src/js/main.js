/**
 * Vinspe main JavaScript entry point
 *
 * ES2022 vanilla JS. No framework dependencies.
 */

import '../css/main.css';

import { initRouter }  from './router.js';
import { init as initTheme }   from './modules/theme.js';
import { init as initReviews } from './modules/reviews.js';
import { init as initSocial }  from './modules/social.js';
import { initLiveFeed, initActionButtons, initCardLiveBubbles } from './modules/social.js';
import { init as initLists }   from './modules/lists.js';
import { init as initPlayer }  from './modules/player.js';
import { init as initSearch }  from './modules/search.js';
import { init as initAds }     from './modules/ads.js';
import { init as initListings } from './modules/listings.js';
import { init as initRankings } from './modules/rankings.js';
import { init as initListaPage } from './modules/lista-page.js';
import { init as initPerfil }       from './modules/perfil.js';
import { init as initNotifications } from './modules/notifications.js';
import { init as initFeed }          from './modules/feed.js';
import { init as initContribution } from './modules/contribution.js';

function bootstrap() {
    initTheme();
    initRouter();
    initReviews();
    initSocial();
    initLiveFeed();
    initActionButtons();
    initCardLiveBubbles();
    initLists();
    initPlayer();
    initSearch();
    initAds();
    initListings();
    initRankings();
    initListaPage();
    initPerfil();
    initNotifications();
    initFeed();
    initContribution();
    initMobileNav();
    initToasts();
    initUserMenu();
}

/**
 * Mobile nav drawer toggle.
 * Works with the new header.php that has #nav-toggle + #mobile-nav-drawer.
 */
function initMobileNav() {
    const toggle  = /** @type {HTMLButtonElement|null} */ (document.getElementById('nav-toggle'));
    const drawer  = /** @type {HTMLElement|null} */ (document.getElementById('mobile-nav-drawer'));
    const overlay = document.querySelector('.mobile-nav-overlay');

    if (!toggle || !drawer) return;

    const open = () => {
        drawer.classList.add('is-open');
        drawer.setAttribute('aria-hidden', 'false');
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', window.vinspei18n?.closeNav ?? 'Fechar menu');
        document.body.style.overflow = 'hidden';
    };

    const close = () => {
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', window.vinspei18n?.openNav ?? 'Abrir menu');
        document.body.style.overflow = '';
    };

    toggle.addEventListener('click', () => {
        const isOpen = toggle.getAttribute('aria-expanded') === 'true';
        isOpen ? close() : open();
    });

    // Close on Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            close();
            toggle.focus();
        }
    });

    // Close when clicking a nav link inside drawer
    drawer.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', close);
    });

    // Close on outside click
    document.addEventListener('click', (e) => {
        if (
            toggle.getAttribute('aria-expanded') === 'true' &&
            e.target instanceof Node &&
            !drawer.contains(e.target) &&
            !toggle.contains(e.target)
        ) {
            close();
        }
    });
}

function initUserMenu() {
    const trigger  = document.getElementById('user-menu-trigger');
    const dropdown = document.getElementById('user-menu-dropdown');
    if (!trigger || !dropdown) return;

    let closeTimer = null;

    function open() {
        clearTimeout(closeTimer);
        dropdown.hidden = false;
        // Força reflow para a transição funcionar
        dropdown.offsetHeight;
        dropdown.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
    }

    function close() {
        dropdown.classList.remove('is-open');
        trigger.setAttribute('aria-expanded', 'false');
        closeTimer = setTimeout(() => { dropdown.hidden = true; }, 180);
    }

    function toggle() {
        trigger.getAttribute('aria-expanded') === 'true' ? close() : open();
    }

    // Click toggle
    trigger.addEventListener('click', e => { e.stopPropagation(); toggle(); });

    // Hover — abre ao entrar, fecha ao sair com delay
    const wrap = document.getElementById('user-menu-wrap');
    if (wrap) {
        wrap.addEventListener('mouseenter', open);
        wrap.addEventListener('mouseleave', () => { closeTimer = setTimeout(close, 180); });
        wrap.addEventListener('focusin', open);
        wrap.addEventListener('focusout', e => {
            if (!wrap.contains(e.relatedTarget)) closeTimer = setTimeout(close, 180);
        });
    }

    // Fechar ao clicar fora
    document.addEventListener('click', e => {
        if (dropdown.classList.contains('is-open') && !wrap?.contains(e.target)) close();
    });

    // Fechar com Escape
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && dropdown.classList.contains('is-open')) {
            close();
            trigger.focus();
        }
    });
}

function initToasts() {    let region = /** @type {HTMLElement|null} */ (document.querySelector('.toast-region'));

    if (!region) {
        region = document.createElement('div');
        region.className = 'toast-region';
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'false');
        document.body.appendChild(region);
    }

    document.addEventListener('vinspe:toast', (/** @type {CustomEvent} */ event) => {
        const detail = event.detail ?? {};
        const toast = document.createElement('div');
        toast.className = `toast toast--${detail.type ?? 'info'}`;
        toast.setAttribute('role', detail.type === 'error' ? 'alert' : 'status');
        toast.textContent = detail.message ?? '';
        region.appendChild(toast);
        window.setTimeout(() => toast.remove(), 4200);
    });

    // ── Sessão expirada: banner persistente com botão de login ──────────────
    document.addEventListener('vinspe:session:expired', () => {
        // Remove qualquer banner anterior
        document.getElementById('session-expired-banner')?.remove();

        const isEn = window.vinspeLang === 'en';
        const loginUrl = window.vinspeCfg?.loginUrl
            ?? (document.querySelector('a[href*="/entrar"], a[href*="/login"]')?.href)
            ?? '/entrar';

        const banner = document.createElement('div');
        banner.id = 'session-expired-banner';
        banner.className = 'session-expired-banner';
        banner.setAttribute('role', 'alert');
        banner.setAttribute('aria-live', 'assertive');
        banner.innerHTML = `
            <span class="session-expired-banner__msg">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                ${isEn ? 'Your session has expired.' : 'Sua sessão expirou.'}
            </span>
            <a href="${loginUrl}" class="session-expired-banner__btn">
                ${isEn ? 'Sign in again' : 'Entrar novamente'}
            </a>
            <button type="button" class="session-expired-banner__close" aria-label="${isEn ? 'Dismiss' : 'Fechar'}">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        `;

        banner.querySelector('.session-expired-banner__close')?.addEventListener('click', () => {
            banner.remove();
            window._vinspeSessionExpiredShown = false;
        });

        document.body.appendChild(banner);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrap);
} else {
    bootstrap();
}

// Re-init page-specific modules after SPA navigation
document.addEventListener('vinspe:navigate:end', () => {
    // Re-run all page-specific inits — each guards with a selector check
    initReviews();
    initSocial();
    initLiveFeed();
    initActionButtons();
    initCardLiveBubbles();
    initLists();
    initPlayer();
    initListings();
    initRankings();
    initListaPage();
    initPerfil();
    initFeed();
    initContribution();
    initUserMenu();
});

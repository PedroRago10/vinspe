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
    initMobileNav();
    initToasts();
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

function initToasts() {
    let region = /** @type {HTMLElement|null} */ (document.querySelector('.toast-region'));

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
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrap);
} else {
    bootstrap();
}

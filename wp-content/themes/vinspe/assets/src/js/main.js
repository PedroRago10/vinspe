/**
 * Vinspe — Main JavaScript entry point
 *
 * ES2022 vanilla JS. No framework dependencies.
 *
 * Requirement 14.2 — Dark mode via prefers-color-scheme + manual toggle.
 * Requirement 14.3 — Persist theme preference.
 * Requirement 14.5 — SPA-like navigation via History API.
 * Requirement 14.6 — Accessibility: ARIA, keyboard navigation.
 */

import '../css/main.css';

import { initRouter }  from './router.js';
import { init as initTheme }   from './modules/theme.js';
import { init as initReviews } from './modules/reviews.js';
import { init as initSocial }  from './modules/social.js';
import { init as initPlayer }  from './modules/player.js';
import { init as initSearch }  from './modules/search.js';
import { init as initAds }     from './modules/ads.js';

/**
 * Bootstrap all modules once the DOM is ready.
 */
function bootstrap() {
    // Theme must be first to avoid flash of wrong theme.
    initTheme();

    // SPA router.
    initRouter();

    // Feature modules.
    initReviews();
    initSocial();
    initPlayer();
    initSearch();
    initAds();

    // Mobile nav toggle.
    initMobileNav();

    console.debug('[Vinspe] Theme loaded.');
}

/**
 * Wire up the mobile navigation toggle button.
 */
function initMobileNav() {
    const toggle = document.getElementById('nav-toggle');
    const nav    = document.getElementById('primary-nav');

    if (!toggle || !nav) return;

    toggle.addEventListener('click', () => {
        const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
        const newState   = !isExpanded;

        toggle.setAttribute('aria-expanded', newState ? 'true' : 'false');
        toggle.setAttribute(
            'aria-label',
            newState
                ? (window.vinspei18n?.closeNav ?? 'Fechar menu de navegação')
                : (window.vinspei18n?.openNav  ?? 'Abrir menu de navegação')
        );
        nav.classList.toggle('is-open', newState);
        nav.setAttribute('aria-hidden', newState ? 'false' : 'true');
    });

    // Close nav on Escape.
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            toggle.setAttribute('aria-expanded', 'false');
            nav.classList.remove('is-open');
            nav.setAttribute('aria-hidden', 'true');
            toggle.focus();
        }
    });
}

// Run on DOMContentLoaded.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrap);
} else {
    bootstrap();
}

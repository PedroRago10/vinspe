/**
 * Vinspe — ThemeManager
 *
 * Manages dark/light mode:
 *   1. Reads system preference via matchMedia.
 *   2. Reads persisted preference from localStorage.
 *   3. Reads persisted preference from user profile (via REST API).
 *   4. Applies [data-theme] attribute to <html>.
 *   5. Provides toggle() for the UI button.
 *   6. Persists changes to localStorage and (if logged in) to user profile.
 *
 * Requirement 14.2 — Dark mode via prefers-color-scheme + manual toggle.
 * Requirement 14.3 — Persist theme preference in localStorage / user profile.
 */

import { apiPost } from '../utils/api.js';

const STORAGE_KEY = 'vinspe_theme';
const ATTR        = 'data-theme';
const TOGGLE_BTN  = '#theme-toggle';

/** @typedef {'dark'|'light'} Theme */

/**
 * Resolve the effective theme from all sources (priority: profile > localStorage > system).
 *
 * @returns {Theme}
 */
function resolveTheme() {
    // 1. Server-side preference injected by PHP (highest priority when logged in).
    const serverPref = /** @type {string|undefined} */ (window.vinspeCfg?.userTheme);
    if (serverPref === 'dark' || serverPref === 'light') {
        return serverPref;
    }

    // 2. localStorage.
    const stored = localStorage.getItem(STORAGE_KEY);
    if (stored === 'dark' || stored === 'light') {
        return stored;
    }

    // 3. System preference.
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

/**
 * Apply a theme to the <html> element and update the toggle button state.
 *
 * @param {Theme} theme
 */
function applyTheme(theme) {
    document.documentElement.setAttribute(ATTR, theme);

    const btn = /** @type {HTMLButtonElement|null} */ (document.querySelector(TOGGLE_BTN));
    if (btn) {
        btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
        btn.setAttribute(
            'aria-label',
            theme === 'dark'
                ? (window.vinspei18n?.switchToLight ?? 'Mudar para modo claro')
                : (window.vinspei18n?.switchToDark  ?? 'Mudar para modo escuro')
        );
    }
}

/**
 * Persist the theme preference.
 *
 * @param {Theme} theme
 */
async function persistTheme(theme) {
    localStorage.setItem(STORAGE_KEY, theme);

    // Sync to user profile if logged in.
    if (window.vinspeCfg?.isLoggedIn) {
        try {
            await apiPost('/users/me/preferences', { theme });
        } catch (err) {
            // Non-critical — localStorage is the fallback.
            console.warn('[ThemeManager] Could not persist theme to profile:', err);
        }
    }
}

/**
 * Toggle between dark and light mode.
 */
export async function toggle() {
    const current = document.documentElement.getAttribute(ATTR);
    const next    = /** @type {Theme} */ (current === 'dark' ? 'light' : 'dark');
    applyTheme(next);
    await persistTheme(next);
}

/**
 * Initialise the ThemeManager.
 * Call once on DOMContentLoaded.
 */
export function init() {
    // Apply theme immediately to avoid flash of wrong theme.
    applyTheme(resolveTheme());

    // Wire up the toggle button.
    const btn = document.querySelector(TOGGLE_BTN);
    if (btn) {
        btn.addEventListener('click', toggle);
    }

    // React to system preference changes (when no manual override is set).
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
        const stored = localStorage.getItem(STORAGE_KEY);
        if (!stored) {
            applyTheme(e.matches ? 'dark' : 'light');
        }
    });
}

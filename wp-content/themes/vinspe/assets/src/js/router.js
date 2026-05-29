/**
 * Vinspe — SPA-like Router
 *
 * Intercepts [data-spa-link] anchor clicks and uses the History API
 * to navigate without full page reloads. Dispatches custom events so
 * other modules can react to route changes.
 *
 * Requirement 14.5 — SPA-like navigation via History API.
 */

/** @type {AbortController|null} */
let currentFetch = null;

/**
 * Navigate to a URL using the History API.
 *
 * @param {string} url  Destination URL (same origin).
 * @param {boolean} [pushState=true]  Whether to push a new history entry.
 * @returns {Promise<void>}
 */
export async function navigate(url, pushState = true) {
    // Abort any in-flight navigation.
    if (currentFetch) {
        currentFetch.abort();
    }
    currentFetch = new AbortController();

    dispatch('vinspe:navigate:start', { url });

    // Announce navigation to screen readers.
    announceNavigation();

    try {
        const response = await fetch(url, {
            signal: currentFetch.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const html = await response.text();
        const doc  = new DOMParser().parseFromString(html, 'text/html');

        // Swap <main> content.
        const newMain = doc.querySelector('#main-content');
        const curMain = document.querySelector('#main-content');

        if (newMain && curMain) {
            curMain.innerHTML = newMain.innerHTML;
            // Sync classes from the new page's <main> (e.g. contribuir-page, mv-page, etc.)
            curMain.className = newMain.className;
        }

        // Update <title>.
        const newTitle = doc.querySelector('title');
        if (newTitle) {
            document.title = newTitle.textContent ?? '';
        }

        if (pushState) {
            history.pushState({ url }, document.title, url);
        }

        // Move focus to main content for keyboard / screen-reader users.
        curMain?.focus();

        dispatch('vinspe:navigate:end', { url, doc });

    } catch (err) {
        if (err instanceof DOMException && err.name === 'AbortError') {
            return; // Navigation was superseded — not an error.
        }
        // Fall back to a full page load.
        window.location.href = url;
    } finally {
        currentFetch = null;
    }
}

/**
 * Dispatch a custom event on the document.
 *
 * @param {string} name
 * @param {object} [detail={}]
 */
export function dispatch(name, detail = {}) {
    document.dispatchEvent(new CustomEvent(name, { bubbles: true, detail }));
}

/**
 * Handle click events on [data-spa-link] anchors.
 *
 * @param {MouseEvent} event
 */
export function handleLinkClick(event) {
    const anchor = /** @type {HTMLElement} */ (event.target).closest('[data-spa-link]');
    if (!anchor) return;

    const href = anchor.getAttribute('href');
    if (!href) return;

    // Only intercept same-origin, non-download, non-external links.
    try {
        const target = new URL(href, window.location.origin);
        if (
            target.origin !== window.location.origin ||
            anchor.hasAttribute('download') ||
            anchor.getAttribute('target') === '_blank'
        ) {
            return;
        }

        event.preventDefault();
        navigate(target.href);
    } catch {
        // Malformed URL — let the browser handle it.
    }
}

/**
 * Handle browser back/forward navigation.
 *
 * @param {PopStateEvent} event
 */
export function handlePopState(event) {
    const url = event.state?.url ?? window.location.href;
    navigate(url, false);
}

/**
 * Announce navigation start to screen readers via an ARIA live region.
 */
function announceNavigation() {
    let region = document.getElementById('spa-announcer');
    if (!region) {
        region = document.createElement('div');
        region.id = 'spa-announcer';
        region.setAttribute('aria-live', 'assertive');
        region.setAttribute('aria-atomic', 'true');
        region.className = 'sr-only';
        document.body.appendChild(region);
    }
    region.textContent = window.vinspei18n?.loading ?? 'Carregando…';
}

/**
 * Initialise the router — attach event listeners.
 */
export function initRouter() {
    document.addEventListener('click', handleLinkClick);
    window.addEventListener('popstate', handlePopState);

    // Store the initial state so back-navigation works from the first page.
    history.replaceState({ url: window.location.href }, document.title, window.location.href);
}

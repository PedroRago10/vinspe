/**
 * Vinspe — Search module
 *
 * Provides:
 *   - Debounced autocomplete suggestions via REST API.
 *   - Keyboard navigation within the suggestions listbox.
 *   - ARIA combobox pattern for screen-reader compatibility.
 *
 * Requirement 14.6 — ARIA combobox / listbox pattern.
 */

import { apiGet } from '../utils/api.js';

const DEBOUNCE_MS = 300;
const MIN_CHARS   = 2;

/** @type {ReturnType<typeof setTimeout>|null} */
let debounceTimer = null;

/** @type {AbortController|null} */
let currentRequest = null;

/**
 * Render suggestion items into the listbox.
 *
 * @param {HTMLUListElement} listbox
 * @param {Array<{id: number, title: string, type: string, url: string}>} suggestions
 * @param {HTMLInputElement} input
 */
function renderSuggestions(listbox, suggestions, input) {
    listbox.innerHTML = '';

    if (!suggestions.length) {
        listbox.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        return;
    }

    suggestions.forEach((item, index) => {
        const li = document.createElement('li');
        li.id        = `suggestion-${index}`;
        li.role      = 'option';
        li.className = 'search-suggestion';
        li.setAttribute('aria-selected', 'false');
        li.dataset.url = item.url;

        li.innerHTML = `
            <span class="search-suggestion__title">${escapeHtml(item.title)}</span>
            <span class="search-suggestion__type">${escapeHtml(item.type)}</span>
        `;

        li.addEventListener('click', () => {
            input.value = item.title;
            listbox.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            window.location.href = item.url;
        });

        listbox.appendChild(li);
    });

    listbox.hidden = false;
    input.setAttribute('aria-expanded', 'true');
}

/**
 * Escape HTML special characters.
 *
 * @param {string} str
 * @returns {string}
 */
function escapeHtml(str) {
    return str
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

/**
 * Attach autocomplete behaviour to a search input.
 *
 * @param {HTMLInputElement} input
 * @param {HTMLUListElement} listbox
 */
function attachAutocomplete(input, listbox) {
    let activeIndex = -1;

    input.addEventListener('input', () => {
        const query = input.value.trim();

        if (debounceTimer) clearTimeout(debounceTimer);
        if (currentRequest) currentRequest.abort();

        if (query.length < MIN_CHARS) {
            listbox.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            return;
        }

        debounceTimer = setTimeout(async () => {
            currentRequest = new AbortController();
            try {
                const result = await apiGet('/search/suggestions', { q: query, limit: 8 }, currentRequest.signal);
                renderSuggestions(listbox, result.data ?? [], input);
                activeIndex = -1;
            } catch (err) {
                if (/** @type {any} */ (err)?.name !== 'AbortError') {
                    console.warn('[Search] Autocomplete failed:', err);
                }
            }
        }, DEBOUNCE_MS);
    });

    input.addEventListener('keydown', (e) => {
        const items = /** @type {NodeListOf<HTMLLIElement>} */ (listbox.querySelectorAll('[role="option"]'));
        if (!items.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIndex = Math.min(activeIndex + 1, items.length - 1);
            updateActive(items, activeIndex, input);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex = Math.max(activeIndex - 1, -1);
            updateActive(items, activeIndex, input);
        } else if (e.key === 'Enter' && activeIndex >= 0) {
            e.preventDefault();
            const url = items[activeIndex]?.dataset.url;
            if (url) window.location.href = url;
        } else if (e.key === 'Escape') {
            listbox.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            activeIndex = -1;
        }
    });

    // Close on outside click.
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Node) || !input.parentElement?.contains(e.target)) {
            listbox.hidden = true;
            input.setAttribute('aria-expanded', 'false');
        }
    });
}

/**
 * Update the active descendant.
 *
 * @param {NodeListOf<HTMLLIElement>} items
 * @param {number} index
 * @param {HTMLInputElement} input
 */
function updateActive(items, index, input) {
    items.forEach((item, i) => {
        const isActive = i === index;
        item.setAttribute('aria-selected', isActive ? 'true' : 'false');
        item.classList.toggle('is-active', isActive);
    });

    if (index >= 0 && items[index]) {
        input.setAttribute('aria-activedescendant', items[index].id);
    } else {
        input.removeAttribute('aria-activedescendant');
    }
}

/**
 * Initialise the search module.
 */
export function init() {
    const input   = /** @type {HTMLInputElement|null} */ (document.querySelector('#header-search'));
    const listbox = /** @type {HTMLUListElement|null} */ (document.querySelector('#search-suggestions'));

    if (input && listbox) {
        attachAutocomplete(input, listbox);
    }

    // Re-init after SPA navigation.
    document.addEventListener('vinspe:navigate:end', () => {
        const newInput   = /** @type {HTMLInputElement|null} */ (document.querySelector('#header-search'));
        const newListbox = /** @type {HTMLUListElement|null} */ (document.querySelector('#search-suggestions'));
        if (newInput && newListbox) {
            attachAutocomplete(newInput, newListbox);
        }
    });
}

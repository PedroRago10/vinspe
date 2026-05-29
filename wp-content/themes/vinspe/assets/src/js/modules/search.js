/**
 * Vinspe — Search Module (Spotlight-style)
 *
 * - Cmd/Ctrl+K ou clique no campo abre o modal
 * - Busca debounced via REST
 * - Resultados agrupados por tipo (Videoclipe, Artista, Diretor)
 * - Histórico de buscas recentes (localStorage)
 * - Navegação por teclado completa
 * - Esc fecha
 */

import { apiGet } from '../utils/api.js';

const DEBOUNCE_MS  = 250;
const MIN_CHARS    = 2;
const MAX_RECENT   = 6;
const LS_KEY       = 'vinspe_search_recent';

let debounceTimer  = null;
let currentRequest = null;
let isOpen         = false;
let activeIndex    = -1;
let allItems       = [];

// ── Helpers ───────────────────────────────────────────────────────────────────

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function getRecent() {
    try { return JSON.parse(localStorage.getItem(LS_KEY) ?? '[]'); } catch { return []; }
}

function addRecent(item) {
    const list = getRecent().filter(r => r.url !== item.url);
    list.unshift({ title: item.title, type: item.type, url: item.url });
    localStorage.setItem(LS_KEY, JSON.stringify(list.slice(0, MAX_RECENT)));
}

function clearRecent() {
    localStorage.removeItem(LS_KEY);
}

// ── Icons por tipo ────────────────────────────────────────────────────────────

const TYPE_META = {
    Video:    { label: () => window.vinspeLang === 'en' ? 'Music Video' : 'Videoclipe', icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>`, color: '#ff6a78' },
    Artist:   { label: () => window.vinspeLang === 'en' ? 'Artist'      : 'Artista',    icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>`, color: '#a78bfa' },
    Director: { label: () => window.vinspeLang === 'en' ? 'Director'    : 'Diretor',    icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1"/><path d="M20.2 20.2c2.04-2.03.02-7.36-4.5-11.9C11.17 3.76 5.84 1.74 3.8 3.8c-2.04 2.04-.02 7.37 4.5 11.9 4.52 4.52 9.85 6.54 11.9 4.5z"/><path d="M15.7 15.7c4.52-4.53 6.54-9.86 4.5-11.9-2.04-2.04-7.37-.02-11.9 4.5"/></svg>`, color: '#34d399' },
    Studio:   { label: () => window.vinspeLang === 'en' ? 'Studio'      : 'Produtora',  icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>`, color: '#f6b73c' },
    User:     { label: () => window.vinspeLang === 'en' ? 'Profile'     : 'Perfil',     icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>`, color: '#60a5fa' },
};

// ── DOM helpers ───────────────────────────────────────────────────────────────

function getModal()   { return document.getElementById('search-modal'); }
function getInput()   { return document.getElementById('search-modal-input'); }
function getResults() { return document.getElementById('search-modal-results'); }

// ── Open / Close ──────────────────────────────────────────────────────────────

function openModal() {
    if (isOpen) return;
    isOpen = true;

    const modal = getModal();
    if (!modal) return;

    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';

    const input = getInput();
    if (input) {
        input.value = '';
        setTimeout(() => input.focus(), 50);
    }

    renderRecent();
    activeIndex = -1;
    allItems    = [];
}

function closeModal() {
    if (!isOpen) return;
    isOpen = false;

    const modal = getModal();
    if (!modal) return;

    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';

    if (debounceTimer) clearTimeout(debounceTimer);
    if (currentRequest) currentRequest.abort();
}

// ── Render ─────────────────────────────────────────────────────────────────────

function renderRecent() {
    const results = getResults();
    if (!results) return;

    const recent = getRecent();
    if (!recent.length) {
        results.innerHTML = `
            <div class="search-modal__empty">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <p>${window.vinspeLang === 'en' ? 'Search music videos, artists, directors and studios.' : 'Busque videoclipes, artistas, diretores e produtoras.'}</p>
            </div>`;
        allItems = [];
        return;
    }

    const items = recent.map(r => ({ ...r, isRecent: true }));
    allItems = items;

    results.innerHTML = `
        <div class="search-modal__section">
            <div class="search-modal__section-header">
                <span>${window.vinspeLang === 'en' ? 'Recent searches' : 'Buscas recentes'}</span>
                <button type="button" class="search-modal__clear-recent" id="clear-recent">${window.vinspeLang === 'en' ? 'Clear' : 'Limpar'}</button>
            </div>
            <ul class="search-modal__list" role="listbox" id="search-listbox">
                ${items.map((item, i) => renderItem(item, i)).join('')}
            </ul>
        </div>`;

    attachItemEvents();
    attachClearRecent();
}

function renderResults(suggestions, query) {
    const results = getResults();
    if (!results) return;

    if (!suggestions.length) {
        results.innerHTML = `
            <div class="search-modal__empty">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <p>${window.vinspeLang === 'en' ? `No results for <strong>"${esc(query)}"</strong>.` : `Nenhum resultado para <strong>"${esc(query)}"</strong>.`}</p>
            </div>`;
        allItems = [];
        activeIndex = -1;
        return;
    }

    // Agrupar por tipo
    const groups = {};
    suggestions.forEach(s => {
        const meta = TYPE_META[s.type] ?? { label: s.type, icon: '', color: '#fff' };
        if (!groups[s.type]) groups[s.type] = { meta, items: [] };
        groups[s.type].items.push(s);
    });

    allItems = suggestions;
    let globalIdx = 0;

    const sectionsHtml = Object.entries(groups).map(([type, group]) => {
        const itemsHtml = group.items.map(item => {
            const html = renderItem(item, globalIdx, query);
            globalIdx++;
            return html;
        }).join('');

        return `
        <div class="search-modal__section">
            <div class="search-modal__section-header">
                <span style="color:${group.meta.color}">${group.meta.icon}</span>
                <span>${esc(typeof group.meta.label === 'function' ? group.meta.label() : group.meta.label)}</span>
            </div>
            <ul class="search-modal__list" role="listbox">
                ${itemsHtml}
            </ul>
        </div>`;
    }).join('');

    results.innerHTML = `
        <div class="search-modal__results-inner">
            ${sectionsHtml}
        </div>
        <div class="search-modal__footer">
            <span><kbd>↑↓</kbd> ${window.vinspeLang === 'en' ? 'navigate' : 'navegar'}</span>
            <span><kbd>Enter</kbd> ${window.vinspeLang === 'en' ? 'open' : 'abrir'}</span>
            <span><kbd>Esc</kbd> ${window.vinspeLang === 'en' ? 'close' : 'fechar'}</span>
        </div>`;

    attachItemEvents();
    activeIndex = -1;
}

function renderItem(item, index, query = '') {
    const meta = TYPE_META[item.type] ?? { label: () => item.type, icon: '', color: '#888' };
    const title = query ? highlightQuery(item.title, query) : esc(item.title);

    // Para usuários com avatar, mostrar foto em vez do ícone
    let iconHtml;
    if (item.type === 'User' && item.avatar_url) {
        iconHtml = `<img src="${esc(item.avatar_url)}" alt="" width="28" height="28" class="search-modal__item-avatar" loading="lazy">`;
    } else if (item.isRecent) {
        iconHtml = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>`;
    } else {
        iconHtml = meta.icon;
    }

    // Subtítulo: @login para usuários
    const subtitle = item.type === 'User' && item.login
        ? `@${esc(item.login)}`
        : esc(typeof meta.label === 'function' ? meta.label() : meta.label);

    return `
<li class="search-modal__item" role="option" aria-selected="false"
    data-search-idx="${index}" data-url="${esc(item.url)}"
    data-title="${esc(item.title)}" data-type="${esc(item.type)}">
    <span class="search-modal__item-icon ${item.type === 'User' && item.avatar_url ? 'search-modal__item-icon--avatar' : ''}" style="color:${meta.color}">${iconHtml}</span>
    <span class="search-modal__item-body">
        <span class="search-modal__item-title">${title}</span>
        <span class="search-modal__item-type">${subtitle}</span>
    </span>
    <svg class="search-modal__item-arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
</li>`;
}

function highlightQuery(title, query) {
    const escaped  = esc(title);
    const escapedQ = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    try {
        return escaped.replace(new RegExp(`(${escapedQ})`, 'gi'), '<mark>$1</mark>');
    } catch {
        return escaped;
    }
}

function attachItemEvents() {
    const results = getResults();
    if (!results) return;

    results.querySelectorAll('.search-modal__item').forEach(el => {
        el.addEventListener('mouseenter', () => {
            setActive(parseInt(el.dataset.searchIdx ?? '-1', 10));
        });
        el.addEventListener('click', () => {
            navigateTo(parseInt(el.dataset.searchIdx ?? '-1', 10));
        });
    });
}

function attachClearRecent() {
    document.getElementById('clear-recent')?.addEventListener('click', e => {
        e.stopPropagation();
        clearRecent();
        renderRecent();
    });
}

// ── Navigation ────────────────────────────────────────────────────────────────

function setActive(index) {
    activeIndex = index;
    const items = getResults()?.querySelectorAll('.search-modal__item') ?? [];
    items.forEach((el, i) => {
        const active = i === index;
        el.classList.toggle('is-active', active);
        el.setAttribute('aria-selected', String(active));
        if (active) el.scrollIntoView({ block: 'nearest' });
    });
}

function navigateTo(index) {
    const item = allItems[index];
    if (!item) return;
    addRecent(item);
    closeModal();
    window.location.href = item.url;
}

// ── Search ────────────────────────────────────────────────────────────────────

async function search(query) {
    const results = getResults();
    if (!results) return;

    if (query.length < MIN_CHARS) {
        renderRecent();
        return;
    }

    // Loading state
    results.innerHTML = `<div class="search-modal__loading"><span class="search-modal__spinner"></span></div>`;

    if (currentRequest) currentRequest.abort();
    currentRequest = new AbortController();

    try {
        const res = await apiGet('/search/suggestions', { q: query, limit: 10 }, currentRequest.signal);
        const suggestions = Array.isArray(res.data) ? res.data : [];
        renderResults(suggestions, query);
    } catch (err) {
        if (err?.name === 'AbortError') return;
        results.innerHTML = `<div class="search-modal__empty"><p>${window.vinspeLang === 'en' ? 'Search error. Please try again.' : 'Erro ao buscar. Tente novamente.'}</p></div>`;
    }
}

// ── Init ─────────────────────────────────────────────────────────────────────

let _searchInit = false;

export function init() {
    if (_searchInit) return;
    _searchInit = true;

    // Cmd/Ctrl + K
    document.addEventListener('keydown', e => {
        if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
            e.preventDefault();
            isOpen ? closeModal() : openModal();
        }
        if (e.key === 'Escape' && isOpen) closeModal();
    });

    // Clique no campo do header abre o modal
    document.addEventListener('click', e => {
        const trigger = e.target?.closest('[data-search-trigger]');
        if (trigger) { e.preventDefault(); openModal(); }
    });

    // Overlay click fecha
    document.addEventListener('click', e => {
        if (isOpen && e.target?.closest('#search-modal') && !e.target?.closest('.search-modal__panel')) {
            closeModal();
        }
    });

    // Input no modal
    document.addEventListener('input', e => {
        if (e.target?.id !== 'search-modal-input') return;
        const query = e.target.value.trim();

        if (debounceTimer) clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => search(query), DEBOUNCE_MS);
    });

    // Teclado no modal
    document.addEventListener('keydown', e => {
        if (!isOpen || e.target?.id !== 'search-modal-input') return;

        const items = getResults()?.querySelectorAll('.search-modal__item') ?? [];
        const count = items.length;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive(Math.min(activeIndex + 1, count - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive(Math.max(activeIndex - 1, -1));
        } else if (e.key === 'Enter') {
            if (activeIndex >= 0) {
                e.preventDefault();
                navigateTo(activeIndex);
            } else {
                // Submit: navega para página de busca
                const query = getInput()?.value?.trim() ?? '';
                if (query) {
                    closeModal();
                    window.location.href = `/busca?q=${encodeURIComponent(query)}`;
                }
            }
        }
    });
}

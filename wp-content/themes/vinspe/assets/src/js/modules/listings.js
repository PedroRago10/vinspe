/**
 * Vinspe — Listings module (/videoclipes)
 * - Infinite scroll (IntersectionObserver)
 * - Tab "Favoritos" uses GET /users/me/favorites endpoint
 * - Favorite/like state reflected in AJAX-rendered cards
 * - Chip bar excludes 'tab' key
 * - btn-favorite class on star button
 */
import { apiGet, apiPost, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';

const DEBOUNCE_MS = 320;
const SKELETON_N  = 12;

const TAB_ORDER = {
    recentes:  { order_by: 'created_at',   order_dir: 'DESC' },
    avaliados: { order_by: 'avg_rating',   order_dir: 'DESC' },
    revistos:  { order_by: 'rating_count', order_dir: 'DESC' },
};

// 'curtidos' (Favoritos) uses a different endpoint entirely

const CHIP_LABELS = {
    genre:      (v, m) => (window.vinspeLang === 'en' ? 'Genre: ' : 'Genero: ') + (m.genreMap[v] ?? v),
    country:    (v, m) => (window.vinspeLang === 'en' ? 'Country: ' : 'Pais: ') + (m.countryMap[v] ?? v),
    year:       (v)    => (window.vinspeLang === 'en' ? 'Year: ' : 'Ano: ') + v,
    min_rating: (v)    => (window.vinspeLang === 'en' ? 'Min rating: ' : 'Nota min.: ') + parseFloat(v).toFixed(1),
    only_rated: ()     => window.vinspeLang === 'en' ? 'Rated only' : 'So com avaliacoes',
};

let abortCtrl    = null;
let debounceTimer = null;
let activeFilters = {};
let currentTab   = 'recentes';
let currentPage  = 1;
let totalPages   = 1;
let totalLoaded  = 0;
let perPage      = 24;
let genreMap     = {};
let countryMap   = {};
let baseUrl      = '/videoclipes';
let observer     = null;
let drawerOpen   = false;
let focusBefore  = null;
let userFavoriteIds = new Set();
let userLikedIds    = new Set();

const $grid     = () => document.getElementById('listings-grid');
const $count    = () => document.querySelector('.listings-results__count');
const $chipBar  = () => document.getElementById('chip-bar');
const $toggle   = () => document.getElementById('filter-toggle');
const $drawer   = () => document.getElementById('filter-drawer');
const $dBody    = () => document.querySelector('.filter-drawer__body');
const $dClose   = () => document.getElementById('filter-drawer-close');
const $dBg      = () => document.getElementById('filter-drawer-backdrop');
const $form     = () => document.getElementById('filter-form');
const $sentinel = () => document.getElementById('listings-sentinel');

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function renderCard(mv) {
    const url    = mv.slug ? `/videoclipe/${esc(mv.slug)}` : '#';
    const title  = esc(mv.title ?? mv.title_pt_br ?? 'Videoclipe');
    const artist = esc(mv.artist_name ?? '');
    const year   = mv.release_year ? esc(String(mv.release_year)) : '';
    const rating = mv.avg_rating != null ? parseFloat(String(mv.avg_rating)).toFixed(1) : null;
    const likes  = mv.like_count ?? 0;
    const thumb  = mv.thumb_large ?? mv.thumb_original ?? '';
    const id     = mv.id ?? 0;
    const rcount = mv.rating_count ?? 0;
    const grads  = [
        'linear-gradient(135deg,#36070e,#bc1f2e 48%,#11090b)',
        'linear-gradient(135deg,#090a16,#263a7e 48%,#08080a)',
        'linear-gradient(135deg,#071711,#178a55 45%,#08080a)',
        'linear-gradient(135deg,#1b1206,#d46b1f 48%,#090807)',
    ];
    const fallback = grads[id % grads.length];
    const isFav  = userFavoriteIds.has(id);
    const isLiked = userLikedIds.has(id);

    return `
<article class="video-card" data-video-card data-mv-id="${id}">
  <a class="video-card__media" href="${url}" tabindex="-1" aria-hidden="true" style="${thumb ? '' : `background:${fallback};`}">
    ${thumb ? `<img class="video-card__image" src="${esc(thumb)}" alt="" loading="lazy" decoding="async" width="640" height="360">` : `<div class="video-card__placeholder" aria-hidden="true"><span class="video-card__placeholder-beam video-card__placeholder-beam--one"></span><span class="video-card__placeholder-beam video-card__placeholder-beam--two"></span><span class="video-card__placeholder-frame"></span></div>`}
    <span class="video-card__overlay" aria-hidden="true"></span>
    ${rating ? `<span class="video-card__rating-badge" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>${esc(rating)}</span>` : ''}
    <span class="video-card__play" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>
  </a>
  <div class="video-card__body">
    <div class="video-card__meta">${artist ? `<span class="video-card__artist">${artist}</span>` : ''}${year ? `<span class="video-card__year">${year}</span>` : ''}</div>
    <h3 class="video-card__title"><a href="${url}">${title}</a></h3>
    <div class="video-card__footer">
      <span class="video-card__review-count">${rcount} ${rcount === 1 ? (window.vinspeLang === 'en' ? 'review' : 'review') : (window.vinspeLang === 'en' ? 'reviews' : 'reviews')}</span>
      <div class="video-card__actions" aria-label="${window.vinspeLang === 'en' ? 'Quick actions' : 'Acoes rapidas'}">
        <button class="btn-icon btn-favorite vinspe-action-btn vinspe-action-btn--star${isFav ? ' is-active' : ''}" type="button" data-mv-id="${id}" aria-label="${isFav ? (window.vinspeLang === 'en' ? 'Remove from favorites' : 'Remover dos favoritos') : (window.vinspeLang === 'en' ? 'Favorite' : 'Favoritar')}" aria-pressed="${isFav}">
          <svg class="vinspe-action-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="${isFav ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
          <span class="vinspe-action-btn__tooltip">${isFav ? (window.vinspeLang === 'en' ? 'Remove from favorites' : 'Remover dos favoritos') : (window.vinspeLang === 'en' ? 'Favorite' : 'Favoritar')}</span>
        </button>
        <button class="btn-icon btn-like vinspe-action-btn vinspe-action-btn--heart${isLiked ? ' is-active' : ''}" type="button" data-object-type="music_video" data-object-id="${id}" data-hydrated="1" aria-pressed="${isLiked}" aria-label="${window.vinspeLang === 'en' ? `Like (${likes})` : `Curtir (${likes})`}">
          <span class="vinspe-action-btn__ripple" aria-hidden="true"></span>
          <span class="vinspe-action-btn__particles" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
          <svg class="vinspe-action-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="${isLiked ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
          <span class="vinspe-action-btn__count" aria-live="polite" aria-atomic="true">${likes > 0 ? likes : ''}</span>
          <span class="vinspe-action-btn__tooltip">${window.vinspeLang === 'en' ? 'Like' : 'Curtir'}</span>
        </button>
        <button class="btn-icon vinspe-action-btn vinspe-action-btn--add btn-list-add" type="button" data-mv-id="${id}" aria-label="${window.vinspeLang === 'en' ? 'Add to list' : 'Adicionar a lista'}" aria-pressed="false">
          <svg class="vinspe-action-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          <span class="vinspe-action-btn__tooltip">${window.vinspeLang === 'en' ? 'Add to list' : 'Adicionar a lista'}</span>
        </button>
      </div>
    </div>
  </div>
</article>`;
}

function showSkeletons() {
    const g = $grid(); if (!g) return;
    g.setAttribute('aria-busy','true');
    g.innerHTML = Array(SKELETON_N).fill(null).map(() =>
        `<div class="skeleton-card listings-skeleton" aria-hidden="true"><div class="listings-skeleton__media"></div><div class="listings-skeleton__body"><div class="listings-skeleton__line listings-skeleton__line--short"></div><div class="listings-skeleton__line"></div></div></div>`
    ).join('');
}

function buildParams(page = 1) {
    const p = { page, per_page: perPage, ...(TAB_ORDER[currentTab] ?? TAB_ORDER.recentes) };

    // Favorites tab: use dedicated filter instead of a different order_by
    if (currentTab === 'curtidos') {
        p.favorited_by_me = '1';
        p.order_by = 'created_at';
        p.order_dir = 'DESC';
    }

    if (activeFilters.genre) {
        const sel = document.getElementById('filter-genre');
        const opt = sel?.querySelector(`option[value="${CSS.escape(activeFilters.genre)}"]`);
        if (opt?.dataset.termId) p.genre_id = opt.dataset.termId;
    }
    if (activeFilters.country)    p.country_code = activeFilters.country;
    if (activeFilters.year)       p.year         = activeFilters.year;
    if (activeFilters.min_rating && parseFloat(activeFilters.min_rating) > 0) p.min_rating = activeFilters.min_rating;
    if (activeFilters.only_rated === '1' && !p.min_rating) p.min_rating = '0.1';
    return p;
}

function buildUrl(page = 1) {
    const q = new URLSearchParams();
    if (currentTab !== 'recentes') q.set('tab', currentTab);
    Object.entries(activeFilters).forEach(([k,v]) => { if (v) q.set(k, v); });
    if (page > 1) q.set('paged', String(page));
    const qs = q.toString();
    return baseUrl + (qs ? '?' + qs : '');
}

// All tabs now use /music-videos — favorites use favorited_by_me=1 param
async function fetchAndRender(page = 1, append = false) {
    if (abortCtrl) abortCtrl.abort();
    abortCtrl = new AbortController();
    if (!append) showSkeletons();

    try {
        const res   = await apiGet('/music-videos', buildParams(page), abortCtrl.signal);
        const items = Array.isArray(res.data) ? res.data : [];
        const meta  = res.meta ?? {};

        totalPages  = meta.total_pages ?? 1;
        currentPage = meta.page ?? page;
        const total = meta.total ?? 0;

        const g = $grid(); if (!g) return;
        g.setAttribute('aria-busy','false');

        if (append) {
            totalLoaded += items.length;
            items.forEach(mv => g.insertAdjacentHTML('beforeend', renderCard(mv)));
        } else {
            totalLoaded = items.length;
            if (items.length === 0) {
                const emptyMsg = currentTab === 'curtidos'
                    ? (window.vinspeLang === 'en'
                        ? 'You have no favorites yet. <a href="' + esc(baseUrl) + '" class="btn btn--outline btn--sm" style="margin-top:.5rem">Explore</a>'
                        : 'Você ainda não tem favoritos. <a href="' + esc(baseUrl) + '" class="btn btn--outline btn--sm" style="margin-top:.5rem">Explorar</a>')
                    : (window.vinspeLang === 'en'
                        ? 'No music videos found with these filters. <a href="' + esc(baseUrl) + '" class="btn btn--outline btn--sm" style="margin-top:.5rem">View all</a>'
                        : 'Nenhum videoclipe encontrado com esses filtros. <a href="' + esc(baseUrl) + '" class="btn btn--outline btn--sm" style="margin-top:.5rem">Ver todos</a>');
                g.innerHTML = `<div class="listings-empty"><svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg><p>${emptyMsg}</p></div>`;
            } else {
                g.innerHTML = items.map(renderCard).join('');
            }
        }

        document.dispatchEvent(new CustomEvent('vinspe:cards:rendered', { detail: { root: g } }));

        const c = $count();
        if (c) c.textContent = window.vinspeLang === 'en'
            ? (total === 1 ? '1 result' : `${total} results`)
            : (total === 1 ? '1 resultado' : `${total} resultados`);

        updateSentinel();
        history.pushState({ tab: currentTab, filters: activeFilters, page: currentPage }, '', buildUrl(currentPage));

    } catch (err) {
        if (err.name === 'AbortError') return;
        if (err.status === 401 && currentTab === 'curtidos') {
            const g = $grid();
            if (g) { g.setAttribute('aria-busy','false'); g.innerHTML = `<div class="listings-empty"><p>Faça login para ver seus favoritos.</p></div>`; }
            return;
        }
        const g = $grid();
        if (g) {
            g.setAttribute('aria-busy','false');
            g.innerHTML = `<p class="listings-error">Erro ao carregar. <button type="button" class="btn btn--ghost btn--sm" id="listings-retry">Tentar novamente</button></p>`;
            document.getElementById('listings-retry')?.addEventListener('click', () => fetchAndRender(page, append), { once: true });
        }
        dispatch('vinspe:toast', { message: err.message ?? 'Erro ao carregar.', type: 'error' });
    } finally {
        abortCtrl = null;
    }
}

function scheduleFilter(immediate = false) {
    clearTimeout(debounceTimer);
    if (immediate) { fetchAndRender(1); return; }
    debounceTimer = window.setTimeout(() => fetchAndRender(1), DEBOUNCE_MS);
}

function updateSentinel() {
    const s = $sentinel();
    if (!s) return;
    s.dataset.hasMore = currentPage < totalPages ? '1' : '0';
}

function initInfiniteScroll() {
    const g = $grid(); if (!g) return;
    let s = $sentinel();
    if (!s) {
        s = document.createElement('div');
        s.id = 'listings-sentinel';
        s.style.cssText = 'height:1px;margin-top:4rem;pointer-events:none;';
        s.setAttribute('aria-hidden','true');
        g.after(s);
    }
    updateSentinel();
    if (observer) observer.disconnect();
    observer = new IntersectionObserver((entries) => {
        if (!entries[0].isIntersecting) return;
        const s2 = $sentinel();
        if (!s2 || s2.dataset.hasMore !== '1') return;
        fetchAndRender(currentPage + 1, true);
    }, { rootMargin: '200px' });
    observer.observe(s);
}

function readFilters() {
    const f = $form(); if (!f) return;
    activeFilters = {};
    const d = new FormData(f);
    for (const [k, v] of d.entries()) {
        // IMPORTANT: exclude 'tab' from filters — it goes into currentTab, not chips
        if (k === 'tab') continue;
        if (String(v).trim() && v !== '0') activeFilters[k] = String(v);
    }
}

function writeFilters() {
    const f = $form(); if (!f) return;
    ['genre','country','year','min_rating','only_rated'].forEach(k => {
        const el = f.querySelector(`[data-filter-field="${k}"]`);
        if (!el) return;
        if (el instanceof HTMLInputElement && el.type === 'checkbox') el.checked = activeFilters[k] === '1';
        else if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement) el.value = activeFilters[k] ?? '';
    });
    updateRangeOutput();
}

function updateRangeOutput() {
    const r = document.getElementById('filter-rating');
    const o = document.getElementById('filter-rating-output');
    if (!r || !o) return;
    const v = parseFloat(r.value);
    o.textContent = v > 0 ? v.toFixed(1) : 'Qualquer';
}

function renderChips() {
    const bar = $chipBar(); if (!bar) return;
    const data = { genreMap, countryMap };
    // Only filter entries — never include 'tab'
    const entries = Object.entries(activeFilters).filter(([k, v]) => v && k !== 'tab');
    bar.innerHTML = '';
    if (!entries.length) { bar.hidden = true; return; }
    bar.hidden = false;
    entries.forEach(([k, v]) => {
        const label = CHIP_LABELS[k]?.(v, data) ?? (k + ': ' + v);
        const el = document.createElement('span');
        el.className = 'chip';
        el.innerHTML = `<span class="chip__label">${esc(label)}</span><button type="button" class="chip__remove" aria-label="Remover filtro: ${esc(label)}">×</button>`;
        el.querySelector('.chip__remove')?.addEventListener('click', () => {
            delete activeFilters[k];
            writeFilters(); renderChips(); updateToggleCount(); scheduleFilter(true);
        });
        bar.appendChild(el);
    });
    if (entries.length >= 2) {
        const btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'chip chip--clear'; btn.textContent = window.vinspeLang === 'en' ? 'Clear all' : 'Limpar tudo';
        btn.addEventListener('click', () => { activeFilters = {}; writeFilters(); renderChips(); updateToggleCount(); scheduleFilter(true); });
        bar.appendChild(btn);
    }
}

function updateToggleCount() {
    const btn = $toggle(); if (!btn) return;
    const n = Object.entries(activeFilters).filter(([k, v]) => v && k !== 'tab').length;
    let el = btn.querySelector('.filter-toggle__count');
    if (n > 0) {
        if (!el) { el = document.createElement('span'); el.className = 'filter-toggle__count'; btn.appendChild(el); }
        el.textContent = String(n);
    } else el?.remove();
}

function openDrawer() {
    const d = $drawer(), db = $dBody(), f = $form();
    if (!d || !db || !f) return;
    db.appendChild(f);
    d.removeAttribute('hidden'); d.classList.add('is-open');
    document.body.style.overflow = 'hidden';
    $toggle()?.setAttribute('aria-expanded','true');
    focusBefore = document.activeElement;
    const focusable = getFocusable(d);
    window.setTimeout(() => focusable[0]?.focus(), 60);
    drawerOpen = true;
}

function closeDrawer() {
    const d = $drawer(), sb = document.getElementById('listings-filters-sidebar'), f = $form();
    if (!d) return;
    if (sb && f) sb.appendChild(f);
    d.classList.remove('is-open');
    document.body.style.overflow = '';
    window.setTimeout(() => { d.setAttribute('hidden',''); drawerOpen = false; focusBefore?.focus(); }, 280);
    $toggle()?.setAttribute('aria-expanded','false');
}

function getFocusable(el) {
    return [...el.querySelectorAll('a[href],button:not([disabled]),input,select,textarea,[tabindex]:not([tabindex="-1"])')].filter(e => !e.closest('[hidden]'));
}

function trapFocus(e) {
    if (!drawerOpen) return;
    const d = $drawer(); if (!d) return;
    const items = getFocusable(d);
    if (e.key === 'Tab') {
        if (e.shiftKey && document.activeElement === items[0]) { e.preventDefault(); items[items.length-1]?.focus(); }
        else if (!e.shiftKey && document.activeElement === items[items.length-1]) { e.preventDefault(); items[0]?.focus(); }
    }
    if (e.key === 'Escape') closeDrawer();
}

function setActiveTab(tab) {
    currentTab = tab;
    document.querySelectorAll('.listings-tabs__item').forEach(l => {
        const isActive = l.dataset.tab === tab;
        l.classList.toggle('is-active', isActive);
        l.setAttribute('aria-current', isActive ? 'page' : 'false');
    });
    const ti = $form()?.querySelector('input[name="tab"]');
    if (ti instanceof HTMLInputElement) ti.value = tab;
}

function initViewToggle() {
    document.querySelectorAll('.listings-view-toggle__btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const v = btn.dataset.view ?? 'grid';
            document.querySelectorAll('.listings-view-toggle__btn').forEach(b => { b.classList.remove('is-active'); b.setAttribute('aria-pressed','false'); });
            btn.classList.add('is-active'); btn.setAttribute('aria-pressed','true');
            $grid()?.classList.toggle('grid--list-view', v === 'list');
        });
    });
}

function initDecades() {
    document.querySelectorAll('.filter-form__decade-chip').forEach(chip => {
        chip.addEventListener('click', () => {
            const decade = chip.dataset.decade ?? '';
            const yr = document.getElementById('filter-year');
            const wasActive = chip.classList.contains('is-active');
            document.querySelectorAll('.filter-form__decade-chip').forEach(c => { c.classList.remove('is-active'); c.setAttribute('aria-pressed','false'); });
            if (!wasActive) { chip.classList.add('is-active'); chip.setAttribute('aria-pressed','true'); if (yr instanceof HTMLInputElement) yr.value = decade; }
            else { if (yr instanceof HTMLInputElement) yr.value = ''; }
            readFilters(); renderChips(); updateToggleCount(); scheduleFilter(false);
        });
    });
}

// Load user favorite and liked IDs from the JSON data block
function loadUserState(d) {
    userFavoriteIds = new Set((d.userFavoriteIds ?? []).map(Number));
    userLikedIds    = new Set((d.userLikedMvIds ?? []).map(Number));
}

// Update favorite set when user favorites/unfavorites via social.js
function listenFavoriteChanges() {
    document.addEventListener('vinspe:favorite:changed', (e) => {
        const { mvId, isFavorite } = e.detail ?? {};
        if (!mvId) return;
        const id = Number(mvId);
        if (isFavorite) userFavoriteIds.add(id);
        else userFavoriteIds.delete(id);
        // Update all rendered buttons for this MV
        document.querySelectorAll(`.btn-favorite[data-mv-id="${id}"]`).forEach(btn => {
            btn.setAttribute('aria-pressed', String(isFavorite));
            btn.classList.toggle('is-active', isFavorite);
            const svg = btn.querySelector('svg');
            if (svg) svg.setAttribute('fill', isFavorite ? 'currentColor' : 'none');
        });
    });
}

export function init() {
    if (!$grid()) return;

    try {
        const raw = document.getElementById('listings-data')?.textContent;
        if (raw) {
            const d = JSON.parse(raw);
            baseUrl       = d.baseUrl       ?? '/videoclipes';
            currentTab    = d.currentTab    ?? 'recentes';
            activeFilters = d.activeFilters ?? {};
            perPage       = d.perPage       ?? 24;
            totalPages    = d.pagination?.total_pages  ?? 1;
            currentPage   = d.pagination?.current_page ?? 1;
            totalLoaded   = d.totalLoaded   ?? 0;
            genreMap   = Object.fromEntries((d.genres    ?? []).map(g => [g.slug, g.name]));
            countryMap = Object.fromEntries((d.countries ?? []).map(c => [c.code, c.name]));
            loadUserState(d);
        }
    } catch (e) { console.warn('[listings] data parse error', e); }

    initViewToggle();
    initDecades();
    updateRangeOutput();
    initInfiniteScroll();
    renderChips();
    updateToggleCount();
    listenFavoriteChanges();

    // Tabs — AJAX, no page reload
    document.querySelectorAll('.listings-tabs__item').forEach(link => {
        link.addEventListener('click', e => {
            e.preventDefault();
            const tab = link.dataset.tab ?? 'recentes';
            if (tab === currentTab) return;
            setActiveTab(tab);
            scheduleFilter(true);
        });
    });

    // Form change events
    document.addEventListener('change', e => {
        if (!e.target?.closest('[data-filter-form]')) return;
        if (e.target instanceof HTMLSelectElement || (e.target instanceof HTMLInputElement && e.target.type === 'checkbox')) {
            readFilters(); renderChips(); updateToggleCount(); scheduleFilter(true);
        }
        if (e.target instanceof HTMLInputElement && e.target.type === 'range') {
            updateRangeOutput(); readFilters(); renderChips(); updateToggleCount(); scheduleFilter(false);
        }
    });

    document.addEventListener('input', e => {
        if (!e.target?.closest('[data-filter-form]')) return;
        if (e.target instanceof HTMLInputElement && e.target.type === 'number') {
            const yr = parseInt(e.target.value, 10);
            document.querySelectorAll('.filter-form__decade-chip').forEach(c => {
                const dec = parseInt(c.dataset.decade ?? '0', 10);
                const a = !isNaN(yr) && yr >= dec && yr < dec + 10;
                c.classList.toggle('is-active', a); c.setAttribute('aria-pressed', String(a));
            });
            readFilters(); renderChips(); updateToggleCount(); scheduleFilter(false);
        }
        if (e.target instanceof HTMLInputElement && e.target.type === 'range') updateRangeOutput();
    });

    document.addEventListener('submit', e => {
        if (!e.target?.closest('[data-filter-form]') && e.target?.id !== 'filter-form') return;
        e.preventDefault();
        readFilters(); renderChips(); updateToggleCount();
        if (drawerOpen) closeDrawer();
        scheduleFilter(true);
    });

    document.addEventListener('click', e => {
        if (e.target?.closest('[data-filter-reset]')) {
            e.preventDefault(); activeFilters = {}; writeFilters(); renderChips(); updateToggleCount();
            if (drawerOpen) closeDrawer();
            scheduleFilter(true);
        }
        if (e.target?.closest('#filter-toggle')) { drawerOpen ? closeDrawer() : openDrawer(); }
        if (e.target?.closest('#filter-drawer-close') || e.target?.id === 'filter-drawer-backdrop') closeDrawer();
    });

    document.addEventListener('keydown', trapFocus);

    window.addEventListener('popstate', e => {
        const s = e.state; if (!s) return;
        currentTab    = s.tab     ?? 'recentes';
        activeFilters = s.filters ?? {};
        currentPage   = s.page    ?? 1;
        setActiveTab(currentTab);
        writeFilters(); renderChips(); updateToggleCount();
        fetchAndRender(currentPage);
    });

    // Re-hydrate like buttons after AJAX card insertion
    document.addEventListener('vinspe:cards:rendered', () => {
        document.querySelectorAll('.btn-like[data-hydrated="1"]').forEach(btn => {
            if (btn instanceof HTMLButtonElement) {
                // Already has correct state from renderCard — just trigger reviews hydration
                btn.dispatchEvent(new CustomEvent('vinspe:like:init', { bubbles: true }));
            }
        });
    });

    history.replaceState({ tab: currentTab, filters: activeFilters, page: currentPage }, '');
}

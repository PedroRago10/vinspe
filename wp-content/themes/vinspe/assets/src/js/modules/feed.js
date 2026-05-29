/**
 * Vinspe — Feed Page Module
 *
 * - Tabs (Seguindo / Comunidade)
 * - Scroll infinito por painel
 * - Follow / Unfollow na sidebar
 */
import { apiGet, apiPost, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function timeAgo(dateStr) {
    if (!dateStr) return '';
    const ago = (Date.now() - new Date(dateStr).getTime()) / 1000;
    const lang = window.vinspeLang ?? 'pt';
    if (lang === 'en') {
        if (ago < 60)     return 'just now';
        if (ago < 3600)   return `${Math.floor(ago / 60)} min ago`;
        if (ago < 86400)  return `${Math.floor(ago / 3600)}h ago`;
        if (ago < 604800) return `${Math.floor(ago / 86400)} days ago`;
        const d = new Date(dateStr);
        const m = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return `${d.getDate()} ${m[d.getMonth()]}`;
    }
    if (ago < 60)     return 'agora mesmo';
    if (ago < 3600)   return `há ${Math.floor(ago / 60)} min`;
    if (ago < 86400)  return `há ${Math.floor(ago / 3600)}h`;
    if (ago < 604800) return `há ${Math.floor(ago / 86400)} dias`;
    const d = new Date(dateStr);
    const m = ['jan','fev','mar','abr','mai','jun','jul','ago','set','out','nov','dez'];
    return `${d.getDate()} de ${m[d.getMonth()]}`;
}

// ── Tabs ──────────────────────────────────────────────────────────────────────

function initTabs() {
    // Usa delegação no document para funcionar após SPA swap
    document.addEventListener('click', (e) => {
        if (!document.querySelector('.feed-page')) return;
        const tab = e.target?.closest('.feed-tab[data-feed-tab]');
        if (!tab) return;

        const target = tab.dataset.feedTab;
        document.querySelectorAll('.feed-tab').forEach(t => {
            t.classList.remove('is-active');
            t.setAttribute('aria-selected', 'false');
        });
        document.querySelectorAll('.feed-panel').forEach(p => p.classList.remove('is-active'));
        tab.classList.add('is-active');
        tab.setAttribute('aria-selected', 'true');
        document.getElementById(`panel-${target}`)?.classList.add('is-active');
    });
}

// ── Scroll infinito ──────────────────────────────────────────────────────────

const observers = {};
const loading   = {};
const pages     = {};

function initInfiniteScroll() {
    const data = JSON.parse(document.getElementById('feed-data')?.textContent ?? '{}');

    ['following', 'community'].forEach(type => {
        const sentinelId = `feed-${type}-sentinel`;
        const sentinel   = document.getElementById(sentinelId);
        if (!sentinel) return;

        pages[type]   = 1;
        loading[type] = false;

        observers[type] = new IntersectionObserver(async (entries) => {
            if (!entries[0].isIntersecting || loading[type]) return;
            const list = document.getElementById(`feed-${type}-list`);
            if (!list) return;
            const loaded = parseInt(list.dataset.loaded ?? '0', 10);
            const total  = parseInt(list.dataset.total  ?? '0', 10);
            if (loaded >= total) { observers[type].disconnect(); return; }

            pages[type]++;
            loading[type] = true;
            await loadMore(type, pages[type], data, list);
            loading[type] = false;
        }, { rootMargin: '300px' });

        observers[type].observe(sentinel);
    });
}

async function loadMore(type, page, data, list) {
    try {
        let res;
        if (type === 'following' && data.currentUserId) {
            res = await apiGet(`/users/${data.currentUserId}/feed`, { page, per_page: 20 });
        } else {
            // Comunidade: busca atividade global
            res = await apiGet('/activity', { page, per_page: 20 });
        }
        const items = Array.isArray(res.data) ? res.data : [];
        items.forEach(item => {
            list.insertAdjacentHTML('beforeend', renderActivityCard(item));
        });
        const newLoaded = parseInt(list.dataset.loaded ?? '0', 10) + items.length;
        list.dataset.loaded = String(newLoaded);
    } catch (err) {
        // silencioso
    }
}

function renderActivityCard(item) {
    const actorName    = esc(item.actor_name    ?? item.actor_id ?? 'Alguém');
    const actorSlug    = esc(item.actor_slug    ?? '');
    const actorAvatar  = esc(item.actor_avatar_url ?? '');
    const actorInitial = actorName.charAt(0).toUpperCase();
    const actorUrl     = actorSlug ? `/perfil/${actorSlug}` : '#';
    const actionType   = esc(item.action_type ?? '');
    const createdAt    = esc(item.created_at  ?? '');

    const isEn = (window.vinspeLang ?? 'pt') === 'en';
    const labels = isEn
        ? { review_published: 'reviewed', playlist_add: 'added to list', favorited: 'liked', followed_user: 'started following' }
        : { review_published: 'avaliou', playlist_add: 'adicionou à lista', favorited: 'favoritou', followed_user: 'começou a seguir' };
    const actionLabel = labels[item.action_type] ?? item.action_type ?? '';

    const colors = { review_published: '#f6b73c', favorited: '#fb7185', playlist_add: '#a78bfa', followed_user: '#34d399' };
    const color  = colors[item.action_type] ?? 'rgba(245,240,235,0.4)';

    const avatarHtml = actorAvatar
        ? `<img src="${actorAvatar}" alt="" width="40" height="40" class="feed-card__avatar" loading="lazy">`
        : `<span class="feed-card__avatar feed-card__avatar--fallback">${actorInitial}</span>`;

    let objectHtml = '';
    if (item.followed_name) {
        const followedUrl = item.followed_slug ? `/perfil/${esc(item.followed_slug)}` : '#';
        objectHtml = `<a href="${followedUrl}" class="feed-card__object-link">${esc(item.followed_name)}</a>`;
    } else if (item.mv_title) {
        const mvUrl = item.mv_slug ? `/videoclipe/${esc(item.mv_slug)}` : '#';
        objectHtml  = `<a href="${mvUrl}" class="feed-card__object-link">${esc(item.mv_title)}</a>`;
        if (item.playlist_title) {
            const plUrl = item.playlist_slug ? `/lista/${esc(item.playlist_slug)}` : '#';
            objectHtml += ` <span class="feed-card__action-label">${isEn ? 'to list' : 'na lista'}</span> <a href="${plUrl}" class="feed-card__object-link feed-card__object-link--secondary">${esc(item.playlist_title)}</a>`;
        }
    }

    return `
<article class="feed-card feed-card--${actionType}" style="--feed-card-color:${color}">
    <div class="feed-card__accent" aria-hidden="true"></div>
    <div class="feed-card__actor-area">
        <a href="${actorUrl}" class="feed-card__avatar-link" tabindex="-1" aria-hidden="true">
            ${avatarHtml}
        </a>
    </div>
    <div class="feed-card__body">
        <p class="feed-card__text">
            <a href="${actorUrl}" class="feed-card__actor-name">${actorName}</a>
            <span class="feed-card__action-label">${esc(actionLabel)}</span>
            ${objectHtml}
        </p>
        ${createdAt ? `<time class="feed-card__time" datetime="${createdAt}">${timeAgo(createdAt)}</time>` : ''}
    </div>
</article>`;
}

// ── Follow / Unfollow na sidebar ──────────────────────────────────────────────

function initFollowButtons() {
    document.addEventListener('click', async e => {
        const btn = e.target?.closest('[data-follow-user]');
        if (!btn) return;

        const userId     = btn.dataset.followUser;
        const isFollowing = btn.classList.contains('is-following');
        btn.disabled = true;

        try {
            if (isFollowing) {
                await apiDelete(`/users/${userId}/follow`);
                btn.classList.remove('is-following');
                btn.setAttribute('aria-pressed', 'false');
                btn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg> ${isEn ? 'Follow' : 'Seguir'}`;
            } else {
                await apiPost(`/users/${userId}/follow`, {});
                btn.classList.add('is-following');
                btn.setAttribute('aria-pressed', 'true');
                btn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> ${isEn ? 'Following' : 'Seguindo'}`;
            }
        } catch (err) {
            dispatch('vinspe:toast', { message: err.message ?? (isEn ? 'Error following.' : 'Erro ao seguir.'), type: 'error' });
        }
        btn.disabled = false;
    });
}

// ── Init ─────────────────────────────────────────────────────────────────────

let _feedInitialized = false;

export function init() {
    // Tabs delegadas no document — registrar só uma vez
    if (!_feedInitialized) {
        _feedInitialized = true;
        initTabs();
        initFollowButtons();
    }

    // Scroll infinito precisa re-registrar pois os sentinels são novos após SPA swap
    if (!document.querySelector('.feed-page')) return;
    initInfiniteScroll();
}

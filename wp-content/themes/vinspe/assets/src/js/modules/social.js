/**
 * Vinspe social module.
 * Handles follow, favorites, list modal triggers and activity actions.
 */

import { apiPost, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';

async function toggleFollow(btn) {
    const userId = btn.dataset.userId ?? '';
    const isFollowing = btn.getAttribute('aria-pressed') === 'true';
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    try {
        if (isFollowing) {
            await apiDelete(`/users/${userId}/follow`);
        } else {
            await apiPost(`/users/${userId}/follow`);
        }
        const newState = !isFollowing;
        btn.setAttribute('aria-pressed', newState ? 'true' : 'false');
        btn.textContent = newState
            ? (window.vinspei18n?.following ?? 'Seguindo')
            : (window.vinspei18n?.follow ?? 'Seguir');
    } catch (err) {
        console.error('[Social] Follow toggle failed:', err);
    } finally {
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
    }
}

async function toggleFavorite(btn) {
    const mvId = btn.dataset.mvId ?? '';
    const isFav = btn.getAttribute('aria-pressed') === 'true';
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    try {
        const result = isFav
            ? await apiDelete(`/favorites/${mvId}`)
            : await apiPost('/favorites', { music_video_id: parseInt(mvId, 10) });
        const newState = !isFav;
        btn.setAttribute('aria-pressed', newState ? 'true' : 'false');
        btn.setAttribute('aria-label', newState
            ? (window.vinspei18n?.removeFromFavorites ?? 'Remover dos favoritos')
            : (window.vinspei18n?.addToFavorites ?? 'Adicionar aos favoritos'));
        btn.classList.toggle('is-active', newState);
        dispatch('vinspe:favorite:changed', {
            mvId,
            isFavorite: newState,
            favoriteCount: result.data?.favorite_count,
        });
    } catch (err) {
        if (err.status === 401) {
            // Redireciona para login com retorno à página atual
            const loginUrl = (window.vinspeCfg?.loginUrl ?? '/entrar')
                + '?redirect_to=' + encodeURIComponent(window.location.href);
            window.location.href = loginUrl;
        } else {
            console.error('[Social] Favorite toggle failed:', err);
        }
    } finally {
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
    }
}

export function init() {
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;
        const followBtn = e.target.closest('.btn-follow');
        const favoriteBtn = e.target.closest('.btn-favorite');
        if (followBtn instanceof HTMLButtonElement) toggleFollow(followBtn);
        if (favoriteBtn instanceof HTMLButtonElement) toggleFavorite(favoriteBtn);
    });
}

/* ─────────────────────────────────────────────────────────────────
   LIVE FEED v3 — popup estilo iOS, container com altura fixa
───────────────────────────────────────────────────────────────── */

export function initLiveFeed() {
    const feedEl = /** @type {HTMLElement|null} */ (document.querySelector('[data-live-feed]'));
    if (!feedEl) return;

    // Congela a altura do container para nunca pulsar
    const fixHeight = () => {
        const h = feedEl.getBoundingClientRect().height;
        if (h > 0) feedEl.style.height = h + 'px';
    };
    // Aguarda render completo antes de fixar
    requestAnimationFrame(() => requestAnimationFrame(fixHeight));

    const allItems = Array.from(feedEl.querySelectorAll('.feed-item'));
    if (allItems.length < 2) return;

    // Pool de clones
    const pool = allItems.map(el => /** @type {HTMLElement} */ (el.cloneNode(true)));
    let poolIndex = 0;
    let timerId = null;
    const INTERVAL = 3000;

    // Marca como inicializado para desativar CSS de entrada inicial
    setTimeout(() => feedEl.setAttribute('data-initialized', ''), 800);

    function rotateFeed() {
        const visible = /** @type {HTMLElement[]} */ (
            Array.from(feedEl.querySelectorAll('.feed-item:not(.feed-item--leaving)'))
        );
        if (visible.length === 0) return;

        // Item que sai: o último
        const outItem = visible[visible.length - 1];
        outItem.classList.add('feed-item--leaving');

        // Próximo do pool
        poolIndex = (poolIndex + 1) % pool.length;
        const inItem = /** @type {HTMLElement} */ (pool[poolIndex].cloneNode(true));
        inItem.classList.add('feed-item--entering');
        feedEl.insertBefore(inItem, feedEl.firstChild);

        // Força reflow → dispara animação de entrada
        void inItem.offsetHeight;
        inItem.classList.add('feed-item--visible');

        // Remove o item que saiu após a animação de saída (280ms)
        setTimeout(() => {
            outItem.remove();
            inItem.classList.remove('feed-item--entering', 'feed-item--visible');
        }, 300);
    }

    function start() {
        if (timerId) return;
        timerId = window.setInterval(rotateFeed, INTERVAL);
    }

    function stop() {
        if (timerId) { clearInterval(timerId); timerId = null; }
    }

    if ('IntersectionObserver' in window) {
        const obs = new IntersectionObserver(entries => {
            entries[0].isIntersecting ? start() : stop();
        }, { threshold: 0.15 });
        obs.observe(feedEl);
    } else {
        start();
    }
}

/* ─────────────────────────────────────────────────────────────────
   CARD LIVE BUBBLES — canto superior esquerdo, popup estilo iOS
───────────────────────────────────────────────────────────────── */

const BUBBLE_AVATARS = [
    'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1544005313-94ddf0286df2?auto=format&fit=crop&w=64&h=64&q=80',
    'https://images.unsplash.com/photo-1552058544-f2b08422138a?auto=format&fit=crop&w=64&h=64&q=80',
];

const BUBBLE_ACTIONS = [
    { icon: '★', color: '#f6b73c' },
    { icon: '♥', color: '#ff6170' },
    { icon: '+', color: '#7dd3fc' },
    { icon: '★', color: '#f6b73c' },
    { icon: '♥', color: '#ff6170' },
    { icon: '💬', color: '#a78bfa' },
];

function rand(arr) { return arr[Math.floor(Math.random() * arr.length)]; }

function spawnBubble(container) {
    const avatar = rand(BUBBLE_AVATARS);
    const action = rand(BUBBLE_ACTIONS);

    const bubble = document.createElement('div');
    bubble.className = 'live-bubble';
    bubble.setAttribute('aria-hidden', 'true');
    bubble.style.setProperty('--bubble-color', action.color);

    bubble.innerHTML = `
        <span class="live-bubble__avatar">
            <img src="${avatar}" alt="" loading="lazy" decoding="async" width="24" height="24">
        </span>
        <span class="live-bubble__action" style="color:${action.color}">${action.icon}</span>
    `;

    container.appendChild(bubble);
    const dur = 2200 + Math.random() * 800;
    setTimeout(() => { if (bubble.parentNode) bubble.remove(); }, dur + 100);
}

export function initCardLiveBubbles() {
    const cards = /** @type {NodeListOf<HTMLElement>} */ (
        document.querySelectorAll('.home-studio .video-card[data-video-card]')
    );
    if (!cards.length) return;

    cards.forEach((card, i) => {
        if (card.querySelector('.video-card__live-bubbles')) return;
        const container = document.createElement('div');
        container.className = 'video-card__live-bubbles';
        container.setAttribute('aria-hidden', 'true');
        // Injeta dentro do .video-card__media para ficar sobre a imagem
        const media = card.querySelector('.video-card__media');
        if (media) media.appendChild(container);
    });

    cards.forEach((card, i) => {
        const container = card.querySelector('.video-card__live-bubbles');
        if (!container) return;

        const initialDelay = i * 700 + Math.random() * 1000;

        setTimeout(function tick() {
            if (!document.body.contains(card)) return;
            spawnBubble(container);
            setTimeout(tick, 2000 + Math.random() * 2500);
        }, initialDelay);
    });
}

/* ─────────────────────────────────────────────────────────────────
   ACTION BUTTONS — re-trigger de animações CSS
───────────────────────────────────────────────────────────────── */

export function initActionButtons() {
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;
        const btn = e.target.closest('.vinspe-action-btn');
        if (!(btn instanceof HTMLButtonElement)) return;

        const icon = btn.querySelector('.vinspe-action-btn__icon');
        if (icon instanceof SVGElement || icon instanceof HTMLElement) {
            icon.style.animation = 'none';
            void icon.offsetHeight;
            icon.style.animation = '';
        }

        const particles = btn.querySelector('.vinspe-action-btn__particles');
        if (particles instanceof HTMLElement) {
            particles.querySelectorAll('i').forEach((p) => {
                /** @type {HTMLElement} */ (p).style.animation = 'none';
                void /** @type {HTMLElement} */ (p).offsetHeight;
                /** @type {HTMLElement} */ (p).style.animation = '';
            });
        }
    });

    document.addEventListener('vinspe:favorite:changed', (/** @type {CustomEvent} */ e) => {
        const { mvId, isFavorite, favoriteCount } = e.detail ?? {};
        if (!mvId) return;
        document.querySelectorAll(`.btn-favorite[data-mv-id="${mvId}"]`).forEach((btn) => {
            btn.setAttribute('aria-pressed', isFavorite ? 'true' : 'false');
            btn.classList.toggle('is-active', isFavorite);
        });
        if (Number.isFinite(Number(favoriteCount))) {
            document.querySelectorAll(`[data-favorite-count="${mvId}"]`).forEach((el) => {
                el.textContent = new Intl.NumberFormat().format(Number(favoriteCount));
            });
        }
    });
}

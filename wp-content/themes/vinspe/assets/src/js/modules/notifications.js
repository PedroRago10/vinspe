/**
 * Vinspe — Notification Bell Module
 *
 * - Carrega contagem de não lidas ao abrir o header
 * - Renderiza dropdown ao clicar no sino
 * - Marca como lida ao clicar em notificação
 * - Marca todas como lidas
 * - Polling a cada 60s quando o dropdown está fechado
 */
import { apiGet, apiPost } from '../utils/api.js';

const POLL_INTERVAL = 60_000; // 1 minuto

let pollTimer = null;
let isOpen    = false;
let hasLoaded = false;

// ── Labels em pt-BR ──────────────────────────────────────────────────────────
const TYPE_LABELS = {
    followed_you:            (actor) => window.vinspeLang === 'en'
        ? `<strong>${esc(actor)}</strong> started following you.`
        : `<strong>${esc(actor)}</strong> começou a seguir você.`,
    liked_review:            (actor) => window.vinspeLang === 'en'
        ? `<strong>${esc(actor)}</strong> liked your review.`
        : `<strong>${esc(actor)}</strong> curtiu sua avaliação.`,
    liked_list:              (actor) => window.vinspeLang === 'en'
        ? `<strong>${esc(actor)}</strong> liked your list.`
        : `<strong>${esc(actor)}</strong> curtiu sua lista.`,
    commented_list:          (actor) => window.vinspeLang === 'en'
        ? `<strong>${esc(actor)}</strong> commented on your list.`
        : `<strong>${esc(actor)}</strong> comentou na sua lista.`,
    new_review_followed:     (actor) => window.vinspeLang === 'en'
        ? `<strong>${esc(actor)}</strong> reviewed a music video.`
        : `<strong>${esc(actor)}</strong> avaliou um videoclipe.`,
};

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function timeAgo(dateStr) {
    if (!dateStr) return '';
    const ago = (Date.now() - new Date(dateStr).getTime()) / 1000;
    const isEn = window.vinspeLang === 'en';
    if (ago < 60)     return isEn ? 'just now'                              : 'agora mesmo';
    if (ago < 3600)   return isEn ? `${Math.floor(ago / 60)} min ago`       : `há ${Math.floor(ago / 60)} min`;
    if (ago < 86400)  return isEn ? `${Math.floor(ago / 3600)}h ago`        : `há ${Math.floor(ago / 3600)}h`;
    if (ago < 604800) return isEn ? `${Math.floor(ago / 86400)} days ago`   : `há ${Math.floor(ago / 86400)} dias`;
    const d = new Date(dateStr);
    const mPt = ['jan','fev','mar','abr','mai','jun','jul','ago','set','out','nov','dez'];
    const mEn = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    return isEn
        ? `${d.getDate()} ${mEn[d.getMonth()]}`
        : `${d.getDate()} de ${mPt[d.getMonth()]}`;
}

function renderNotif(n) {
    const label  = (TYPE_LABELS[n.type] ?? ((actor) => window.vinspeLang === 'en'
        ? `<strong>${esc(actor)}</strong> interacted with you.`
        : `<strong>${esc(actor)}</strong> interagiu com você.`))(n.actor_name ?? '');
    const avatar = n.actor_avatar_url
        ? `<img src="${esc(n.actor_avatar_url)}" alt="${esc(n.actor_name ?? '')}" width="36" height="36" class="notif-item__avatar" loading="lazy">`
        : `<span class="notif-item__avatar notif-item__avatar--fallback">${esc((n.actor_name ?? '?').charAt(0).toUpperCase())}</span>`;

    const url   = n.object_url ?? '#';
    const isNew = !n.is_read || n.is_read === '0' || n.is_read === 0;

    return `
<a href="${esc(url)}" class="notif-item${isNew ? ' notif-item--unread' : ''}" data-notif-id="${esc(String(n.id))}" data-notif-read="${isNew ? '0' : '1'}">
    ${avatar}
    <div class="notif-item__content">
        <p class="notif-item__text">${label}${n.object_title ? ` <span class="notif-item__obj">${esc(n.object_title)}</span>` : ''}</p>
        <time class="notif-item__time">${timeAgo(n.created_at ?? '')}</time>
    </div>
    ${isNew ? '<span class="notif-item__dot" aria-hidden="true"></span>' : ''}
</a>`;
}

async function loadUnreadCount() {
    try {
        const res = await apiGet('/notifications/unread-count');
        const count = res.data?.count ?? 0;
        updateBadge(count);
    } catch {
        // Se falhar, garante que o badge some (não fica preso em estado antigo)
        updateBadge(0);
    }
}

function updateBadge(count) {
    const badge = document.getElementById('notif-badge');
    if (!badge) return;
    if (count > 0) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.removeAttribute('hidden');
        badge.setAttribute('aria-hidden', 'false');
    } else {
        badge.setAttribute('hidden', '');
        badge.setAttribute('aria-hidden', 'true');
    }
}

async function openDropdown() {
    const dropdown = document.getElementById('notif-dropdown');
    const bell     = document.getElementById('notif-bell');
    if (!dropdown || !bell) return;

    isOpen = true;
    dropdown.removeAttribute('hidden');
    bell.setAttribute('aria-expanded', 'true');

    if (!hasLoaded) {
        await fetchNotifications();
        hasLoaded = true;
    }
}

function closeDropdown() {
    const dropdown = document.getElementById('notif-dropdown');
    const bell     = document.getElementById('notif-bell');
    if (!dropdown || !bell) return;

    isOpen = false;
    dropdown.setAttribute('hidden', '');
    bell.setAttribute('aria-expanded', 'false');
}

async function fetchNotifications() {
    const list = document.getElementById('notif-list');
    if (!list) return;

    list.innerHTML = `<div class="notif-dropdown__loading"><span>${window.vinspeLang === 'en' ? 'Loading...' : 'Carregando...'}</span></div>`;

    try {
        const res   = await apiGet('/notifications', { per_page: 20 });
        const items = Array.isArray(res.data) ? res.data : [];

        if (items.length === 0) {
            list.innerHTML = `<div class="notif-dropdown__empty"><p>${window.vinspeLang === 'en' ? 'No notifications yet.' : 'Nenhuma notificação ainda.'}</p></div>`;
            return;
        }

        list.innerHTML = items.map(renderNotif).join('');

        // Atualiza badge com contagem atual
        const unread = items.filter(n => !n.is_read || n.is_read === '0' || n.is_read === 0).length;
        updateBadge(unread);

    } catch (err) {
        list.innerHTML = `<div class="notif-dropdown__empty"><p>${window.vinspeLang === 'en' ? 'Error loading notifications.' : 'Erro ao carregar notificações.'}</p></div>`;
    }
}

async function markRead(id) {
    try {
        await apiPost(`/notifications/${id}/read`, {});
        const el = document.querySelector(`[data-notif-id="${id}"]`);
        if (el) {
            el.classList.remove('notif-item--unread');
            el.dataset.notifRead = '1';
            el.querySelector('.notif-item__dot')?.remove();
        }
        // Decrementa badge
        const badge = document.getElementById('notif-badge');
        if (badge && !badge.hasAttribute('hidden')) {
            const current = parseInt(badge.textContent ?? '0', 10);
            updateBadge(Math.max(0, current - 1));
        }
    } catch {}
}

async function markAllRead() {
    try {
        await apiPost('/notifications/read-all', {});
        document.querySelectorAll('.notif-item--unread').forEach(el => {
            el.classList.remove('notif-item--unread');
            el.querySelector('.notif-item__dot')?.remove();
        });
        updateBadge(0);
    } catch {}
}

export function init() {
    const bell = document.getElementById('notif-bell');
    if (!bell) return; // não logado ou sem bell

    // Carga inicial de contagem
    loadUnreadCount();

    // Polling
    pollTimer = setInterval(() => {
        if (!isOpen) loadUnreadCount();
    }, POLL_INTERVAL);

    // Toggle dropdown
    bell.addEventListener('click', (e) => {
        e.stopPropagation();
        isOpen ? closeDropdown() : openDropdown();
    });

    // Fechar ao clicar fora
    document.addEventListener('click', (e) => {
        if (isOpen && !e.target?.closest('#notif-bell-wrap')) {
            closeDropdown();
        }
    });

    // Fechar com Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isOpen) closeDropdown();
    });

    // Marcar como lida ao clicar em notificação
    document.addEventListener('click', (e) => {
        const item = e.target?.closest('[data-notif-id]');
        if (!item || item.dataset.notifRead === '1') return;
        markRead(item.dataset.notifId);
    });

    // Marcar todas como lidas
    document.getElementById('notif-mark-all')?.addEventListener('click', (e) => {
        e.stopPropagation();
        markAllRead();
    });
}

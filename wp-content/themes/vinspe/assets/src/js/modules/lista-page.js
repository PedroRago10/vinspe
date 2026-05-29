/**
 * Vinspe — Lista Page Module
 *
 * Cobre:
 * - Página /listas: criar lista, carregar mais (feed + comunidade)
 * - Página /lista/{slug}: remover item, comentários (adicionar/excluir/carregar mais),
 *   modal editar lista, excluir lista
 */
import { apiGet, apiPost, apiPut, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';

// ── Helpers ───────────────────────────────────────────────────────────────────

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function timeAgo(dateStr) {
    if (!dateStr) return '';
    const ago = (Date.now() - new Date(dateStr).getTime()) / 1000;
    if (ago < 60)     return 'agora mesmo';
    if (ago < 3600)   return `há ${Math.floor(ago / 60)} min`;
    if (ago < 86400)  return `há ${Math.floor(ago / 3600)}h`;
    if (ago < 604800) return `há ${Math.floor(ago / 86400)} dias`;
    const d = new Date(dateStr);
    const m = ['jan','fev','mar','abr','mai','jun','jul','ago','set','out','nov','dez'];
    return `${d.getDate()} de ${m[d.getMonth()]} de ${d.getFullYear()}`;
}

// ── Modal Criar/Editar Lista ──────────────────────────────────────────────────

function getModal() { return document.getElementById('list-form-modal'); }
function getForm()  { return document.getElementById('list-form'); }

function openListModal({ id = '', title = '', description = '', visibility = 'public', isEdit = false } = {}) {
    const modal = getModal();
    const form  = getForm();
    if (!modal || !form) return;

    const titleEl  = document.getElementById('list-form-title');
    const descEl   = document.getElementById('list-form-desc');
    const idEl     = document.getElementById('list-form-id');
    const submitEl = document.getElementById('list-form-submit');
    const heading  = document.getElementById('list-form-modal-title');

    if (idEl)     idEl.value    = String(id);
    if (titleEl)  titleEl.value = title;
    if (descEl)   descEl.value  = description;
    if (heading)  heading.textContent = isEdit ? 'Editar lista' : 'Nova lista';
    if (submitEl) submitEl.textContent = isEdit ? 'Salvar' : 'Criar lista';

    // Set visibility radio
    form.querySelectorAll('input[name="visibility"]').forEach(r => {
        r.checked = r.value === visibility;
    });

    // Clear error
    const errEl = document.getElementById('list-form-title-error');
    if (errEl) errEl.textContent = '';

    modal.removeAttribute('hidden');
    document.body.style.overflow = 'hidden';

    // Focus
    setTimeout(() => titleEl?.focus(), 60);
}

function closeListModal() {
    const modal = getModal();
    if (!modal) return;
    modal.setAttribute('hidden', '');
    document.body.style.overflow = '';
}

async function handleListFormSubmit(e) {
    e.preventDefault();
    const form     = getForm();
    if (!form) return;
    const id       = (document.getElementById('list-form-id'))?.value?.trim() ?? '';
    const title    = (document.getElementById('list-form-title'))?.value?.trim() ?? '';
    const descEl   = (document.getElementById('list-form-desc'));
    const description = descEl?.value?.trim() ?? '';
    const vis      = form.querySelector('input[name="visibility"]:checked')?.value ?? 'public';
    const errEl    = document.getElementById('list-form-title-error');

    if (!title) {
        if (errEl) errEl.textContent = 'O título é obrigatório.';
        document.getElementById('list-form-title')?.focus();
        return;
    }
    if (errEl) errEl.textContent = '';

    const submit = document.getElementById('list-form-submit');
    if (submit) { submit.disabled = true; submit.setAttribute('aria-busy', 'true'); }

    try {
        let result;
        if (id) {
            result = await apiPut(`/playlists/${id}`, { title, description, visibility: vis });
        } else {
            result = await apiPost('/playlists', { title, description, visibility: vis });
        }
        closeListModal();
        dispatch('vinspe:toast', { message: id ? 'Lista atualizada.' : 'Lista criada com sucesso.' });

        // Se na página /listas, injeta ou atualiza o card
        if (window.location.pathname.includes('/listas') || window.location.pathname === '/listas') {
            if (!id) {
                // Nova lista: redireciona para ela
                const slug = result.data?.slug;
                if (slug) window.location.href = '/lista/' + slug;
            } else {
                window.location.reload();
            }
        } else if (id) {
            // Na página de detalhe: atualiza nome/desc/visibility na UI sem reload
            const h1 = document.querySelector('.lista-detalhe__title');
            if (h1) h1.textContent = title;
            const desc = document.querySelector('.lista-detalhe__description');
            if (desc) desc.textContent = description;
        }
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro ao salvar lista.', type: 'error' });
    } finally {
        if (submit) { submit.disabled = false; submit.removeAttribute('aria-busy'); }
    }
}

// ── Excluir lista ─────────────────────────────────────────────────────────────

async function handleListDelete(listId, listTitle) {
    dispatch('vinspe:confirm', {
        title: 'Excluir lista',
        message: `Tem certeza que deseja excluir "${listTitle}"? Esta ação não pode ser desfeita.`,
        confirmLabel: 'Excluir',
        cancelLabel: 'Cancelar',
        onConfirm: async () => {
            try {
                await apiDelete(`/playlists/${listId}`);
                dispatch('vinspe:toast', { message: 'Lista excluída.' });
                window.location.href = '/listas';
            } catch (err) {
                dispatch('vinspe:toast', { message: err.message ?? 'Erro ao excluir lista.', type: 'error' });
            }
        },
    });
}

// ── Remover item da lista ─────────────────────────────────────────────────────

async function handleRemoveItem(btn) {
    const itemId = btn.dataset.removeItem;
    const mvId   = btn.dataset.mvId;
    const data   = JSON.parse(document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
    const listId = data.listId;

    if (!listId || !mvId) return;

    btn.disabled = true;
    try {
        await apiDelete(`/playlists/${listId}/items/${mvId}`);
        btn.closest('li')?.remove();
        dispatch('vinspe:toast', { message: 'Videoclipe removido da lista.' });

        // Atualiza contador
        const stat = document.querySelector('.lista-detalhe__stat');
        if (stat) {
            const current = parseInt(stat.textContent, 10);
            if (!isNaN(current)) stat.textContent = `${current - 1} clipe${current - 1 !== 1 ? 's' : ''}`;
        }
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro ao remover item.', type: 'error' });
        btn.disabled = false;
    }
}

// ── Comentários ───────────────────────────────────────────────────────────────

function renderComment(comment, canDelete = false) {
    const profileUrl = '/perfil/' + esc(comment.author_slug ?? '');
    const initial    = (comment.author_name ?? '?').charAt(0).toUpperCase();
    const avatar     = comment.author_avatar_url
        ? `<img src="${esc(comment.author_avatar_url)}" alt="${esc(comment.author_name)}" width="36" height="36" class="lista-detalhe__comment-avatar">`
        : `<span class="lista-detalhe__comment-avatar lista-detalhe__comment-avatar--fallback">${esc(initial)}</span>`;

    return `
<div class="lista-detalhe__comment" data-comment-id="${esc(String(comment.id))}">
    <a href="${esc(profileUrl)}" class="lista-detalhe__comment-avatar-link">${avatar}</a>
    <div class="lista-detalhe__comment-content">
        <div class="lista-detalhe__comment-header">
            <a href="${esc(profileUrl)}" class="lista-detalhe__comment-author">${esc(comment.author_name ?? '')}</a>
            <time class="lista-detalhe__comment-time" datetime="${esc(comment.created_at ?? '')}">${timeAgo(comment.created_at ?? '')}</time>
        </div>
        <p class="lista-detalhe__comment-body">${esc(comment.body ?? '').replace(/\n/g,'<br>')}</p>
    </div>
    ${canDelete ? `<button type="button" class="lista-detalhe__comment-delete" data-delete-comment="${esc(String(comment.id))}" aria-label="Excluir comentário"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg></button>` : ''}
</div>`;
}

async function handleCommentSubmit(e) {
    e.preventDefault();
    const form   = /** @type {HTMLFormElement} */ (e.target);
    const body   = form.querySelector('#comment-body')?.value?.trim() ?? '';
    const data   = JSON.parse(document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
    const listId = data.listId;

    if (!body || !listId) return;

    const btn = form.querySelector('[type="submit"]');
    if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }

    try {
        const res = await apiPost(`/playlists/${listId}/comments`, { body });
        const comment = res.data;
        const list = document.getElementById('comments-list');
        const noComments = list?.querySelector('.lista-detalhe__no-comments');
        if (noComments) noComments.remove();

        const canDelete = true;
        list?.insertAdjacentHTML('afterbegin', renderComment(comment, canDelete));
        form.querySelector('#comment-body').value = '';
        document.getElementById('comment-chars').textContent = '0/1000';

        // Atualiza contador no h2
        const h2 = document.querySelector('#comments-heading .lista-detalhe__comments-count');
        if (h2) h2.textContent = String(parseInt(h2.textContent, 10) + 1);
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro ao comentar.', type: 'error' });
    } finally {
        if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
    }
}

async function handleDeleteComment(commentId) {
    const data   = JSON.parse(document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
    const listId = data.listId;
    if (!listId) return;

    dispatch('vinspe:confirm', {
        title: 'Excluir comentário',
        message: 'Tem certeza que deseja excluir este comentário?',
        confirmLabel: 'Excluir',
        cancelLabel: 'Cancelar',
        onConfirm: async () => {
            try {
                await apiDelete(`/playlists/${listId}/comments/${commentId}`);
                document.querySelector(`[data-comment-id="${commentId}"]`)?.remove();
                dispatch('vinspe:toast', { message: 'Comentário excluído.' });
            } catch (err) {
                dispatch('vinspe:toast', { message: err.message ?? 'Erro ao excluir comentário.', type: 'error' });
            }
        },
    });
}

async function handleLoadMoreComments(btn) {
    const data   = JSON.parse(document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
    const listId = data.listId;
    const page   = parseInt(btn.dataset.page ?? '2', 10);

    btn.disabled = true;
    try {
        const res     = await apiGet(`/playlists/${listId}/comments`, { page, per_page: 20 });
        const items   = Array.isArray(res.data) ? res.data : [];
        const isOwner = data.isOwner;
        const userId  = data.currentUserId ?? 0;
        const list    = document.getElementById('comments-list');

        items.forEach(c => {
            const canDel = isOwner || c.user_id === userId;
            list?.insertAdjacentHTML('beforeend', renderComment(c, canDel));
        });

        const meta = res.meta ?? {};
        if (page < (meta.total_pages ?? 1)) {
            btn.dataset.page = String(page + 1);
            btn.disabled = false;
        } else {
            btn.remove();
        }
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro ao carregar comentários.', type: 'error' });
        btn.disabled = false;
    }
}

// ── Carregar mais listas ──────────────────────────────────────────────────────

async function handleLoadMoreLists(btn) {
    const section = btn.dataset.loadMore; // 'feed' | 'community'
    const page    = parseInt(btn.dataset.page ?? '2', 10);
    const rawData = document.getElementById('listas-data')?.textContent ?? '{}';
    const data    = JSON.parse(rawData);

    const endpoint = section === 'feed'
        ? '/playlists/feed'
        : '/playlists';

    const order = new URLSearchParams(window.location.search).get('order') ?? 'recent';

    btn.disabled = true;
    try {
        const res   = await apiGet(endpoint, { page, per_page: 20, ...(section === 'community' ? { order } : {}) });
        const items = Array.isArray(res.data) ? res.data : [];
        const meta  = res.meta ?? {};
        const grid  = document.getElementById(`${section === 'feed' ? 'feed' : 'community'}-grid`);

        items.forEach(list => {
            const listUrl = '/lista/' + esc(list.slug ?? '');
            const colors  = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55'],['#1b1206','#d46b1f']];
            const c       = colors[list.id % 4];
            const initial = (list.author_name ?? '?').charAt(0).toUpperCase();
            const count   = list.item_count ?? 0;
            const avatar  = list.author_avatar_url
                ? `<img src="${esc(list.author_avatar_url)}" alt="${esc(list.author_name ?? '')}" width="28" height="28" loading="lazy">`
                : `<span class="list-card__creator-avatar--fallback">${esc(initial)}</span>`;

            grid?.insertAdjacentHTML('beforeend', `
<article class="list-card" data-list-id="${list.id}">
  <a class="list-card__cover" href="${esc(listUrl)}">
    <div class="list-card__cover-grid">
      ${[0,1,2,3].map(i => `<span class="list-card__cover-cell list-card__cover-cell--empty" style="background:linear-gradient(135deg,${esc(c[0])},${esc(c[1])})"></span>`).join('')}
    </div>
    <span class="list-card__cover-overlay" aria-hidden="true"></span>
    <span class="list-card__badge">curadoria</span>
  </a>
  <div class="list-card__body">
    <h3 class="list-card__title"><a href="${esc(listUrl)}">${esc(list.title ?? '')}</a></h3>
    ${list.description ? `<p class="list-card__description">${esc((list.description ?? '').substring(0, 80))}${(list.description ?? '').length > 80 ? '…' : ''}</p>` : ''}
    <div class="list-card__footer">
      <div class="list-card__creator-row">
        <span class="list-card__creator-avatar">${avatar}</span>
        <span class="list-card__creator-name">${esc(list.author_name ?? '')}</span>
      </div>
      <a class="list-card__cta" href="${esc(listUrl)}">Abrir <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg></a>
    </div>
  </div>
</article>`);
        });

        if (page < (meta.total_pages ?? 1)) {
            btn.dataset.page = String(page + 1);
            btn.disabled = false;
        } else {
            btn.parentElement?.remove();
        }
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro ao carregar listas.', type: 'error' });
        btn.disabled = false;
    }
}

// ── Init ─────────────────────────────────────────────────────────────────────

// ── Init ─────────────────────────────────────────────────────────────────────

// Scroll infinito com IntersectionObserver
let communityObserver = null;
let feedObserver      = null;
let communityPage     = 1;
let feedPage          = 1;
let communityLoading  = false;
let feedLoading       = false;

function initInfiniteScroll() {
    const communityGrid = document.getElementById('community-grid');
    const feedGrid      = document.getElementById('feed-grid');
    const rawData       = document.getElementById('listas-data')?.textContent ?? '{}';
    const data          = JSON.parse(rawData);

    communityPage = 1;
    feedPage      = 1;

    if (communityGrid) {
        const sentinel = document.createElement('div');
        sentinel.id = 'community-sentinel';
        sentinel.style.cssText = 'height:1px;pointer-events:none;';
        communityGrid.after(sentinel);

        communityObserver = new IntersectionObserver((entries) => {
            if (!entries[0].isIntersecting || communityLoading) return;
            const loaded  = parseInt(communityGrid.dataset.loaded ?? '0', 10);
            const total   = parseInt(communityGrid.dataset.total ?? '0', 10);
            if (loaded >= total) { communityObserver?.disconnect(); return; }
            communityPage++;
            loadMoreCommunity(communityGrid, data);
        }, { rootMargin: '300px' });

        communityObserver.observe(sentinel);
    }

    if (feedGrid) {
        const sentinel = document.createElement('div');
        sentinel.id = 'feed-sentinel';
        sentinel.style.cssText = 'height:1px;pointer-events:none;';
        feedGrid.after(sentinel);

        feedObserver = new IntersectionObserver((entries) => {
            if (!entries[0].isIntersecting || feedLoading) return;
            const loaded = parseInt(feedGrid.dataset.loaded ?? '0', 10);
            const total  = parseInt(feedGrid.dataset.total ?? '0', 10);
            if (loaded >= total) { feedObserver?.disconnect(); return; }
            feedPage++;
            loadMoreFeed(feedGrid);
        }, { rootMargin: '300px' });

        feedObserver.observe(sentinel);
    }
}

async function loadMoreCommunity(grid, data) {
    if (communityLoading) return;
    communityLoading = true;
    const order = new URLSearchParams(window.location.search).get('order') ?? 'recent';
    try {
        const res   = await apiGet('/playlists', { page: communityPage, per_page: 20, order });
        const items = Array.isArray(res.data) ? res.data : [];
        items.forEach(list => grid.insertAdjacentHTML('beforeend', renderListCard(list)));
        const newLoaded = parseInt(grid.dataset.loaded ?? '0', 10) + items.length;
        grid.dataset.loaded = String(newLoaded);
        if (newLoaded >= parseInt(grid.dataset.total ?? '0', 10)) communityObserver?.disconnect();
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro.', type: 'error' });
    }
    communityLoading = false;
}

async function loadMoreFeed(grid) {
    if (feedLoading) return;
    feedLoading = true;
    try {
        const res   = await apiGet('/playlists/feed', { page: feedPage, per_page: 20 });
        const items = Array.isArray(res.data) ? res.data : [];
        items.forEach(list => grid.insertAdjacentHTML('beforeend', renderListCard(list)));
        const newLoaded = parseInt(grid.dataset.loaded ?? '0', 10) + items.length;
        grid.dataset.loaded = String(newLoaded);
        if (newLoaded >= parseInt(grid.dataset.total ?? '0', 10)) feedObserver?.disconnect();
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message ?? 'Erro.', type: 'error' });
    }
    feedLoading = false;
}

function renderListCard(list) {
    const listUrl = '/lista/' + esc(list.slug ?? '');
    const colors  = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55'],['#1b1206','#d46b1f']];
    const c       = colors[list.id % 4];
    const initial = (list.author_name ?? '?').charAt(0).toUpperCase();
    const count   = list.item_count ?? 0;
    const profileUrl = '/perfil/' + esc(list.author_slug ?? '');
    const avatar  = list.author_avatar_url
        ? `<img src="${esc(list.author_avatar_url)}" alt="${esc(list.author_name ?? '')}" width="28" height="28" loading="lazy" class="list-card__creator-avatar-img">`
        : `<span class="list-card__creator-avatar--fallback">${esc(initial)}</span>`;

    return `
<article class="list-card" data-list-id="${list.id}">
  <a class="list-card__cover" href="${esc(listUrl)}">
    <div class="list-card__cover-grid">
      ${[0,1,2,3].map(i => `<span class="list-card__cover-cell list-card__cover-cell--empty" style="background:linear-gradient(135deg,${esc(c[0])},${esc(c[1])})"></span>`).join('')}
    </div>
    <span class="list-card__cover-overlay" aria-hidden="true"></span>
    <span class="list-card__badge">curadoria</span>
    <span class="list-card__count-badge">${count} ${count === 1 ? 'clipe' : 'clipes'}</span>
  </a>
  <div class="list-card__body">
    <h3 class="list-card__title"><a href="${esc(listUrl)}">${esc(list.title ?? '')}</a></h3>
    ${list.description ? `<p class="list-card__description">${esc((list.description ?? '').substring(0, 80))}${(list.description ?? '').length > 80 ? '…' : ''}</p>` : ''}
    <div class="list-card__footer">
      <div class="list-card__creator-row">
        <a href="${esc(profileUrl)}" class="list-card__creator-link">${avatar}<span class="list-card__creator-name">${esc(list.author_name ?? '')}</span></a>
      </div>
      <a class="list-card__cta" href="${esc(listUrl)}">Abrir <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg></a>
    </div>
  </div>
</article>`;
}

export function init() {
    const isListasPage    = !!document.querySelector('.listas-page');
    const isDetalhe       = !!document.querySelector('.lista-detalhe-page');
    if (!isListasPage && !isDetalhe) return;

    // Modal form submit
    document.getElementById('list-form')?.addEventListener('submit', handleListFormSubmit);

    // Modal close
    document.addEventListener('click', e => {
        const t = e.target;
        if (t?.closest('[data-modal-close]')) closeListModal();
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeListModal();
    });

    // Criar lista
    document.addEventListener('click', e => {
        if (e.target?.closest('[data-list-create]')) {
            openListModal({ isEdit: false });
        }
    });

    // Editar lista
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-list-edit]');
        if (!btn) return;
        const id          = btn.dataset.listEdit;
        const title       = btn.dataset.title ?? '';
        const description = btn.dataset.description ?? '';
        const visibility  = btn.dataset.visibility ?? 'public';
        openListModal({ id, title, description, visibility, isEdit: true });
    });

    // Excluir lista
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-list-delete]');
        if (!btn) return;
        handleListDelete(btn.dataset.listDelete, btn.dataset.listTitle ?? 'esta lista');
    });

    // Remover item da lista
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-remove-item]');
        if (btn) handleRemoveItem(btn);
    });

    // Comentário submit
    document.getElementById('comment-form')?.addEventListener('submit', handleCommentSubmit);

    // Contador chars
    document.getElementById('comment-body')?.addEventListener('input', e => {
        const len = e.target.value.length;
        const el  = document.getElementById('comment-chars');
        if (el) el.textContent = `${len}/1000`;
    });

    // Excluir comentário
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-delete-comment]');
        if (btn) handleDeleteComment(btn.dataset.deleteComment);
    });

    // Carregar mais comentários
    document.getElementById('load-more-comments')?.addEventListener('click', e => {
        handleLoadMoreComments(e.currentTarget);
    });

    // Like em lista (hero button)
    document.getElementById('hero-like-btn')?.addEventListener('click', async e => {
        const btn     = e.currentTarget;
        const listId  = btn.dataset.listLike;
        const isLiked = btn.classList.contains('is-active');
        const data    = JSON.parse(document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
        if (!data.isLoggedIn) { dispatch('vinspe:toast', { message: 'Faça login para curtir.', type: 'info' }); return; }
        btn.disabled = true;
        try {
            if (isLiked) {
                await apiDelete(`/playlists/${listId}/like`);
                btn.classList.remove('is-active');
                btn.setAttribute('aria-pressed', 'false');
                btn.querySelector('svg')?.setAttribute('fill', 'none');
            } else {
                await apiPost(`/playlists/${listId}/like`, {});
                btn.classList.add('is-active');
                btn.setAttribute('aria-pressed', 'true');
                btn.querySelector('svg')?.setAttribute('fill', 'currentColor');
            }
            const countEl = document.getElementById('hero-like-count');
            if (countEl) {
                const cur  = parseInt(countEl.textContent || '0', 10);
                const next = isLiked ? Math.max(0, cur - 1) : cur + 1;
                countEl.textContent = next > 0 ? String(next) : '';
            }
        } catch (err) {
            dispatch('vinspe:toast', { message: err.message ?? 'Erro.', type: 'error' });
        }
        btn.disabled = false;
    });

    // Share
    document.getElementById('share-btn')?.addEventListener('click', () => {
        const url = document.getElementById('share-url-text')?.textContent ?? window.location.href;
        navigator.clipboard?.writeText(url).then(() => {
            dispatch('vinspe:toast', { message: 'Link copiado!' });
        }).catch(() => {
            dispatch('vinspe:toast', { message: 'Não foi possível copiar. Copie manualmente.', type: 'info' });
        });
    });

    // Copy no share card (sidebar)
    document.getElementById('share-copy-btn')?.addEventListener('click', () => {
        const url = document.getElementById('share-url-text')?.textContent ?? window.location.href;
        navigator.clipboard?.writeText(url).then(() => {
            const btn = document.getElementById('share-copy-btn');
            if (btn) { btn.textContent = 'Copiado!'; setTimeout(() => btn.textContent = 'Copiar link', 2000); }
        });
    });

    // Fork (salvar cópia da lista)
    document.getElementById('fork-btn')?.addEventListener('click', async e => {
        const btn   = e.currentTarget;
        const listId = btn.dataset.listFork;
        const title  = btn.dataset.listTitle ?? 'lista';
        if (btn.classList.contains('is-active')) { dispatch('vinspe:toast', { message: 'Você já tem uma cópia desta lista.', type: 'info' }); return; }
        btn.disabled = true;
        try {
            await apiPost('/playlists', { title: 'Cópia: ' + title, visibility: 'private' });
            btn.classList.add('is-active');
            btn.querySelector('span').textContent = 'Salva';
            dispatch('vinspe:toast', { message: 'Lista salva nas suas coleções!' });
        } catch (err) {
            dispatch('vinspe:toast', { message: err.message ?? 'Erro ao salvar.', type: 'error' });
        }
        btn.disabled = false;
    });

    // Add all to list
    document.getElementById('add-all-btn')?.addEventListener('click', async e => {
        const btn = e.currentTarget;
        const data = JSON.parse(document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
        if (!data.isLoggedIn) { dispatch('vinspe:toast', { message: 'Faça login para usar listas.', type: 'info' }); return; }

        // Reuse the existing choosePlaylistId flow from lists.js by simulating click on first btn-list-add
        const firstAdd = document.querySelector('.btn-list-add');
        if (firstAdd) {
            firstAdd.click();
            dispatch('vinspe:toast', { message: 'Selecione uma lista para adicionar todos os clipes.' });
        }
    });

    // Like em lista (card nos grids)
    document.addEventListener('click', async e => {
        const btn = e.target?.closest('[data-list-like]');
        if (!btn || btn.id === 'hero-like-btn') return;
        const listId  = btn.dataset.listLike;
        const isLiked = btn.classList.contains('is-liked') || btn.classList.contains('is-active');
        const data    = JSON.parse(document.getElementById('listas-data')?.textContent ?? document.getElementById('lista-detalhe-data')?.textContent ?? '{}');
        if (!data.isLoggedIn) { dispatch('vinspe:toast', { message: 'Faça login para curtir listas.', type: 'info' }); return; }
        btn.disabled = true;
        try {
            if (isLiked) {
                await apiDelete(`/playlists/${listId}/like`);
                btn.classList.remove('is-liked', 'is-active');
            } else {
                await apiPost(`/playlists/${listId}/like`, {});
                btn.classList.add('is-liked', 'is-active');
            }
            const countEl = btn.querySelector('.list-card__like-count');
            const current = parseInt(countEl?.textContent ?? '0', 10);
            const next    = isLiked ? Math.max(0, current - 1) : current + 1;
            if (countEl) { countEl.textContent = String(next); }
            else if (!isLiked && next > 0) { btn.insertAdjacentHTML('beforeend', `<span class="list-card__like-count">${next}</span>`); }
        } catch (err) {
            dispatch('vinspe:toast', { message: err.message ?? 'Erro.', type: 'error' });
        }
        btn.disabled = false;
    });
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-load-more]');
        if (btn) handleLoadMoreLists(btn);
    });

    // Busca inline no hero
    const searchInput = document.getElementById('listas-search');
    if (searchInput) {
        let searchTimer = null;
        searchInput.addEventListener('input', e => {
            clearTimeout(searchTimer);
            const q = e.target.value.trim().toLowerCase();
            searchTimer = window.setTimeout(() => {
                document.querySelectorAll('.listas-grid .list-card').forEach(card => {
                    const title  = (card.querySelector('.list-card__title')?.textContent ?? '').toLowerCase();
                    const author = (card.querySelector('.list-card__creator-name')?.textContent ?? '').toLowerCase();
                    const match  = q === '' || title.includes(q) || author.includes(q);
                    card.style.display = match ? '' : 'none';
                });
            }, 250);
        });
    }

    // Inicia scroll infinito na página /listas
    if (isListasPage) {
        initInfiniteScroll();
    }
}

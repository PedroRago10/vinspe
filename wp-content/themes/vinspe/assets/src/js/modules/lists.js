import { apiGet, apiPost } from '../utils/api.js';
import { dispatch } from '../router.js';
import { t } from '../utils/i18n.js';

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function ensureListModal() {
    let modal = document.querySelector('[data-list-modal]');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.className = 'vinspe-list-modal';
    modal.setAttribute('data-list-modal', '');
    modal.setAttribute('hidden', '');
    modal.innerHTML = `
        <div class="vinspe-list-modal__backdrop" data-list-modal-close></div>
        <section class="vinspe-list-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="vinspe-list-modal-title">
            <button class="vinspe-list-modal__close" type="button" data-list-modal-close aria-label="${window.vinspeLang === 'en' ? 'Close' : 'Fechar'}">×</button>
            <p class="vinspe-list-modal__eyebrow">${window.vinspeLang === 'en' ? 'Add to list' : 'Adicionar a lista'}</p>
            <h2 id="vinspe-list-modal-title">${window.vinspeLang === 'en' ? 'Choose where to save' : 'Escolha onde salvar'}</h2>
            <div class="vinspe-list-modal__body" data-list-modal-body></div>
            <form class="vinspe-list-modal__new" data-list-modal-form>
                <input type="text" name="title" autocomplete="off" placeholder="${window.vinspeLang === 'en' ? 'New list' : 'Nova lista'}" />
                <button type="submit">${window.vinspeLang === 'en' ? 'Create and add' : 'Criar e adicionar'}</button>
            </form>
        </section>
    `;
    document.body.appendChild(modal);
    return modal;
}

function closeListModal() {
    const modal = document.querySelector('[data-list-modal]');
    if (!modal) return;
    modal.setAttribute('hidden', '');
    document.body.classList.remove('has-list-modal');
}

function openListModal(playlists, musicVideoId) {
    return new Promise((resolve, reject) => {
        const modal = ensureListModal();
        const body = modal.querySelector('[data-list-modal-body]');
        const form = modal.querySelector('[data-list-modal-form]');
        const input = form?.querySelector('input[name="title"]');

        const cleanup = () => {
            modal.querySelectorAll('[data-list-modal-close]').forEach((btn) => {
                btn.removeEventListener('click', onClose);
            });
            form?.removeEventListener('submit', onSubmit);
            closeListModal();
        };

        const onClose = () => {
            cleanup();
            resolve(0);
        };

        const onSubmit = async (event) => {
            event.preventDefault();
            const title = input?.value.trim() ?? '';
            if (title === '') return;
            form?.setAttribute('aria-busy', 'true');
            try {
                const created = await apiPost('/playlists', { title, visibility: 'public' });
                cleanup();
                resolve(parseInt(created.data?.id ?? '0', 10));
            } catch (error) {
                reject(error);
            } finally {
                form?.removeAttribute('aria-busy');
            }
        };

        if (body) {
            body.innerHTML = playlists.length > 0
                ? playlists.map((playlist) => `
                    <button class="vinspe-list-modal__option" type="button" data-playlist-id="${playlist.id}">
                        <span>
                            <strong>${escapeHtml(playlist.title)}</strong>
                            <small>${playlist.visibility === 'private' ? (window.vinspeLang === 'en' ? 'Private' : 'Privada') : (window.vinspeLang === 'en' ? 'Public' : 'Publica')}</small>
                        </span>
                        <em>+</em>
                    </button>
                `).join('')
                : `<div class="vinspe-list-modal__empty">${window.vinspeLang === 'en' ? 'Create your first list to save this clip.' : 'Crie sua primeira lista para salvar este clipe.'}</div>`;
            body.querySelectorAll('[data-playlist-id]').forEach((button) => {
                button.addEventListener('click', () => {
                    cleanup();
                    resolve(parseInt(button.dataset.playlistId ?? '0', 10));
                }, { once: true });
            });
        }

        modal.querySelectorAll('[data-list-modal-close]').forEach((btn) => {
            btn.addEventListener('click', onClose);
        });
        form?.addEventListener('submit', onSubmit);

        modal.removeAttribute('hidden');
        document.body.classList.add('has-list-modal');
        window.setTimeout(() => input?.focus(), 50);
    });
}

async function choosePlaylistId() {
    const result = await apiGet('/users/me/playlists', { per_page: 50 });
    const playlists = Array.isArray(result.data) ? result.data : [];
    return openListModal(playlists);
}

export function init() {
    document.addEventListener('click', async (event) => {
        if (!(event.target instanceof Element)) return;

        const trigger = event.target.closest('[data-list-add], .btn-list-add');
        if (!(trigger instanceof HTMLButtonElement)) return;

        const musicVideoId = parseInt(trigger.dataset.mvId ?? trigger.dataset.musicVideoId ?? '0', 10);
        if (musicVideoId <= 0) return;

        let listId = parseInt(trigger.dataset.listId ?? '0', 10);

        trigger.disabled = true;
        trigger.setAttribute('aria-busy', 'true');

        try {
            if (listId <= 0) {
                listId = await choosePlaylistId();
            }

            if (listId <= 0) return;

            await apiPost(`/playlists/${listId}/items`, { music_video_id: musicVideoId });
            trigger.setAttribute('aria-pressed', 'true');
            trigger.classList.add('is-active');
            trigger.setAttribute('aria-label', t('alreadyInList', 'Ja esta em uma lista.'));
            dispatch('vinspe:toast', { message: t('addedToList', 'Adicionado a lista.') });
        } catch (error) {
            if (error.status === 401) {
                const loginUrl = (window.vinspeCfg?.loginUrl ?? '/entrar')
                    + '?redirect_to=' + encodeURIComponent(window.location.href);
                window.location.href = loginUrl;
                return;
            }
            dispatch('vinspe:toast', { message: error.message, type: 'error' });
        } finally {
            trigger.disabled = false;
            trigger.removeAttribute('aria-busy');
        }
    });
}

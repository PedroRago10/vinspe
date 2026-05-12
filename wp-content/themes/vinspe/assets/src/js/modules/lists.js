import { apiPost } from '../utils/api.js';
import { dispatch } from '../router.js';
import { t } from '../utils/i18n.js';

export function init() {
    document.addEventListener('click', async (event) => {
        if (!(event.target instanceof Element)) return;

        const trigger = event.target.closest('[data-list-add], .btn-list-add');
        if (!(trigger instanceof HTMLButtonElement)) return;

        const musicVideoId = parseInt(trigger.dataset.mvId ?? trigger.dataset.musicVideoId ?? '0', 10);
        if (musicVideoId <= 0) return;

        const listId = parseInt(trigger.dataset.listId ?? '0', 10);

        if (listId <= 0) {
            dispatch('vinspe:list:modal:open', { musicVideoId });
            return;
        }

        trigger.disabled = true;
        trigger.setAttribute('aria-busy', 'true');

        try {
            await apiPost(`/lists/${listId}/items`, { music_video_id: musicVideoId });
            dispatch('vinspe:toast', { message: t('addedToList', 'Adicionado à lista.') });
        } catch (error) {
            dispatch('vinspe:toast', { message: error.message, type: 'error' });
        } finally {
            trigger.disabled = false;
            trigger.removeAttribute('aria-busy');
        }
    });
}

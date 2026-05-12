/**
 * Vinspe social module.
 *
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
        if (isFav) {
            await apiDelete(`/favorites/${mvId}`);
        } else {
            await apiPost('/favorites', { music_video_id: parseInt(mvId, 10) });
        }

        const newState = !isFav;
        btn.setAttribute('aria-pressed', newState ? 'true' : 'false');
        btn.setAttribute(
            'aria-label',
            newState
                ? (window.vinspei18n?.removeFromFavorites ?? 'Remover dos favoritos')
                : (window.vinspei18n?.addToFavorites ?? 'Adicionar aos favoritos')
        );
        btn.classList.toggle('is-active', newState);

        dispatch('vinspe:favorite:changed', { mvId, isFavorite: newState });
    } catch (err) {
        console.error('[Social] Favorite toggle failed:', err);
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

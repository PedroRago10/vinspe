/**
 * Vinspe — Social module
 *
 * Handles:
 *   - Follow / unfollow users.
 *   - Favorite / unfavorite music videos.
 *   - Add to list modal trigger.
 *   - Activity feed lazy loading.
 *
 * Requirement 4.1  — Follow/unfollow stored in mv_follows.
 * Requirement 5.5  — Favorite stored in mv_favorites.
 * Requirement 14.6 — ARIA pressed state updates.
 */

import { apiPost, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';

/**
 * Toggle follow state for a user.
 *
 * @param {HTMLButtonElement} btn
 */
async function toggleFollow(btn) {
    const userId  = btn.dataset.userId ?? '';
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
            : (window.vinspei18n?.follow    ?? 'Seguir');

        dispatch('vinspe:follow:changed', { userId, isFollowing: newState });

    } catch (err) {
        console.error('[Social] Follow toggle failed:', err);
    } finally {
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
    }
}

/**
 * Toggle favorite state for a music video.
 *
 * @param {HTMLButtonElement} btn
 */
async function toggleFavorite(btn) {
    const mvId      = btn.dataset.mvId ?? '';
    const isFav     = btn.getAttribute('aria-pressed') === 'true';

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
                : (window.vinspei18n?.addToFavorites      ?? 'Adicionar aos favoritos')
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

/**
 * Open the "add to list" modal.
 *
 * @param {HTMLButtonElement} btn
 */
function openListModal(btn) {
    const mvId = btn.dataset.mvId ?? '';
    dispatch('vinspe:list:modal:open', { mvId });
}

/**
 * Initialise the social module.
 */
export function init() {
    // Delegated click handler for all social actions.
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;

        const followBtn   = e.target.closest('.btn-follow');
        const favoriteBtn = e.target.closest('.btn-favorite');
        const listBtn     = e.target.closest('.btn-list-add');

        if (followBtn instanceof HTMLButtonElement)   toggleFollow(followBtn);
        if (favoriteBtn instanceof HTMLButtonElement) toggleFavorite(favoriteBtn);
        if (listBtn instanceof HTMLButtonElement)     openListModal(listBtn);
    });
}

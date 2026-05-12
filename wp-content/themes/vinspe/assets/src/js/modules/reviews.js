/**
 * Vinspe — Reviews module
 *
 * Handles:
 *   - Star-rating input widget (interactive).
 *   - Review form submission via REST API.
 *   - Like/unlike reviews.
 *   - ARIA live region updates for dynamic feedback.
 *
 * Requirement 3.1  — Accept rating 0.0–10.0.
 * Requirement 3.4  — Reject duplicate reviews.
 * Requirement 14.6 — ARIA labels and live regions.
 */

import { apiPost, apiPut, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';
import { t } from '../utils/i18n.js';

/**
 * Initialise the interactive star-rating widget.
 *
 * @param {HTMLElement} container
 */
function initRatingWidget(container) {
    const stars = /** @type {NodeListOf<HTMLButtonElement>} */ (
        container.querySelectorAll('.rating-input__star')
    );
    const hiddenInput = /** @type {HTMLInputElement|null} */ (
        container.querySelector('input[name="rating"]')
    );
    const output = container.querySelector('.rating-input__value');

    if (!stars.length || !hiddenInput) return;

    stars.forEach((star, index) => {
        star.addEventListener('click', () => {
            const value = parseFloat(star.dataset.value ?? '0');
            hiddenInput.value = String(value);
            if (output) output.textContent = value.toFixed(1);
            updateStarDisplay(stars, value);
            container.setAttribute('aria-valuenow', String(value));
        });

        star.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
                e.preventDefault();
                const next = stars[index + 1];
                if (next) next.focus();
            }
            if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
                e.preventDefault();
                const prev = stars[index - 1];
                if (prev) prev.focus();
            }
        });
    });
}

/**
 * Update star visual state.
 *
 * @param {NodeListOf<HTMLButtonElement>} stars
 * @param {number} value  Selected value (0–10).
 */
function updateStarDisplay(stars, value) {
    stars.forEach((star) => {
        const starVal = parseFloat(star.dataset.value ?? '0');
        star.classList.toggle('is-active', starVal <= value);
        star.setAttribute('aria-pressed', starVal <= value ? 'true' : 'false');
    });
}

/**
 * Submit a review via the REST API.
 *
 * @param {HTMLFormElement} form
 */
async function submitReview(form) {
    const statusEl = form.querySelector('.review-form__status');
    const submitBtn = /** @type {HTMLButtonElement|null} */ (form.querySelector('[type="submit"]'));

    const setStatus = (msg, isError = false) => {
        if (!statusEl) return;
        statusEl.textContent = msg;
        statusEl.setAttribute('role', isError ? 'alert' : 'status');
        statusEl.classList.toggle('is-error', isError);
    };

    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.setAttribute('aria-busy', 'true');
    }

    try {
        const data = new FormData(form);
        const mvId = form.dataset.mvId;
        const subRatings = {};
        const subRatingFields = {
            direction: 'rating_direction',
            photography: 'rating_photography',
            music: 'rating_music',
            editing: 'rating_editing',
            creativity: 'rating_creativity',
        };

        Object.entries(subRatingFields).forEach(([key, field]) => {
            const raw = data.get(field)?.toString() ?? '';

            if (raw !== '' && !Number.isNaN(parseFloat(raw))) {
                subRatings[key] = parseFloat(raw);
            }
        });

        const payload = {
            music_video_id: parseInt(mvId ?? '0', 10),
            rating:         parseFloat(data.get('rating')?.toString() ?? '0'),
            review_text:    data.get('review_text')?.toString() ?? '',
            sub_ratings:    subRatings,
        };

        const reviewId = form.dataset.reviewId;
        const result = reviewId
            ? await apiPut(`/reviews/${reviewId}`, payload)
            : await apiPost(`/music-videos/${mvId}/reviews`, payload);

        setStatus(t('reviewSaved', 'Avaliação salva com sucesso!'));
        dispatch('vinspe:review:saved', { review: result.data });
        form.reset();

    } catch (err) {
        const msg = /** @type {any} */ (err)?.body?.errors?.[0]?.message
            ?? t('reviewError', 'Erro ao salvar avaliação. Tente novamente.');
        setStatus(msg, true);
    } finally {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.removeAttribute('aria-busy');
        }
    }
}

/**
 * Toggle like on a review.
 *
 * @param {HTMLButtonElement} btn
 */
async function toggleLike(btn) {
    const objectType = btn.dataset.objectType ?? 'review';
    const objectId   = btn.dataset.objectId ?? '';
    const isLiked    = btn.getAttribute('aria-pressed') === 'true';
    const countEl    = btn.querySelector('[aria-live]');

    btn.disabled = true;

    try {
        const endpoint = objectType === 'music_video'
            ? `/music-videos/${objectId}/likes`
            : `/likes/${objectType}/${objectId}`;

        const result = isLiked
            ? await apiDelete(endpoint)
            : objectType === 'music_video'
                ? await apiPost(endpoint)
                : await apiPost('/likes', { object_type: objectType, object_id: parseInt(objectId, 10) });

        const newCount = result.data?.like_count ?? 0;
        const newState = !isLiked;

        btn.setAttribute('aria-pressed', newState ? 'true' : 'false');
        if (countEl) countEl.textContent = String(newCount);

    } catch (err) {
        dispatch('vinspe:toast', { message: err.message, type: 'error' });
    } finally {
        btn.disabled = false;
    }
}

/**
 * Initialise the reviews module.
 * Attaches event listeners to review forms and like buttons.
 */
export function init() {
    // Review forms.
    document.addEventListener('submit', (e) => {
        const form = /** @type {HTMLFormElement|null} */ (
            (e.target instanceof HTMLFormElement
                && (e.target.classList.contains('review-form') || e.target.classList.contains('review-composer__form')))
                ? e.target
                : null
        );
        if (!form) return;
        e.preventDefault();
        submitReview(form);
    });

    // Star rating widgets.
    document.querySelectorAll('.rating-input').forEach((el) => {
        initRatingWidget(/** @type {HTMLElement} */ (el));
    });

    // Like buttons (delegated).
    document.addEventListener('click', (e) => {
        const btn = /** @type {HTMLButtonElement|null} */ (
            (e.target instanceof Element) ? e.target.closest('.btn-like') : null
        );
        if (!btn) return;
        toggleLike(btn);
    });

    // Re-init after SPA navigation.
    document.addEventListener('vinspe:navigate:end', () => {
        document.querySelectorAll('.rating-input').forEach((el) => {
            initRatingWidget(/** @type {HTMLElement} */ (el));
        });
    });
}

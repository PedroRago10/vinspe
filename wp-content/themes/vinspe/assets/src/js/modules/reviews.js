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

import { apiGet, apiPost, apiPut, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';
import { t } from '../utils/i18n.js';
import { vinspeConfirm } from '../utils/confirm.js';

/**
 * Initialise the interactive star-rating widget.
 *
 * Supports half-star precision: each star has a hidden left-half button
 * (.rating-input__star--half) and a visible full button (.rating-input__star--full).
 * Clicking the half button sets value N-0.5; clicking the full button sets value N.
 *
 * @param {HTMLElement} container
 */
function initRatingWidget(container) {
    const stars = /** @type {NodeListOf<HTMLButtonElement>} */ (
        container.querySelectorAll('.rating-input__star')
    );
    const hiddenInput = /** @type {HTMLInputElement|null} */ (
        container.querySelector('input[name="rating"]')
        ?? container.closest('form')?.querySelector('input[name="rating"]')
    );
    const output = container.querySelector('.rating-input__value');

    if (!stars.length || !hiddenInput) return;

    // Inject SVG gradient for half-star display (once per page)
    if (!document.getElementById('half-star-gradient-defs')) {
        const svgDefs = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svgDefs.setAttribute('id', 'half-star-gradient-defs');
        svgDefs.setAttribute('aria-hidden', 'true');
        svgDefs.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden;';
        svgDefs.innerHTML = `<defs>
            <linearGradient id="half-star-gradient" x1="0" x2="1" y1="0" y2="0">
                <stop offset="50%" stop-color="var(--star-color-filled, #f6b73c)"/>
                <stop offset="50%" stop-color="transparent"/>
            </linearGradient>
        </defs>`;
        document.body.prepend(svgDefs);
    }

    // Keyboard navigation: only full-star buttons are in tab order
    const fullStars = /** @type {HTMLButtonElement[]} */ (
        [...stars].filter(s => s.classList.contains('rating-input__star--full'))
    );

    stars.forEach((star, index) => {
        star.addEventListener('click', () => {
            const value = parseFloat(star.dataset.value ?? '0');
            hiddenInput.value = String(value);
            if (output) output.textContent = value.toFixed(1);
            const composerScore = container.closest('.review-composer')?.querySelector('.review-composer__score-value');
            if (composerScore) composerScore.textContent = value.toFixed(1);
            updateStarDisplay(stars, value);
            container.setAttribute('aria-valuenow', String(value));
        });
    });

    // Keyboard navigation on full-star buttons only
    fullStars.forEach((star, index) => {
        star.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
                e.preventDefault();
                const next = fullStars[index + 1];
                if (next) next.focus();
            }
            if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
                e.preventDefault();
                const prev = fullStars[index - 1];
                if (prev) prev.focus();
            }
        });
    });
}

/**
 * Update star visual state.
 *
 * For half-star widgets: full stars light up when value >= their data-value.
 * Half-star buttons (left half) light up when value >= their data-value.
 *
 * @param {NodeListOf<HTMLButtonElement>} stars
 * @param {number} value  Selected value (0–10).
 */
function updateStarDisplay(stars, value) {
    stars.forEach((star) => {
        const starVal = parseFloat(star.dataset.value ?? '0');
        const isActive = value >= starVal - 0.001; // small epsilon for float comparison
        star.classList.toggle('is-active', isActive);
        star.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        // Update SVG fill for full-star buttons
        if (star.classList.contains('rating-input__star--full')) {
            const svg = star.querySelector('svg');
            if (svg) svg.setAttribute('fill', isActive ? 'currentColor' : 'none');
        }
    });
}

/**
 * Submit a review via the REST API.
 *
 * @param {HTMLFormElement} form
 */
async function submitReview(form) {
    if (form.dataset.submitting === 'true') return;
    form.dataset.submitting = 'true';

    const statusEl = form.querySelector('.review-form__status')
        ?? form.closest('.review-form-section')?.querySelector('.review-form__status');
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
        await refreshMusicVideoSections();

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
        btn.classList.toggle('is-active', newState);
        if (countEl) countEl.textContent = newCount > 0 ? String(newCount) : '';
        document.querySelectorAll(`[data-like-count="${objectType}:${objectId}"]`).forEach((el) => {
            el.textContent = new Intl.NumberFormat().format(Number(newCount));
        });

    } catch (err) {
        if (err.status === 401) {
            const loginUrl = (window.vinspeCfg?.loginUrl ?? '/entrar')
                + '?redirect_to=' + encodeURIComponent(window.location.href);
            window.location.href = loginUrl;
            return;
        }
        dispatch('vinspe:toast', { message: err.message, type: 'error' });
    } finally {
        btn.disabled = false;
    }
}

function setRatingFromStar(star) {
    const container = star.closest('.rating-input');
    if (!(container instanceof HTMLElement)) return;

    const stars = /** @type {NodeListOf<HTMLButtonElement>} */ (
        container.querySelectorAll('.rating-input__star')
    );
    const hiddenInput = /** @type {HTMLInputElement|null} */ (
        container.querySelector('input[name="rating"]')
        ?? container.closest('form')?.querySelector('input[name="rating"]')
    );
    const output = container.querySelector('.rating-input__value');
    const value = parseFloat(star.dataset.value ?? '0');

    if (hiddenInput) hiddenInput.value = String(value);
    if (output) output.textContent = value.toFixed(1);

    const composerScore = container.closest('.review-composer')?.querySelector('.review-composer__score-value');
    if (composerScore) composerScore.textContent = value.toFixed(1);

    updateStarDisplay(stars, value);
    container.setAttribute('aria-valuenow', String(value));
}

async function hydrateLikeButton(btn) {
    const objectType = btn.dataset.objectType ?? 'review';
    const objectId = btn.dataset.objectId ?? '';
    if (objectId === '') return;

    try {
        const endpoint = objectType === 'music_video'
            ? `/music-videos/${objectId}/likes`
            : `/likes/${objectType}/${objectId}`;
        const result = await apiGet(endpoint, { _: Date.now() });
        const liked = result.data?.liked === true;
        const count = result.data?.like_count ?? 0;
        const countEl = btn.querySelector('[aria-live]');

        btn.setAttribute('aria-pressed', liked ? 'true' : 'false');
        btn.classList.toggle('is-active', liked);
        if (countEl) countEl.textContent = count > 0 ? String(count) : '';
    } catch {
        return;
    }
}

function renderComment(comment, isReply = false, parentAuthor = '') {
    const author = comment?.author_name ?? 'Usuario';
    const text = comment?.comment_text ?? '';
    const initial = author.trim().charAt(0).toUpperCase() || 'U';
    const mentionHtml = (isReply && parentAuthor !== '')
        ? `<span class="mv-review-comment__mention">@${escapeHtml(parentAuthor)}</span> `
        : '';

    return `
        <article class="mv-review-comment${isReply ? ' mv-review-comment--reply' : ''}" data-comment-id="${comment?.id ?? ''}">
            <span class="mv-review-comment__avatar">${initial}</span>
            <div class="mv-review-comment__content">
                <header><strong>${escapeHtml(author)}</strong></header>
                <p>${mentionHtml}${escapeHtml(text)}</p>
                <div class="mv-review-comment__actions">
                    <button type="button" class="mv-review-comment__like" data-object-type="comment" data-object-id="${comment?.id ?? ''}" aria-pressed="false" aria-label="Curtir resposta de ${escapeHtml(author)}">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                        <span aria-live="polite" aria-atomic="true"></span>
                    </button>
                    <button type="button" class="mv-review-comment__reply" data-review-reply-toggle="${comment?.object_id ?? ''}" data-parent-id="${comment?.id ?? ''}" data-parent-author="${escapeHtml(author)}">${window.vinspeLang === 'en' ? 'Reply' : 'Responder'}</button>
                </div>
                <div class="mv-review-comment__children"></div>
            </div>
        </article>
    `;
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function hydrateLikeButtons(root = document) {
    root.querySelectorAll('.btn-like, .mv-review-comment__like').forEach((btn) => {
        if (btn instanceof HTMLButtonElement) hydrateLikeButton(btn);
    });
}

async function refreshMusicVideoSections() {
    try {
        const response = await fetch(window.location.href, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store',
        });
        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');

        ['.review-composer', '.mv-reviews', '.mv-stats-bar', '.mv-hero__actions'].forEach((selector) => {
            const fresh = doc.querySelector(selector);
            const current = document.querySelector(selector);
            if (fresh && current) current.replaceWith(fresh);
        });

        document.querySelectorAll('.rating-input').forEach((el) => {
            initRatingWidget(/** @type {HTMLElement} */ (el));
        });
        hydrateLikeButtons();
    } catch {
        window.location.reload();
    }
}

/**
 * Initialise the reviews module.
 * Attaches event listeners to review forms and like buttons.
 */
export function init() {
    document.addEventListener('click', (e) => {
        const star = e.target instanceof Element ? e.target.closest('.rating-input__star') : null;
        if (!(star instanceof HTMLButtonElement)) return;
        e.preventDefault();
        setRatingFromStar(star);
    }, true);

    // Review forms.
    document.addEventListener('submit', (e) => {
        // Inline comment edit form
        const editForm = e.target instanceof HTMLFormElement && e.target.matches('[data-comment-edit-form]')
            ? e.target : null;
        if (editForm) {
            e.preventDefault();
            submitCommentEdit(editForm);
            return;
        }

        const replyForm = e.target instanceof HTMLFormElement && e.target.matches('[data-review-reply-form]')
            ? e.target
            : null;

        if (replyForm) {
            e.preventDefault();
            submitReply(replyForm);
            return;
        }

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
    hydrateLikeButtons();

    // Like buttons (delegated).
    document.addEventListener('click', (e) => {
        const editToggle = e.target instanceof Element ? e.target.closest('[data-review-edit-toggle]') : null;
        if (editToggle instanceof HTMLButtonElement) {
            const composer = editToggle.closest('.review-composer');
            const locked = composer?.querySelector('[data-review-locked]');
            const form = composer?.querySelector('.review-composer__form');
            if (locked instanceof HTMLElement) locked.hidden = true;
            if (form instanceof HTMLFormElement) {
                form.hidden = false;
                form.querySelector('.rating-input__star')?.focus();
            }
            return;
        }

        const replyToggle = e.target instanceof Element ? e.target.closest('[data-review-reply-toggle]') : null;
        if (replyToggle instanceof HTMLButtonElement) {
            const form = document.querySelector(`[data-review-reply-form][data-review-id="${replyToggle.dataset.reviewReplyToggle}"]`);
            if (form instanceof HTMLFormElement) {
                const parentInput = /** @type {HTMLInputElement|null} */ (form.querySelector('input[name="parent_id"]'));
                if (parentInput) parentInput.value = replyToggle.dataset.parentId ?? '';
                // store parent author for @mention on submit
                form.dataset.parentAuthor = replyToggle.dataset.parentAuthor ?? '';
                form.hidden = !form.hidden;
                if (!form.hidden) form.querySelector('textarea')?.focus();
            }
            return;
        }

        // Edit toggle — show inline edit form
        const editToggle2 = e.target instanceof Element ? e.target.closest('[data-comment-edit]') : null;
        if (editToggle2 instanceof HTMLButtonElement) {
            const commentId = editToggle2.dataset.commentEdit ?? '';
            const editForm = document.querySelector(`[data-comment-edit-form="${commentId}"]`);
            const actionsRow = editToggle2.closest('.mv-review-comment__actions');
            const textP = editToggle2.closest('.mv-review-comment__content')?.querySelector('p');
            if (editForm instanceof HTMLFormElement) {
                editForm.hidden = false;
                if (actionsRow instanceof HTMLElement) actionsRow.hidden = true;
                if (textP instanceof HTMLElement) textP.hidden = true;
                editForm.querySelector('textarea')?.focus();
            }
            return;
        }

        // Edit cancel
        const editCancel = e.target instanceof Element ? e.target.closest('[data-comment-edit-cancel]') : null;
        if (editCancel instanceof HTMLButtonElement) {
            const commentId = editCancel.dataset.commentEditCancel ?? '';
            const editForm = document.querySelector(`[data-comment-edit-form="${commentId}"]`);
            const article = editForm?.closest('article');
            const actionsRow = article?.querySelector('.mv-review-comment__actions');
            const textP = article?.querySelector('p');
            if (editForm instanceof HTMLFormElement) {
                editForm.hidden = true;
                if (actionsRow instanceof HTMLElement) actionsRow.hidden = false;
                if (textP instanceof HTMLElement) textP.hidden = false;
            }
            return;
        }

        // Delete
        const deleteBtn = e.target instanceof Element ? e.target.closest('[data-comment-delete]') : null;
        if (deleteBtn instanceof HTMLButtonElement) {
            const commentId = deleteBtn.dataset.commentDelete ?? '';
            if (commentId === '') return;
            vinspeConfirm({
                title: window.vinspeLang === 'en' ? 'Delete reply?' : 'Deletar resposta?',
                body: window.vinspeLang === 'en' ? 'This action cannot be undone.' : 'Essa ação não pode ser desfeita.',
                okLabel: window.vinspeLang === 'en' ? 'Delete' : 'Deletar',
                cancelLabel: window.vinspeLang === 'en' ? 'Cancel' : 'Cancelar',
                variant: 'danger',
            }).then((confirmed) => {
                if (confirmed) deleteComment(deleteBtn, commentId);
            });
            return;
        }

        const btn = /** @type {HTMLButtonElement|null} */ (
            (e.target instanceof Element) ? e.target.closest('.btn-like, .mv-review-card__like, .mv-review-comment__like') : null
        );
        if (!btn) return;
        toggleLike(btn);
    });

    // Re-init after SPA navigation.
    document.addEventListener('vinspe:navigate:end', () => {
        document.querySelectorAll('.rating-input').forEach((el) => {
            initRatingWidget(/** @type {HTMLElement} */ (el));
        });
        hydrateLikeButtons();
    });

    // Re-hydrate like buttons when listings.js inserts new AJAX cards
    document.addEventListener('vinspe:cards:rendered', (e) => {
        const root = e.detail?.root ?? document;
        root.querySelectorAll('.btn-like, .mv-review-comment__like').forEach((btn) => {
            if (btn instanceof HTMLButtonElement && !btn.dataset.hydrated) {
                btn.dataset.hydrated = '1';
                hydrateLikeButton(btn);
            }
        });
    });
}

async function submitReply(form) {
    if (form.dataset.submitting === 'true') return;

    const reviewId = form.dataset.reviewId ?? '';
    const textarea = /** @type {HTMLTextAreaElement|null} */ (form.querySelector('textarea[name="comment_text"]'));
    const parentInput = /** @type {HTMLInputElement|null} */ (form.querySelector('input[name="parent_id"]'));
    const text = textarea?.value.trim() ?? '';
    const submitBtn = /** @type {HTMLButtonElement|null} */ (form.querySelector('[type="submit"]'));
    const parentId = parentInput?.value.trim() ?? '';
    const signature = `${reviewId}:${parentId}:${text}`;
    window.vinspeReplyLocks ??= new Set();

    if (reviewId === '' || text === '') return;
    if (window.vinspeReplyLocks.has(signature)) return;
    window.vinspeReplyLocks.add(signature);
    form.dataset.submitting = 'true';

    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.setAttribute('aria-busy', 'true');
    }

    try {
        const payload = {
            object_type: 'review',
            object_id: parseInt(reviewId, 10),
            comment_text: text,
        };

        if (parentId !== '') payload.parent_id = parseInt(parentId, 10);

        const result = await apiPost('/comments', payload);
        const parentAuthor = form.dataset.parentAuthor ?? '';
        const thread = document.querySelector(`[data-review-thread="${reviewId}"]`);
        const parentChildren = parentId !== ''
            ? document.querySelector(`[data-comment-id="${parentId}"] .mv-review-comment__children`)
            : null;
        if (parentChildren) {
            parentChildren.insertAdjacentHTML('beforeend', renderComment(result.data, true, parentAuthor));
        } else if (thread) {
            thread.insertAdjacentHTML('beforeend', renderComment(result.data));
        }
        if (textarea) textarea.value = '';
        if (parentInput) parentInput.value = '';
        form.dataset.parentAuthor = '';
        form.hidden = true;
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message, type: 'error' });
    } finally {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.removeAttribute('aria-busy');
        }
        delete form.dataset.submitting;
        window.setTimeout(() => window.vinspeReplyLocks?.delete(signature), 1500);
    }
}

async function submitCommentEdit(form) {
    if (form.dataset.submitting === 'true') return;
    form.dataset.submitting = 'true';

    const commentId = form.dataset.commentEditForm ?? '';
    const textarea  = /** @type {HTMLTextAreaElement|null} */ (form.querySelector('textarea[name="comment_text"]'));
    const newText   = textarea?.value.trim() ?? '';
    const submitBtn = /** @type {HTMLButtonElement|null} */ (form.querySelector('[type="submit"]'));

    if (commentId === '' || newText === '') {
        delete form.dataset.submitting;
        return;
    }

    if (submitBtn) { submitBtn.disabled = true; submitBtn.setAttribute('aria-busy', 'true'); }

    try {
        await apiPut(`/comments/${commentId}`, { comment_text: newText });

        // Update the visible text in the article
        const article  = form.closest('article');
        const textP    = article?.querySelector('p');
        if (textP instanceof HTMLElement) {
            // Preserve the @mention span if present
            const mention = textP.querySelector('.mv-review-comment__mention');
            textP.textContent = newText;
            if (mention) textP.prepend(mention);
            textP.hidden = false;
        }

        // Hide form, restore actions
        form.hidden = true;
        const actionsRow = article?.querySelector('.mv-review-comment__actions');
        if (actionsRow instanceof HTMLElement) actionsRow.hidden = false;

    } catch (err) {
        dispatch('vinspe:toast', { message: err.message, type: 'error' });
    } finally {
        if (submitBtn) { submitBtn.disabled = false; submitBtn.removeAttribute('aria-busy'); }
        delete form.dataset.submitting;
    }
}

async function deleteComment(btn, commentId) {
    btn.disabled = true;

    try {
        await apiDelete(`/comments/${commentId}`);

        const article = btn.closest('article');
        if (article instanceof HTMLElement) {
            article.style.transition = 'opacity 250ms ease, transform 250ms ease';
            article.style.opacity = '0';
            article.style.transform = 'scale(0.96)';
            window.setTimeout(() => article.remove(), 260);
        }
    } catch (err) {
        dispatch('vinspe:toast', { message: err.message, type: 'error' });
        btn.disabled = false;
    }
}

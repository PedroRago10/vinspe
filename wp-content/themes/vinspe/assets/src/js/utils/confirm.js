/**
 * vinspeConfirm — custom confirm dialog, replaces window.confirm.
 *
 * Usage:
 *   const confirmed = await vinspeConfirm({ title, body, okLabel, cancelLabel, variant });
 *
 * Returns a Promise<boolean>. Resolves true on confirm, false on cancel/dismiss.
 */

let backdropEl = null;

function getOrCreateBackdrop() {
    if (backdropEl) return backdropEl;

    backdropEl = document.createElement('div');
    backdropEl.className = 'vinspe-confirm-backdrop';
    backdropEl.setAttribute('role', 'dialog');
    backdropEl.setAttribute('aria-modal', 'true');
    backdropEl.setAttribute('aria-labelledby', 'vinspe-confirm-title');
    backdropEl.setAttribute('aria-describedby', 'vinspe-confirm-body');
    document.body.appendChild(backdropEl);

    return backdropEl;
}

/**
 * @param {object} options
 * @param {string} [options.title]       — Dialog heading
 * @param {string} [options.body]        — Supporting text
 * @param {string} [options.okLabel]     — Confirm button label
 * @param {string} [options.cancelLabel] — Cancel button label
 * @param {'danger'|'warning'} [options.variant] — Visual variant
 * @returns {Promise<boolean>}
 */
export function vinspeConfirm({
    title = 'Tem certeza?',
    body = '',
    okLabel = 'Confirmar',
    cancelLabel = 'Cancelar',
    variant = 'danger',
} = {}) {
    return new Promise((resolve) => {
        const backdrop = getOrCreateBackdrop();

        const iconSvg = variant === 'danger'
            ? `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                 <polyline points="3 6 5 6 21 6"/>
                 <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                 <path d="M10 11v6M14 11v6"/>
                 <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
               </svg>`
            : `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                 <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                 <line x1="12" y1="9" x2="12" y2="13"/>
                 <line x1="12" y1="17" x2="12.01" y2="17"/>
               </svg>`;

        backdrop.innerHTML = `
            <div class="vinspe-confirm-dialog" role="document">
                <div class="vinspe-confirm-icon vinspe-confirm-icon--${variant}">
                    ${iconSvg}
                </div>
                <p class="vinspe-confirm-title" id="vinspe-confirm-title">${escapeHtml(title)}</p>
                ${body ? `<p class="vinspe-confirm-body" id="vinspe-confirm-body">${escapeHtml(body)}</p>` : ''}
                <div class="vinspe-confirm-actions">
                    <button type="button" class="vinspe-confirm-cancel">${escapeHtml(cancelLabel)}</button>
                    <button type="button" class="vinspe-confirm-ok">${escapeHtml(okLabel)}</button>
                </div>
            </div>
        `;

        const dialog   = backdrop.querySelector('.vinspe-confirm-dialog');
        const okBtn    = backdrop.querySelector('.vinspe-confirm-ok');
        const cancelBtn = backdrop.querySelector('.vinspe-confirm-cancel');

        // Show with animation
        requestAnimationFrame(() => {
            backdrop.classList.add('is-visible');
            okBtn.focus();
        });

        function close(result) {
            backdrop.classList.remove('is-visible');
            // Wait for transition, then clean up
            backdrop.addEventListener('transitionend', () => {
                backdrop.innerHTML = '';
            }, { once: true });
            resolve(result);
        }

        okBtn.addEventListener('click', () => close(true));
        cancelBtn.addEventListener('click', () => close(false));

        // Close on backdrop click
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) close(false);
        });

        // Close on Escape
        function onKeydown(e) {
            if (e.key === 'Escape') {
                document.removeEventListener('keydown', onKeydown);
                close(false);
            }
            // Trap focus inside dialog
            if (e.key === 'Tab') {
                const focusable = /** @type {NodeListOf<HTMLElement>} */ (
                    dialog.querySelectorAll('button')
                );
                const first = focusable[0];
                const last  = focusable[focusable.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault(); last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault(); first.focus();
                }
            }
        }
        document.addEventListener('keydown', onKeydown);
    });
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

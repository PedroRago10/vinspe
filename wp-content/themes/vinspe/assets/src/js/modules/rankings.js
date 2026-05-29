/**
 * Vinspe — Rankings module (/rankings)
 * - Botão Seguir / Deixar de seguir nos top críticos
 */
import { apiPost, apiDelete } from '../utils/api.js';
import { dispatch } from '../router.js';

function initFollowButtons() {
    document.addEventListener('click', async (e) => {
        const btn = e.target?.closest('.rankings-follow-btn');
        if (!btn) return;

        const userId = btn.dataset.userId;
        const action = btn.dataset.action; // 'follow' | 'unfollow'
        if (!userId) return;

        btn.disabled = true;

        try {
            if (action === 'follow') {
                await apiPost(`/users/${userId}/follow`, {});
                btn.dataset.action = 'unfollow';
                btn.classList.add('is-following');
                btn.setAttribute('aria-pressed', 'true');
                btn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg><span>Seguindo</span>`;

                // Atualiza contador de seguidores no item
                const meta = btn.closest('.rankings-critic')?.querySelector('.rankings-critic__meta');
                if (meta) {
                    const text = meta.textContent ?? '';
                    const match = text.match(/(\d+) seguid/);
                    if (match) {
                        const newCount = parseInt(match[1], 10) + 1;
                        meta.textContent = text.replace(/\d+ seguid(or|ores)/, `${newCount} seguidore${newCount === 1 ? '' : 's'}`);
                    }
                }
            } else {
                await apiDelete(`/users/${userId}/follow`);
                btn.dataset.action = 'follow';
                btn.classList.remove('is-following');
                btn.setAttribute('aria-pressed', 'false');
                btn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg><span>Seguir</span>`;
            }
        } catch (err) {
            if (err.status === 401) {
                dispatch('vinspe:toast', { message: 'Faça login para seguir usuários.', type: 'info' });
            } else {
                dispatch('vinspe:toast', { message: err.message ?? 'Erro ao processar. Tente novamente.', type: 'error' });
            }
        } finally {
            btn.disabled = false;
        }
    });
}

export function init() {
    if (!document.querySelector('.rankings-page')) return;
    initFollowButtons();
}

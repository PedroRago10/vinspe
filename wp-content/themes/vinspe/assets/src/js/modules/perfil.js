/**
 * Vinspe — Perfil Page Module
 *
 * - Tabs com delegação (funciona após SPA swap)
 * - Botão Seguir / Deixar de seguir
 * - Configurações: salvar via REST
 * - data-go-tab para navegação por stats/botões
 */
import { apiPost, apiDelete, apiGet } from '../utils/api.js';
import { dispatch } from '../router.js';

// ── Helpers ───────────────────────────────────────────────────────────────────

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function timeAgo(dateStr) {
    if (!dateStr) return '';
    const ago = (Date.now() - new Date(dateStr).getTime()) / 1000;
    const isEn = window.vinspeLang === 'en';
    if (ago < 60)     return isEn ? 'just now'                             : 'agora mesmo';
    if (ago < 3600)   return isEn ? `${Math.floor(ago / 60)} min ago`      : `há ${Math.floor(ago / 60)} min`;
    if (ago < 86400)  return isEn ? `${Math.floor(ago / 3600)}h ago`       : `há ${Math.floor(ago / 3600)}h`;
    if (ago < 604800) return isEn ? `${Math.floor(ago / 86400)} days ago`  : `há ${Math.floor(ago / 86400)} dias`;
    const d = new Date(dateStr);
    const mPt = ['jan','fev','mar','abr','mai','jun','jul','ago','set','out','nov','dez'];
    const mEn = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    return isEn
        ? `${d.getDate()} ${mEn[d.getMonth()]}`
        : `${d.getDate()} de ${mPt[d.getMonth()]}`;
}

// ── Tabs ─────────────────────────────────────────────────────────────────────

let _perfilTabsInit = false;

function initTabs() {
    // Registra delegado SEMPRE na primeira chamada, independente da página atual
    if (_perfilTabsInit) return;
    _perfilTabsInit = true;

    document.addEventListener('click', e => {
        // Verifica no momento do clique se está na página de perfil
        if (!document.querySelector('.perfil-page')) return;

        const tab = e.target?.closest('[data-perfil-tabs] [data-tab]');
        if (tab) { activateTab(tab.dataset.tab); return; }

        const goTab = e.target?.closest('[data-go-tab]');
        if (goTab) { activateTab(goTab.dataset.goTab); }
    });
}

function activateTab(target) {
    const tabs   = document.querySelectorAll('.perfil-tab[data-tab]');
    const panels = document.querySelectorAll('.perfil-tab-panel');

    tabs.forEach(t => {
        const isActive = t.dataset.tab === target;
        t.classList.toggle('is-active', isActive);
        t.setAttribute('aria-selected', String(isActive));
    });

    panels.forEach(p => {
        const isActive = p.id === `panel-${target}`;
        p.classList.toggle('is-active', isActive);
    });

    // Scroll para o início das tabs
    document.querySelector('.perfil-tabs')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// ── Follow / Unfollow ─────────────────────────────────────────────────────────

let _perfilFollowInit = false;

function initFollowButton() {
    if (_perfilFollowInit) return;
    _perfilFollowInit = true;

    document.addEventListener('click', async e => {
        const btn = e.target?.closest('[data-profile-follow]');
        if (!btn) return;

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        if (!data.isLoggedIn) return;

        const isFollowing = btn.getAttribute('aria-pressed') === 'true';
        const profileId   = btn.dataset.profileFollow;
        btn.disabled = true;

        try {
            if (isFollowing) {
                await apiDelete(`/users/${profileId}/follow`);
                btn.setAttribute('aria-pressed', 'false');
                btn.classList.remove('perfil-follow-btn--following', 'btn--outline');
                btn.classList.add('btn--primary');
                btn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg><span>${window.vinspeLang === 'en' ? 'Follow' : 'Seguir'}</span>`;
                updateStatCount('seguidores', -1);
            } else {
                await apiPost(`/users/${profileId}/follow`, {});
                btn.setAttribute('aria-pressed', 'true');
                btn.classList.add('perfil-follow-btn--following', 'btn--outline');
                btn.classList.remove('btn--primary');
                btn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg><span>${window.vinspeLang === 'en' ? 'Following' : 'Seguindo'}</span>`;
                updateStatCount('seguidores', +1);
            }
        } catch (err) {
            dispatch('vinspe:toast', { message: err.message ?? (window.vinspeLang === 'en' ? 'Error following.' : 'Erro ao seguir.'), type: 'error' });
        }
        btn.disabled = false;
    });
}

function updateStatCount(label, delta) {
    document.querySelectorAll('.perfil-stat, .perfil-stat--btn').forEach(stat => {
        const span = stat.querySelector('span');
        if (span?.textContent?.toLowerCase().includes(label)) {
            const strong = stat.querySelector('strong');
            if (strong) {
                const current = parseInt(strong.textContent.replace(/\D/g, ''), 10) || 0;
                strong.textContent = Math.max(0, current + delta).toLocaleString('pt-BR');
            }
        }
    });
}

// ── Configurações ─────────────────────────────────────────────────────────────

let _perfilSettingsInit = false;

function initSettings() {
    if (_perfilSettingsInit) return;
    _perfilSettingsInit = true;

    document.addEventListener('submit', async e => {
        const form = e.target?.closest('#perfil-settings-form');
        if (!form) return;
        e.preventDefault();

        const btn      = document.getElementById('settings-save-btn');
        const feedback = document.getElementById('settings-feedback');
        if (btn) { btn.disabled = true; btn.textContent = window.vinspeLang === 'en' ? 'Saving…' : 'Salvando…'; }

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        const fd   = new FormData(form);

        try {
            await apiPost(`/users/${data.profileUserId}/profile`, {
                display_name:    fd.get('display_name') ?? '',
                bio:             fd.get('bio') ?? '',
                social_instagram: fd.get('social_instagram') ?? '',
                social_youtube:  fd.get('social_youtube') ?? '',
                social_twitter:  fd.get('social_twitter') ?? '',
                social_website:  fd.get('social_website') ?? '',
            });

            showSettingsFeedback(feedback, 'success', window.vinspeLang === 'en' ? 'Profile updated successfully!' : 'Perfil atualizado com sucesso!');

            // Atualiza nome e bio no hero sem recarregar
            const newName = String(fd.get('display_name') ?? '').trim();
            const newBio  = String(fd.get('bio') ?? '').trim();
            if (newName) {
                const heroName = document.querySelector('.perfil-hero__name');
                if (heroName) heroName.textContent = newName;
            }
            const heroBio = document.querySelector('.perfil-hero__bio');
            if (heroBio) heroBio.textContent = newBio;
            else if (newBio) {
                const login = document.querySelector('.perfil-hero__login');
                login?.insertAdjacentHTML('afterend', `<p class="perfil-hero__bio">${newBio.replace(/</g,'&lt;')}</p>`);
            }

        } catch (err) {
            const msg = err.status === 403
                ? (window.vinspeLang === 'en' ? 'No permission to edit this profile.' : 'Sem permissão para editar este perfil.')
                : (err.message ?? (window.vinspeLang === 'en' ? 'Error saving. Please try again.' : 'Erro ao salvar. Tente novamente.'));
            showSettingsFeedback(feedback, 'error', msg);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = window.vinspeLang === 'en' ? 'Save changes' : 'Salvar alterações'; }
        }
    });
}

function showSettingsFeedback(el, type, msg) {
    if (!el) return;
    el.hidden = false;
    el.className = `perfil-settings-feedback perfil-settings-feedback--${type}`;
    el.textContent = msg;
    if (type === 'success') setTimeout(() => { el.hidden = true; }, 4000);
}

// ── Alterar senha ────────────────────────────────────────────────

let _perfilPasswordInit = false;

function initPasswordForm() {
    if (_perfilPasswordInit) return;
    _perfilPasswordInit = true;

    // Toggle visibilidade (mostrar/ocultar senha)
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-pwd-toggle]');
        if (!btn) return;
        const inputId = btn.dataset.pwdToggle;
        const input   = document.getElementById(inputId);
        if (!input) return;

        const isText = input.type === 'text';
        input.type = isText ? 'password' : 'text';

        const isNowVisible = !isText; // se era texto, agora é password (escondendo); se era password, agora é text (mostrando)
        btn.setAttribute('aria-label', isNowVisible
            ? (window.vinspeLang === 'en' ? 'Hide password' : 'Ocultar senha')
            : (window.vinspeLang === 'en' ? 'Show password' : 'Mostrar senha'));
        btn.setAttribute('aria-pressed', String(isNowVisible));

        // Suporte ao .eye-icon (perfil) e SVG direto (auth page)
        const icon = btn.querySelector('.eye-icon');
        if (icon) icon.style.opacity = isText ? '0.4' : '1';

        const svg = !icon ? btn.querySelector('svg') : null;
        if (svg) svg.style.opacity = isNowVisible ? '1' : '0.4';
    });

    // Strength meter
    document.addEventListener('input', e => {
        if (e.target?.id !== 'pwd-new') return;
        const val = e.target.value;
        updateStrength(val);
    });

    // Submit do form de senha
    document.addEventListener('submit', async e => {
        const form = e.target?.closest('#perfil-password-form');
        if (!form) return;
        e.preventDefault();

        const fd       = new FormData(form);
        const current  = String(fd.get('current_password') ?? '').trim();
        const newPwd   = String(fd.get('new_password') ?? '').trim();
        const confirm  = String(fd.get('confirm_password') ?? '').trim();
        const feedback = document.getElementById('password-feedback');
        const btn      = document.getElementById('password-save-btn');

        if (!current || !newPwd || !confirm) {
            showSettingsFeedback(feedback, 'error', window.vinspeLang === 'en' ? 'Please fill in all fields.' : 'Preencha todos os campos.');
            return;
        }
        if (newPwd.length < 8) {
            showSettingsFeedback(feedback, 'error', window.vinspeLang === 'en' ? 'New password must be at least 8 characters.' : 'A nova senha deve ter no mínimo 8 caracteres.');
            return;
        }
        if (newPwd !== confirm) {
            showSettingsFeedback(feedback, 'error', window.vinspeLang === 'en' ? 'Passwords do not match.' : 'As senhas não coincidem.');
            document.getElementById('pwd-confirm')?.focus();
            return;
        }

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        if (btn) { btn.disabled = true; btn.textContent = window.vinspeLang === 'en' ? 'Changing…' : 'Alterando…'; }

        try {
            await apiPost(`/users/${data.profileUserId}/password`, {
                current_password: current,
                new_password:     newPwd,
            });
            showSettingsFeedback(feedback, 'success', window.vinspeLang === 'en' ? 'Password changed successfully!' : 'Senha alterada com sucesso!');
            form.reset();
            // Reset strength bar
            const bar = document.getElementById('pwd-strength-bar');
            const label = document.getElementById('pwd-strength-label');
            const container = document.getElementById('pwd-strength');
            if (container) container.hidden = true;
            if (bar) { bar.style.width = '0%'; bar.className = ''; }
            if (label) label.textContent = '';
        } catch (err) {
            const msg = err.message ?? 'Erro ao alterar senha.';
            showSettingsFeedback(feedback, 'error', msg);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = window.vinspeLang === 'en' ? 'Change password' : 'Alterar senha'; }
        }
    });
}

function updateStrength(pwd) {
    const bar       = document.getElementById('pwd-strength-bar');
    const label     = document.getElementById('pwd-strength-label');
    const container = document.getElementById('pwd-strength');
    if (!bar || !label || !container) return;

    if (!pwd) { container.hidden = true; return; }
    container.hidden = false;

    let score = 0;
    if (pwd.length >= 8)  score++;
    if (pwd.length >= 12) score++;
    if (/[A-Z]/.test(pwd) && /[a-z]/.test(pwd)) score++;
    if (/\d/.test(pwd)) score++;
    if (/[^A-Za-z0-9]/.test(pwd)) score++;

    const levels = [
        { pct: '20%', cls: 'pwd-weak',   text: window.vinspeLang === 'en' ? 'Very weak'  : 'Muito fraca',  color: '#ef4444' },
        { pct: '40%', cls: 'pwd-weak',   text: window.vinspeLang === 'en' ? 'Weak'       : 'Fraca',        color: '#ef4444' },
        { pct: '60%', cls: 'pwd-fair',   text: window.vinspeLang === 'en' ? 'Fair'       : 'Razoável',     color: '#f97316' },
        { pct: '80%', cls: 'pwd-good',   text: window.vinspeLang === 'en' ? 'Good'       : 'Boa',          color: '#eab308' },
        { pct: '100%',cls: 'pwd-strong', text: window.vinspeLang === 'en' ? 'Strong'     : 'Forte',        color: '#22c55e' },
    ];

    const level = levels[Math.min(score, 4)];
    bar.style.width      = level.pct;
    bar.style.background = level.color;
    label.textContent    = level.text;
    label.style.color    = level.color;
}

let _perfilUploadInit = false;

function initImageUploads() {
    if (_perfilUploadInit) return;
    _perfilUploadInit = true;

    document.addEventListener('click', e => {
        const avatarBtn = e.target?.closest('[data-perfil-avatar-edit]');
        const bannerBtn = e.target?.closest('[data-perfil-banner-edit]');
        if (!avatarBtn && !bannerBtn) return;

        const type = avatarBtn ? 'avatar' : 'banner';
        triggerUpload(type);
    });
}

/** Máximo aceitável no client (5 MB) — mesmo limite do controller PHP */
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

/** Extrai a mensagem de erro do envelope padrão da API { data, meta, errors } */
function extractApiError(json, fallback) {
    if (!json || typeof json !== 'object') return fallback;
    // envelope: { errors: [{ code, message }] }
    if (Array.isArray(json.errors) && json.errors[0]?.message) {
        return json.errors[0].message;
    }
    // fallback WP legacy: { message }
    if (json.message) return json.message;
    // fallback aninhado: { data: { message } }
    if (json.data?.message) return json.data.message;
    return fallback;
}

/** Mostra/remove indicador de progresso no botão de edição */
function setUploadBusy(type, busy) {
    const selector = type === 'avatar'
        ? '[data-perfil-avatar-edit]'
        : '[data-perfil-banner-edit]';
    const btn = document.querySelector(selector);
    if (!btn) return;
    btn.classList.toggle('is-uploading', busy);
    btn.setAttribute('aria-busy', String(busy));
}

// ── Image Crop Modal ──────────────────────────────────────────────────────────

/**
 * Opens a modal with a draggable/resizable crop area.
 * Returns a Promise<Blob> with the cropped image.
 *
 * @param {File} file - The image file to crop
 * @param {number} aspectRatio - Width/height ratio (1 for avatar, 3 for banner)
 * @param {string} type - 'avatar' or 'banner'
 * @param {boolean} isEn - Language flag
 * @returns {Promise<Blob>}
 */
function openCropModal(file, aspectRatio, type, isEn) {
    return new Promise((resolve, reject) => {
        // Create modal DOM
        const modal = document.createElement('div');
        modal.className = 'crop-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', isEn ? 'Crop image' : 'Recortar imagem');

        modal.innerHTML = `
            <div class="crop-modal__backdrop"></div>
            <div class="crop-modal__panel">
                <div class="crop-modal__header">
                    <h3 class="crop-modal__title">${isEn ? 'Adjust your photo' : 'Ajuste sua foto'}</h3>
                    <button type="button" class="crop-modal__close" aria-label="${isEn ? 'Cancel' : 'Cancelar'}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div class="crop-modal__canvas-wrap">
                    <canvas class="crop-modal__canvas"></canvas>
                    <div class="crop-modal__overlay">
                        <div class="crop-modal__crop-area ${type === 'avatar' ? 'crop-modal__crop-area--circle' : ''}"></div>
                    </div>
                </div>
                <div class="crop-modal__controls">
                    <label class="crop-modal__zoom-label">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                        <input type="range" class="crop-modal__zoom" min="100" max="300" value="100" step="1">
                    </label>
                </div>
                <div class="crop-modal__actions">
                    <button type="button" class="btn btn--outline crop-modal__cancel">${isEn ? 'Cancel' : 'Cancelar'}</button>
                    <button type="button" class="btn btn--primary crop-modal__confirm">${isEn ? 'Apply' : 'Aplicar'}</button>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
        document.body.style.overflow = 'hidden';

        // Load image
        const img = new Image();
        const objectUrl = URL.createObjectURL(file);
        img.src = objectUrl;

        const canvas = modal.querySelector('.crop-modal__canvas');
        const ctx = canvas.getContext('2d');
        const cropArea = modal.querySelector('.crop-modal__crop-area');
        const zoomInput = modal.querySelector('.crop-modal__zoom');

        let imgW = 0, imgH = 0;
        let offsetX = 0, offsetY = 0;
        let scale = 1;
        let dragging = false;
        let dragStartX = 0, dragStartY = 0;
        let startOffsetX = 0, startOffsetY = 0;

        function getCanvasSize() {
            const wrap = modal.querySelector('.crop-modal__canvas-wrap');
            return { w: wrap.clientWidth, h: wrap.clientHeight };
        }

        function getCropRect() {
            const { w: cw, h: ch } = getCanvasSize();
            // Crop area is 80% of the smaller dimension
            let cropW, cropH;
            if (aspectRatio >= 1) {
                cropW = Math.min(cw * 0.85, ch * 0.85 * aspectRatio);
                cropH = cropW / aspectRatio;
            } else {
                cropH = Math.min(ch * 0.85, cw * 0.85 / aspectRatio);
                cropW = cropH * aspectRatio;
            }
            return {
                x: (cw - cropW) / 2,
                y: (ch - cropH) / 2,
                w: cropW,
                h: cropH,
            };
        }

        function draw() {
            const { w: cw, h: ch } = getCanvasSize();
            canvas.width = cw * 2;
            canvas.height = ch * 2;
            canvas.style.width = cw + 'px';
            canvas.style.height = ch + 'px';
            ctx.scale(2, 2);

            // Draw image centered with offset and scale
            const drawW = imgW * scale;
            const drawH = imgH * scale;
            const drawX = (cw - drawW) / 2 + offsetX;
            const drawY = (ch - drawH) / 2 + offsetY;

            ctx.clearRect(0, 0, cw, ch);
            ctx.drawImage(img, drawX, drawY, drawW, drawH);

            // Update crop area position
            const crop = getCropRect();
            cropArea.style.width = crop.w + 'px';
            cropArea.style.height = crop.h + 'px';
            cropArea.style.left = crop.x + 'px';
            cropArea.style.top = crop.y + 'px';
        }

        img.onload = () => {
            imgW = img.naturalWidth;
            imgH = img.naturalHeight;

            const { w: cw, h: ch } = getCanvasSize();
            // Fit image to fill the crop area
            const crop = getCropRect();
            const fitScale = Math.max(crop.w / imgW, crop.h / imgH);
            scale = fitScale;
            zoomInput.min = Math.round(fitScale * 100);
            zoomInput.value = Math.round(fitScale * 100);
            zoomInput.max = Math.round(fitScale * 100 * 3);

            draw();
            URL.revokeObjectURL(objectUrl);
        };

        // Zoom
        zoomInput.addEventListener('input', () => {
            scale = parseInt(zoomInput.value, 10) / 100;
            draw();
        });

        // Drag to pan
        const overlay = modal.querySelector('.crop-modal__overlay');
        overlay.addEventListener('pointerdown', e => {
            dragging = true;
            dragStartX = e.clientX;
            dragStartY = e.clientY;
            startOffsetX = offsetX;
            startOffsetY = offsetY;
            overlay.setPointerCapture(e.pointerId);
            overlay.style.cursor = 'grabbing';
        });

        overlay.addEventListener('pointermove', e => {
            if (!dragging) return;
            offsetX = startOffsetX + (e.clientX - dragStartX);
            offsetY = startOffsetY + (e.clientY - dragStartY);
            draw();
        });

        overlay.addEventListener('pointerup', e => {
            dragging = false;
            overlay.releasePointerCapture(e.pointerId);
            overlay.style.cursor = 'grab';
        });

        // Confirm crop
        const confirmBtn = modal.querySelector('.crop-modal__confirm');
        confirmBtn.addEventListener('click', () => {
            const crop = getCropRect();
            const { w: cw, h: ch } = getCanvasSize();

            // Calculate the source rect on the original image
            const drawW = imgW * scale;
            const drawH = imgH * scale;
            const drawX = (cw - drawW) / 2 + offsetX;
            const drawY = (ch - drawH) / 2 + offsetY;

            // Crop rect in draw coordinates → source image coordinates
            const srcX = (crop.x - drawX) / scale;
            const srcY = (crop.y - drawY) / scale;
            const srcW = crop.w / scale;
            const srcH = crop.h / scale;

            // Output size
            const outW = type === 'avatar' ? 400 : 1200;
            const outH = Math.round(outW / aspectRatio);

            const outCanvas = document.createElement('canvas');
            outCanvas.width = outW;
            outCanvas.height = outH;
            const outCtx = outCanvas.getContext('2d');
            outCtx.drawImage(img, srcX, srcY, srcW, srcH, 0, 0, outW, outH);

            outCanvas.toBlob(blob => {
                cleanup();
                resolve(blob);
            }, 'image/jpeg', 0.92);
        });

        // Cancel
        function cleanup() {
            document.body.removeChild(modal);
            document.body.style.overflow = '';
        }

        modal.querySelector('.crop-modal__close').addEventListener('click', () => { cleanup(); reject(); });
        modal.querySelector('.crop-modal__cancel').addEventListener('click', () => { cleanup(); reject(); });
        modal.querySelector('.crop-modal__backdrop').addEventListener('click', () => { cleanup(); reject(); });

        // Escape key
        const onKey = e => { if (e.key === 'Escape') { document.removeEventListener('keydown', onKey); cleanup(); reject(); } };
        document.addEventListener('keydown', onKey);
    });
}

function triggerUpload(type) {
    const input = document.createElement('input');
    input.type   = 'file';
    input.accept = 'image/jpeg,image/png,image/webp';

    input.addEventListener('change', async () => {
        const file = input.files?.[0];
        if (!file) return;

        const isEn = window.vinspeLang === 'en';

        // ── Validação client-side antes de enviar ─────────────────
        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowed.includes(file.type)) {
            dispatch('vinspe:toast', {
                message: isEn
                    ? 'Invalid format. Use JPEG, PNG or WebP.'
                    : 'Formato inválido. Use JPEG, PNG ou WebP.',
                type: 'error',
            });
            return;
        }

        if (file.size > MAX_UPLOAD_BYTES) {
            dispatch('vinspe:toast', {
                message: isEn
                    ? `Image too large (${(file.size / 1024 / 1024).toFixed(1)} MB). Maximum 5 MB.`
                    : `Imagem muito grande (${(file.size / 1024 / 1024).toFixed(1)} MB). Máximo 5 MB.`,
                type: 'error',
            });
            return;
        }

        // ── Abrir modal de crop ───────────────────────────────────
        const aspectRatio = type === 'avatar' ? 1 : 3; // avatar: 1:1, banner: 3:1
        let croppedBlob;
        try {
            croppedBlob = await openCropModal(file, aspectRatio, type, isEn);
        } catch {
            // Usuário cancelou
            return;
        }

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        if (!data.profileUserId) return;

        const fd = new FormData();
        fd.append('file', croppedBlob, file.name);

        const endpoint = `${data.apiBase}/users/${data.profileUserId}/${type}`;
        const nonce    = data.nonce ?? '';

        // ── Preview imediato (optimistic) ─────────────────────────
        if (type === 'avatar') {
            const avatarEl = document.querySelector('.perfil-hero__avatar, .perfil-hero__avatar--fallback');
            if (avatarEl) {
                const previewUrl = URL.createObjectURL(croppedBlob);
                if (avatarEl.tagName === 'IMG') {
                    avatarEl.src = previewUrl;
                } else {
                    const img = document.createElement('img');
                    img.src       = previewUrl;
                    img.className = 'perfil-hero__avatar';
                    img.width     = 100;
                    img.height    = 100;
                    img.alt       = '';
                    avatarEl.replaceWith(img);
                }
            }
        }

        setUploadBusy(type, true);

        try {
            const res = await fetch(endpoint, {
                method:  'POST',
                headers: { 'X-WP-Nonce': nonce },
                body:    fd,
            });

            const json = await res.json().catch(() => ({}));

            if (!res.ok) {
                // Mapeia códigos conhecidos para mensagens amigáveis
                const code = json?.errors?.[0]?.code ?? '';
                let msg;
                if (res.status === 413 || code === 'payload_too_large') {
                    msg = isEn
                        ? 'Image too large. Please use a photo under 5 MB.'
                        : 'Imagem muito grande. Use uma foto menor que 5 MB.';
                } else if (code === 'invalid_type') {
                    msg = isEn
                        ? 'Invalid format. Use JPEG, PNG or WebP.'
                        : 'Formato inválido. Use JPEG, PNG ou WebP.';
                } else if (code === 'too_large') {
                    msg = isEn
                        ? 'File exceeds the 5 MB limit.'
                        : 'Arquivo excede o limite de 5 MB.';
                } else {
                    msg = extractApiError(json, isEn ? `Upload error (${res.status}).` : `Erro no upload (${res.status}).`);
                }
                throw new Error(msg);
            }

            const url = json?.data?.url ?? '';

            if (type === 'banner' && url) {
                const banner = document.querySelector('.perfil-hero__banner');
                if (banner) {
                    banner.style.backgroundImage    = `linear-gradient(to bottom, rgba(8,7,9,0) 40%, #080709 100%), url(${url})`;
                    banner.style.backgroundSize     = 'cover';
                    banner.style.backgroundPosition = 'center';
                }
            }

            // Atualiza o avatar no header desktop e mobile drawer após upload
            if (type === 'avatar' && url) {
                // Header desktop: botão do avatar no menu
                const headerAvatarImgs = document.querySelectorAll(
                    '.site-header__avatar-btn .user-avatar img, .user-menu-dropdown__avatar-wrap .user-avatar img'
                );
                headerAvatarImgs.forEach(img => { img.src = url; });

                // Mobile drawer
                const drawerAvatar = document.querySelector('.mobile-nav-drawer__avatar');
                if (drawerAvatar instanceof HTMLImageElement) {
                    drawerAvatar.src = url;
                } else if (drawerAvatar) {
                    // Era fallback (div), substitui por img
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = '';
                    img.className = 'mobile-nav-drawer__avatar';
                    img.width = 40;
                    img.height = 40;
                    drawerAvatar.replaceWith(img);
                }
            }

            dispatch('vinspe:toast', {
                message: type === 'avatar'
                    ? (isEn ? 'Photo updated!' : 'Foto atualizada!')
                    : (isEn ? 'Cover updated!' : 'Capa atualizada!'),
                type: 'success',
            });

        } catch (err) {
            dispatch('vinspe:toast', {
                message: err.message ?? (window.vinspeLang === 'en' ? 'Upload error.' : 'Erro ao fazer upload.'),
                type: 'error',
            });
        } finally {
            setUploadBusy(type, false);
        }
    });

    input.click();
}

// ── Recados do perfil ────────────────────────────────────────────

let _perfilRecadosInit = false;

function initRecados() {
    if (_perfilRecadosInit) return;
    _perfilRecadosInit = true;

    // Char counter no input
    document.addEventListener('input', e => {
        if (e.target?.id !== 'recado-content') return;
        const len     = e.target.value.length;
        const counter = document.getElementById('recado-char-count');
        if (!counter) return;
        if (len > 0) {
            counter.textContent = `${len} / 280`;
            counter.classList.toggle('is-near', len >= 240 && len < 280);
            counter.classList.toggle('is-max',  len >= 280);
        } else {
            counter.textContent = '';
        }
    });

    // Submit recado
    document.addEventListener('submit', async e => {
        const form = e.target?.closest('#recado-form');
        if (!form) return;
        e.preventDefault();

        const textarea = document.getElementById('recado-content');
        const feedback = document.getElementById('recado-feedback');
        const btn      = document.getElementById('recado-submit-btn');
        const content  = textarea?.value?.trim() ?? '';

        if (!content) {
            showRecadoFeedback(feedback, 'error', window.vinspeLang === 'en' ? 'Write something before sending.' : 'Escreva algo antes de enviar.');
            return;
        }
        if (content.length > 280) {
            showRecadoFeedback(feedback, 'error', window.vinspeLang === 'en' ? 'Maximum 280 characters.' : 'Máximo de 280 caracteres.');
            return;
        }

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        if (btn) { btn.disabled = true; btn.textContent = window.vinspeLang === 'en' ? 'Sending…' : 'Enviando…'; }

        try {
            const res = await apiPost(`/users/${data.profileUserId}/comments`, { content });
            prependRecado(res.data, data);
            textarea.value = '';
            const counter = document.getElementById('recado-char-count');
            if (counter) { counter.textContent = ''; counter.className = 'perfil-recados__char-count'; }

            // Remove o estado vazio (usa remove, não hidden — o CSS não depende de hidden)
            document.getElementById('recados-empty')?.remove();

            // Atualiza badge no título
            updateRecadoCount(+1);

            showRecadoFeedback(feedback, 'success', window.vinspeLang === 'en' ? 'Message sent!' : 'Recado enviado!');
            setTimeout(() => { if (feedback) feedback.hidden = true; }, 3000);

        } catch (err) {
            showRecadoFeedback(feedback, 'error', err.message ?? 'Erro ao enviar recado.');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = window.vinspeLang === 'en' ? 'Send' : 'Enviar'; }
        }
    });

    // Deletar recado
    document.addEventListener('click', async e => {
        const btn = e.target?.closest('[data-delete-recado]');
        if (!btn) return;

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        const cid  = btn.dataset.deleteRecado;
        const card = btn.closest('[data-recado-id]');
        if (!card) return;

        card.classList.add('is-deleting');

        try {
            await apiDelete(`/users/${data.profileUserId}/comments/${cid}`);
            card.remove();

            // Atualiza badge
            updateRecadoCount(-1);

            // Se ficou vazio, insere estado vazio completo
            const list = document.getElementById('recados-list');
            if (list && !list.querySelector('[data-recado-id]')) {
                list.insertAdjacentHTML('beforeend', `
                    <div class="perfil-recados__empty" id="recados-empty">
                        <div class="perfil-recados__empty-icon" aria-hidden="true">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        </div>
                        <div>
                            <strong>${window.vinspeLang === 'en' ? 'No messages yet' : 'Nenhum recado ainda'}</strong>
                            <p>${window.vinspeLang === 'en' ? 'Be the first to leave a message.' : 'Seja o primeiro a deixar um recado.'}</p>
                        </div>
                    </div>
                `);
            }

            dispatch('vinspe:toast', { message: window.vinspeLang === 'en' ? 'Message removed.' : 'Recado removido.', type: 'info' });
        } catch (err) {
            card.classList.remove('is-deleting');
            dispatch('vinspe:toast', { message: err.message ?? (window.vinspeLang === 'en' ? 'Error removing.' : 'Erro ao remover.'), type: 'error' });
        }
    });

    // Load more
    document.addEventListener('click', async e => {
        const btn = e.target?.closest('#recados-load-more');
        if (!btn) return;

        const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
        const page = parseInt(btn.dataset.page ?? '2', 10);
        btn.disabled = true;
        btn.textContent = 'Carregando…';

        try {
            const res   = await apiGet(`/users/${data.profileUserId}/comments`, { page, per_page: 10 });
            const items = Array.isArray(res.data) ? res.data : [];

            items.forEach(c => {
                btn.insertAdjacentHTML('beforebegin', buildRecadoHtml(c, data));
            });

            const loaded = (page - 1) * 10 + items.length;
            if (loaded >= (res.meta?.total ?? 0)) {
                btn.remove();
            } else {
                btn.dataset.page = String(page + 1);
                btn.disabled = false;
                btn.textContent = window.vinspeLang === 'en' ? 'Load more messages' : 'Ver mais recados';
            }
        } catch {
            btn.disabled = false;
            btn.textContent = 'Ver mais recados';
        }
    });
}

function updateRecadoCount(delta) {
    const badge = document.querySelector('.perfil-recados__count');
    const title = document.querySelector('.perfil-recados__title');
    if (!title) return;

    // Lê o count atual do badge ou do jsData
    const data = JSON.parse(document.getElementById('perfil-data')?.textContent ?? '{}');
    let current = badge
        ? parseInt(badge.textContent ?? '0', 10)
        : (data.commentCount ?? 0);

    current = Math.max(0, current + delta);

    if (badge) {
        if (current > 0) {
            badge.textContent = String(current);
        } else {
            badge.remove();
        }
    } else if (current > 0) {
        // Cria o badge se não existia
        title.insertAdjacentHTML('beforeend',
            `<span class="perfil-recados__count">${current}</span>`
        );
    }

    // Atualiza no jsData para próximas chamadas
    if (data.commentCount !== undefined) {
        data.commentCount = current;
        const el = document.getElementById('perfil-data');
        if (el) el.textContent = JSON.stringify(data);
    }
}

function prependRecado(c, data) {
    const list = document.getElementById('recados-list');
    if (!list) return;
    list.insertAdjacentHTML('afterbegin', buildRecadoHtml(c, data));
}

function buildRecadoHtml(c, data) {
    const initial = esc((c.author_name ?? '?').charAt(0).toUpperCase());
    const avatar  = c.author_avatar_url
        ? `<img src="${esc(c.author_avatar_url)}" alt="${esc(c.author_name ?? '')}" width="40" height="40" class="perfil-recado__avatar" loading="lazy">`
        : `<div class="perfil-recado__avatar perfil-recado__avatar--fallback">${initial}</div>`;

    const profileUrl = c.author_slug ? `/perfil/${esc(c.author_slug)}` : '#';
    const canDel = data.isOwnProfile || (data.isLoggedIn && Number(c.author_id) === Number(data.currentUserId));

    const delBtn = canDel ? `
        <button type="button" class="perfil-recado__delete" data-delete-recado="${esc(String(c.id))}" aria-label="${window.vinspeLang === 'en' ? 'Delete message' : 'Deletar recado'}">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
        </button>` : '';

    return `
<div class="perfil-recado is-new" data-recado-id="${esc(String(c.id))}">
    <a href="${esc(profileUrl)}" class="perfil-recado__avatar-link">${avatar}</a>
    <div class="perfil-recado__body">
        <div class="perfil-recado__meta">
            <a href="${esc(profileUrl)}" class="perfil-recado__author">${esc(c.author_name ?? '')}</a>
            <span class="perfil-recado__meta-sep" aria-hidden="true">·</span>
            <time class="perfil-recado__time" datetime="${esc(c.created_at ?? '')}">${timeAgo(c.created_at ?? '')}</time>
            ${delBtn}
        </div>
        <div class="perfil-recado__bubble">
            <p class="perfil-recado__content">${esc(c.content ?? '')}</p>
        </div>
    </div>
</div>`;
}

function showRecadoFeedback(el, type, msg) {
    if (!el) return;
    el.hidden = false;
    el.className = `perfil-recados__feedback perfil-recados__feedback--${type}`;
    el.textContent = msg;
}
//
// IMPORTANTE: os listeners delegados precisam ser registrados UMA VEZ no
// bootstrap() global, independente da página atual. Por isso chamamos as
// funções init* SEMPRE, e cada função verifica a página no momento do evento.

export function init() {
    initTabs();
    initFollowButton();
    initSettings();
    initPasswordForm();
    initImageUploads();
    initRecados();
}

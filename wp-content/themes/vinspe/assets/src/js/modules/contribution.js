/**
 * Vinspe — Contribution Page Module (/contribuir)
 *
 * Handles:
 * - Mode selector (new vs fix)
 * - Tab navigation within each mode
 * - Searchable select dropdowns for artist/director/entity search
 * - Form submission via REST API (POST /mvp/v1/contributions)
 * - Character counters
 * - Fix form: entity type change → updates search options
 * - Rejection reason tooltip toggle
 */
import { apiPost } from '../utils/api.js';
import { dispatch } from '../router.js';

// ── Helpers ───────────────────────────────────────────────────────────────────

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Mode selector ─────────────────────────────────────────────────────────────

function initModeSelector() {
    document.addEventListener('click', e => {
        if (!document.querySelector('.contribuir-page')) return;
        const btn = e.target?.closest('[data-contribuir-mode-selector] [data-mode]');
        if (!btn) return;

        const selector = btn.closest('[data-contribuir-mode-selector]');
        const mode = btn.dataset.mode;

        selector.querySelectorAll('[data-mode]').forEach(b => {
            b.classList.toggle('is-active', b === btn);
            b.setAttribute('aria-pressed', String(b === btn));
        });

        // Usa somente classes — não mexe no atributo hidden para evitar conflito com CSS
        document.querySelectorAll('[data-mode-panel]').forEach(panel => {
            const isActive = panel.dataset.modePanel === mode;
            panel.classList.toggle('is-active', isActive);
        });
    });
}

// ── Tab navigation ────────────────────────────────────────────────────────────

function initTabs() {
    document.addEventListener('click', e => {
        if (!document.querySelector('.contribuir-page')) return;
        const tab = e.target?.closest('[data-contribuir-tabs] [data-tab]');
        if (!tab) return;

        const target    = tab.dataset.tab;
        const tablist   = tab.closest('[data-contribuir-tabs]');
        const modePanel = tab.closest('[data-mode-panel]');
        if (!modePanel) return;

        // Atualiza botões das tabs
        tablist.querySelectorAll('[data-tab]').forEach(t => {
            const isActive = t === tab;
            t.classList.toggle('is-active', isActive);
            t.setAttribute('aria-selected', String(isActive));
        });

        // Usa somente classes — não mexe no atributo hidden
        modePanel.querySelectorAll('[data-tab-panel]').forEach(panel => {
            const shouldShow = panel.dataset.tabPanel === `new-${target}`
                            || panel.dataset.tabPanel === `fix-${target}`;
            panel.classList.toggle('is-active', shouldShow);
        });
    });

    document.addEventListener('keydown', e => {
        if (!document.querySelector('.contribuir-page')) return;
        const tablist = e.target?.closest('[data-contribuir-tabs]');
        if (!tablist) return;
        const tabs = [...tablist.querySelectorAll('[data-tab]')];
        const idx  = tabs.indexOf(e.target);
        if (idx < 0) return;
        let next = -1;
        if (e.key === 'ArrowRight') next = (idx + 1) % tabs.length;
        if (e.key === 'ArrowLeft')  next = (idx - 1 + tabs.length) % tabs.length;
        if (next >= 0) { e.preventDefault(); tabs[next].focus(); tabs[next].click(); }
    });
}

// ── Searchable select ─────────────────────────────────────────────────────────

function initSearchableSelects() {
    document.querySelectorAll('[data-searchable-select]').forEach(wrap => {
        const input    = wrap.querySelector('[data-search-input]');
        const list     = wrap.querySelector('[data-options-list]');
        const hidden   = wrap.querySelector('[data-hidden-value]');
        if (!input || !list || !hidden) return;

        let allOptions = [...list.querySelectorAll('[role="option"]')].map(li => ({
            value: li.dataset.value ?? '',
            label: li.dataset.label ?? li.textContent?.trim() ?? '',
            el: li,
        }));

        function renderOptions(query = '') {
            const q = query.toLowerCase();
            const filtered = allOptions.filter(o => !q || o.label.toLowerCase().includes(q));
            allOptions.forEach(o => { o.el.hidden = !filtered.includes(o); });
            list.hidden = filtered.length === 0;
        }

        input.addEventListener('input', e => {
            hidden.value = '';
            renderOptions(e.target.value);
            input.setAttribute('aria-expanded', 'true');
        });

        input.addEventListener('focus', () => {
            renderOptions(input.value);
            input.setAttribute('aria-expanded', 'true');
        });

        list.addEventListener('click', e => {
            const opt = e.target?.closest('[role="option"]');
            if (!opt) return;
            hidden.value = opt.dataset.value ?? '';
            input.value  = opt.dataset.label ?? opt.textContent?.trim() ?? '';
            input.setAttribute('aria-expanded', 'false');
            list.hidden = true;
            // Fire change for validation
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        document.addEventListener('click', e => {
            if (!wrap.contains(e.target)) {
                input.setAttribute('aria-expanded', 'false');
                list.hidden = true;
            }
        });
    });
}

// ── "Não listado" — mostra campo de texto livre ───────────────────────────────

function initNewEntryFields() {
    document.addEventListener('change', e => {
        if (!document.querySelector('.contribuir-page')) return;
        const select = e.target?.closest('select[data-new-entry-trigger]');
        if (!select) return;

        const targetId = select.dataset.newEntryTrigger;
        const input = document.getElementById(targetId);
        if (!input) return;

        if (select.value === '__new__') {
            input.hidden = false;
            input.required = true;
            input.focus();
        } else {
            input.hidden = true;
            input.required = false;
            input.value = '';
        }
    });
}

// ── Fix form: entity type change ──────────────────────────────────────────────

function initFixEntityType() {
    const typeSelect = document.getElementById('fix-entity-type');
    if (!typeSelect) return;

    typeSelect.addEventListener('change', () => {
        const type = typeSelect.value;
        // Show/hide per-type search selects
        document.querySelectorAll('[data-fix-search]').forEach(el => {
            el.hidden = el.dataset.fixSearch !== type;
            // Clear value when hidden
            const sel = el.querySelector('select');
            if (sel && el.hidden) sel.value = '';
        });
    });

    // Init: trigger once to set correct initial state
    typeSelect.dispatchEvent(new Event('change'));
}

// ── Character counters ────────────────────────────────────────────────────────

function initCharCounters() {
    document.querySelectorAll('[data-char-count]').forEach(counter => {
        const max    = parseInt(counter.dataset.max ?? '0', 10);
        const target = counter.previousElementSibling; // textarea sibling
        if (!target) return;

        const update = () => {
            const len = target.value?.length ?? 0;
            counter.textContent = `${len} / ${max}`;
            counter.classList.toggle('is-near-limit', len >= max * 0.9);
            counter.classList.toggle('is-at-limit', len >= max);
        };

        target.addEventListener('input', update);
        update();
    });
}

// ── Form submission ───────────────────────────────────────────────────────────

async function handleFormSubmit(e) {
    e.preventDefault();
    const form     = e.currentTarget;
    const feedback = form.querySelector('[data-form-feedback]');
    const submitBtn = form.querySelector('[data-submit-btn]');

    const objectType = form.dataset.objectType
        ?? form.querySelector('[name="object_type"]')?.value
        ?? (form.querySelector('[data-fix-type]')?.value ?? '');
    const mode       = form.dataset.contributionMode ?? 'new';

    // Collect payload from named inputs (excluding nonce, object_type, contribution_mode, object_id)
    const skipNames = new Set(['_wpnonce', '_wp_http_referer', 'object_type', 'contribution_mode', 'object_id']);
    const payload = {};
    new FormData(form).forEach((val, key) => {
        if (!skipNames.has(key) && String(val).trim()) {
            payload[key] = String(val).trim();
        }
    });

    // Validation
    if (!objectType) {
        showFeedback(feedback, 'error', 'Selecione um tipo de entidade.');
        return;
    }

    if (mode === 'new') {
        const titleField = form.querySelector('[data-field="title_pt_br"], [data-field="name"]');
        if (titleField && !titleField.value.trim()) {
            titleField.focus();
            showFeedback(feedback, 'error', 'O nome/título é obrigatório.');
            return;
        }
    }

    if (mode === 'fix') {
        const notesField = form.querySelector('[data-field="fix_notes"]');
        if (notesField && !notesField.value.trim()) {
            notesField.focus();
            showFeedback(feedback, 'error', 'Descreva o que precisa ser corrigido.');
            return;
        }
    }

    // Get object_id for fix mode
    let objectId = null;
    if (mode === 'fix') {
        // Find the visible search select for the active entity type
        const typeSelect = form.querySelector('[data-fix-type]');
        const type = typeSelect?.value ?? '';
        // Look for the visible select (not hidden)
        const visibleSearch = form.querySelector(`[data-fix-search="${type}"]:not([hidden]) select`);
        const val = visibleSearch?.value;
        objectId = val ? parseInt(val, 10) : null;
        if (!objectId) {
            showFeedback(feedback, 'error', 'Selecione a entidade que deseja corrigir.');
            return;
        }
    }

    if (submitBtn) { submitBtn.disabled = true; submitBtn.setAttribute('aria-busy', 'true'); }

    try {
        await apiPost('/contributions', {
            object_type: objectType,
            object_id:   objectId,
            payload,
        });

        showFeedback(feedback, 'success', 'Contribuição enviada! Nossa equipe irá revisá-la em breve. Obrigado! 🎉');
        form.reset();

        // Reset char counters
        form.querySelectorAll('[data-char-count]').forEach(c => {
            const max = c.dataset.max ?? 0;
            c.textContent = `0 / ${max}`;
        });

        // Reload history after a moment
        setTimeout(() => window.location.reload(), 2500);

    } catch (err) {
        const msg = err.status === 401
            ? 'Você precisa estar logado para enviar contribuições.'
            : (err.message ?? 'Erro ao enviar contribuição. Tente novamente.');
        showFeedback(feedback, 'error', msg);
    } finally {
        if (submitBtn) { submitBtn.disabled = false; submitBtn.removeAttribute('aria-busy'); }
    }
}

function showFeedback(el, type, message) {
    if (!el) { dispatch('vinspe:toast', { message, type }); return; }
    el.hidden    = false;
    el.className = `contribuir-form__feedback contribuir-form__feedback--${type}`;
    el.textContent = message;
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    if (type === 'success') setTimeout(() => { el.hidden = true; }, 6000);
}

// ── Rejection reason toggles ──────────────────────────────────────────────────

function initRejectionToggles() {
    document.addEventListener('click', e => {
        const btn = e.target?.closest('[data-rejection-toggle]');
        if (!btn) return;
        const reason = btn.nextElementSibling;
        if (!reason) return;
        const isExpanded = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', String(!isExpanded));
        reason.hidden = isExpanded;
    });
}

// ── Init ─────────────────────────────────────────────────────────────────────

// Flag para garantir que os delegados no document sejam registrados só uma vez
let _contribuirInitialized = false;

export function init() {
    // Registra os listeners delegados apenas uma vez (persistem após SPA swap)
    if (!_contribuirInitialized) {
        _contribuirInitialized = true;
        initModeSelector();
        initTabs();
        initRejectionToggles();
        initNewEntryFields();
    }

    // Abaixo: coisas que precisam rodar a cada navegação (encontram elementos no DOM atual)
    if (!document.querySelector('.contribuir-page')) return;

    initSearchableSelects();
    initFixEntityType();
    initCharCounters();

    // Attach submit handlers to all contribution forms
    document.querySelectorAll('[data-contribuir-form]').forEach(form => {
        // Evitar duplicação: checar se já tem listener
        if (form.dataset.submitBound) return;
        form.dataset.submitBound = '1';
        form.addEventListener('submit', handleFormSubmit);
    });
}

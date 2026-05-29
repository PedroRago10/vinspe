import { getNonce, refreshNonce } from './nonce.js';

const BASE_URL = window.vinspeCfg?.restUrl ?? '/wp-json/mvp/v1';

/** Códigos de erro do WP que indicam nonce/sessão inválidos */
const NONCE_ERROR_CODES = new Set([
    'rest_cookie_invalid_nonce',
    'rest_forbidden',
    'rest_not_logged_in',
]);

export async function apiFetch(endpoint, options = {}, _retry = false) {
    const { params, ...fetchOptions } = options;
    let url = BASE_URL.replace(/\/$/, '') + '/' + endpoint.replace(/^\//, '');

    if (params && Object.keys(params).length > 0) {
        url += '?' + new URLSearchParams(
            Object.fromEntries(Object.entries(params).map(([key, value]) => [key, String(value)]))
        ).toString();
    }

    const headers = new Headers(fetchOptions.headers ?? {});
    headers.set('Accept', 'application/json');

    if (!(fetchOptions.body instanceof FormData)) {
        headers.set('Content-Type', 'application/json');
    }

    const nonce = getNonce();
    if (nonce !== '') {
        headers.set('X-WP-Nonce', nonce);
    }

    const response = await fetch(url, {
        credentials: 'same-origin',
        ...fetchOptions,
        headers,
    });

    // ── Atualiza nonce se o WP enviou um novo na resposta ────────────────────
    const freshNonce = response.headers.get('X-WP-Nonce');
    if (freshNonce) {
        if (window.vinspeCfg) window.vinspeCfg.nonce = freshNonce;
    }

    const body = await parseJson(response, url);

    if (!response.ok) {
        const errorCode = body?.errors?.[0]?.code ?? body?.code ?? '';

        // ── Nonce expirado ou sessão encerrada: tenta renovar e repetir ──────
        if (!_retry && (response.status === 401 || response.status === 403) && NONCE_ERROR_CODES.has(errorCode)) {
            const renewed = await refreshNonce();
            if (renewed) {
                return apiFetch(endpoint, options, true);
            }
            // Não conseguiu renovar — sessão encerrada, informa o usuário
            _dispatchSessionExpired();
        }

        const message = body?.errors?.[0]?.message ?? body?.message ?? `HTTP ${response.status}`;
        const error = new Error(message);
        error.status = response.status;
        error.body = body;
        error.code = errorCode;
        throw error;
    }

    return {
        data: body.data ?? body,
        meta: body.meta ?? {},
        errors: body.errors ?? [],
    };
}

/** Despacha um evento global quando a sessão expirou definitivamente */
function _dispatchSessionExpired() {
    if (window._vinspeSessionExpiredShown) return;
    window._vinspeSessionExpiredShown = true;
    document.dispatchEvent(new CustomEvent('vinspe:session:expired'));
}

export function apiGet(endpoint, params = {}, signal) {
    return apiFetch(endpoint, { method: 'GET', params, signal });
}

export function apiPost(endpoint, body = {}, signal) {
    return apiFetch(endpoint, { method: 'POST', body: JSON.stringify(body), signal });
}

export function apiPut(endpoint, body = {}, signal) {
    return apiFetch(endpoint, { method: 'PUT', body: JSON.stringify(body), signal });
}

export function apiDelete(endpoint, signal) {
    return apiFetch(endpoint, { method: 'DELETE', signal });
}

async function parseJson(response, url) {
    const contentType = response.headers.get('content-type') ?? '';
    // Se não for JSON, não tenta parsear — retorna objeto de erro genérico
    if (!contentType.includes('application/json')) {
        if (!response.ok) {
            return { errors: [{ message: `Erro ${response.status}. Tente novamente.`, code: `http_${response.status}` }] };
        }
        return {};
    }
    try {
        return await response.json();
    } catch {
        throw new Error(`Erro de comunicação com o servidor. Tente novamente.`);
    }
}

import { getNonce } from './nonce.js';

const BASE_URL = window.vinspeCfg?.restUrl ?? '/wp-json/mvp/v1';

export async function apiFetch(endpoint, options = {}) {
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

    const body = await parseJson(response, url);

    if (!response.ok) {
        const message = body?.errors?.[0]?.message ?? body?.message ?? `HTTP ${response.status}`;
        const error = new Error(message);
        error.status = response.status;
        error.body = body;
        throw error;
    }

    return {
        data: body.data ?? body,
        meta: body.meta ?? {},
        errors: body.errors ?? [],
    };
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
    try {
        return await response.json();
    } catch {
        throw new Error(`[API] Non-JSON response from ${url} (${response.status})`);
    }
}

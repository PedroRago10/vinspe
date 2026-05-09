/**
 * Vinspe — REST API fetch wrapper
 *
 * Thin wrapper around the Fetch API that:
 *   - Prepends the WP REST API base URL.
 *   - Injects the WP nonce for authenticated requests.
 *   - Handles JSON parsing and error normalisation.
 *   - Supports AbortController for cancellable requests.
 *
 * Requirement 12.2 — CSRF protection via WP nonces.
 * Requirement 9.1  — REST API under /wp-json/mvp/v1/.
 */

/** @type {string} Base URL injected by wp_localize_script. */
const BASE_URL = window.vinspeCfg?.restUrl ?? '/wp-json/mvp/v1';

/** @type {string} WP nonce injected by wp_localize_script. */
const NONCE = window.vinspeCfg?.nonce ?? '';

/**
 * @typedef {Object} ApiResponse
 * @property {*}      data    Response payload.
 * @property {object} meta    Pagination / extra metadata.
 * @property {Array}  errors  Error objects (empty on success).
 */

/**
 * Perform a REST API request.
 *
 * @param {string} endpoint   Path relative to BASE_URL (e.g. '/music-videos').
 * @param {RequestInit & { params?: Record<string, string|number> }} [options]
 * @returns {Promise<ApiResponse>}
 * @throws {Error} On HTTP errors or network failures.
 */
export async function apiFetch(endpoint, options = {}) {
    const { params, ...fetchOptions } = options;

    let url = BASE_URL.replace(/\/$/, '') + '/' + endpoint.replace(/^\//, '');

    if (params && Object.keys(params).length > 0) {
        const qs = new URLSearchParams(
            Object.fromEntries(
                Object.entries(params).map(([k, v]) => [k, String(v)])
            )
        );
        url += '?' + qs.toString();
    }

    const headers = new Headers(fetchOptions.headers ?? {});
    headers.set('Content-Type', 'application/json');
    headers.set('Accept', 'application/json');

    if (NONCE) {
        headers.set('X-WP-Nonce', NONCE);
    }

    const response = await fetch(url, {
        ...fetchOptions,
        headers,
    });

    let body;
    try {
        body = await response.json();
    } catch {
        throw new Error(`[API] Non-JSON response from ${url} (${response.status})`);
    }

    if (!response.ok) {
        const message = body?.errors?.[0]?.message ?? body?.message ?? `HTTP ${response.status}`;
        const error = new Error(message);
        /** @type {any} */ (error).status = response.status;
        /** @type {any} */ (error).body   = body;
        throw error;
    }

    return {
        data:   body.data   ?? body,
        meta:   body.meta   ?? {},
        errors: body.errors ?? [],
    };
}

/**
 * GET helper.
 *
 * @param {string} endpoint
 * @param {Record<string, string|number>} [params]
 * @param {AbortSignal} [signal]
 * @returns {Promise<ApiResponse>}
 */
export function apiGet(endpoint, params = {}, signal) {
    return apiFetch(endpoint, { method: 'GET', params, signal });
}

/**
 * POST helper.
 *
 * @param {string} endpoint
 * @param {object} body
 * @param {AbortSignal} [signal]
 * @returns {Promise<ApiResponse>}
 */
export function apiPost(endpoint, body = {}, signal) {
    return apiFetch(endpoint, {
        method: 'POST',
        body:   JSON.stringify(body),
        signal,
    });
}

/**
 * PUT helper.
 *
 * @param {string} endpoint
 * @param {object} body
 * @param {AbortSignal} [signal]
 * @returns {Promise<ApiResponse>}
 */
export function apiPut(endpoint, body = {}, signal) {
    return apiFetch(endpoint, {
        method: 'PUT',
        body:   JSON.stringify(body),
        signal,
    });
}

/**
 * DELETE helper.
 *
 * @param {string} endpoint
 * @param {AbortSignal} [signal]
 * @returns {Promise<ApiResponse>}
 */
export function apiDelete(endpoint, signal) {
    return apiFetch(endpoint, { method: 'DELETE', signal });
}

export function getNonce() {
    return window.vinspeCfg?.nonce ?? '';
}

export function hasNonce() {
    return getNonce() !== '';
}

/**
 * Tenta renovar o nonce buscando um endpoint público do WP REST que
 * devolve X-WP-Nonce atualizado. Retorna true se o nonce foi renovado.
 */
export async function refreshNonce() {
    try {
        const base = (window.vinspeCfg?.restUrl ?? '/wp-json/mvp/v1')
            .replace(/\/mvp\/v1\/?$/, '');
        // O endpoint raiz do WP REST sempre responde e inclui X-WP-Nonce
        const res = await fetch(`${base}/`, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        const fresh = res.headers.get('X-WP-Nonce');
        if (fresh && window.vinspeCfg) {
            window.vinspeCfg.nonce = fresh;
            return true;
        }
        // Fallback: tenta o endpoint de usuário atual
        const res2 = await fetch(`${base}/wp/v2/users/me`, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        const fresh2 = res2.headers.get('X-WP-Nonce');
        if (fresh2 && window.vinspeCfg) {
            window.vinspeCfg.nonce = fresh2;
            return true;
        }
    } catch {
        // sem rede — ignora
    }
    return false;
}

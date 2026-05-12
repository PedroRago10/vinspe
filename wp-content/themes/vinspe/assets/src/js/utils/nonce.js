export function getNonce() {
    return window.vinspeCfg?.nonce ?? '';
}

export function hasNonce() {
    return getNonce() !== '';
}

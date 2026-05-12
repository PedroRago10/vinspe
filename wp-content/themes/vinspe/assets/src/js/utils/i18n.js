export function t(key, fallback = '') {
    return window.vinspei18n?.[key] ?? fallback;
}

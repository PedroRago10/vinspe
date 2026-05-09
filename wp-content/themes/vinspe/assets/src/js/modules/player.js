/**
 * Vinspe — Player module
 *
 * Manages embedded video iframes (YouTube / Vimeo):
 *   - Lazy-loads iframes only when the user clicks the poster image.
 *   - Provides keyboard-accessible play trigger.
 *   - Announces playback state to screen readers.
 *
 * Requirement 7.5  — Responsive embed URLs for YouTube and Vimeo.
 * Requirement 14.6 — Keyboard accessible, ARIA labels.
 */

/**
 * Build a responsive embed URL.
 *
 * @param {'youtube'|'vimeo'} provider
 * @param {string} externalId
 * @returns {string}
 */
function buildEmbedUrl(provider, externalId) {
    if (provider === 'youtube') {
        return `https://www.youtube-nocookie.com/embed/${encodeURIComponent(externalId)}?autoplay=1&rel=0`;
    }
    if (provider === 'vimeo') {
        return `https://player.vimeo.com/video/${encodeURIComponent(externalId)}?autoplay=1`;
    }
    return '';
}

/**
 * Replace a poster image with the actual iframe.
 *
 * @param {HTMLElement} wrapper
 */
function activateEmbed(wrapper) {
    const provider   = /** @type {'youtube'|'vimeo'} */ (wrapper.dataset.provider ?? 'youtube');
    const externalId = wrapper.dataset.externalId ?? '';
    const title      = wrapper.dataset.title ?? 'Video';

    const url = buildEmbedUrl(provider, externalId);
    if (!url) return;

    const iframe = document.createElement('iframe');
    iframe.src              = url;
    iframe.title            = title;
    iframe.allow            = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
    iframe.allowFullscreen  = true;
    iframe.className        = 'embed-responsive__iframe';
    iframe.setAttribute('loading', 'lazy');

    // Announce to screen readers.
    const announcer = document.createElement('span');
    announcer.className = 'sr-only';
    announcer.setAttribute('aria-live', 'polite');
    announcer.textContent = window.vinspei18n?.videoPlaying ?? 'Reproduzindo vídeo…';

    wrapper.innerHTML = '';
    wrapper.appendChild(iframe);
    wrapper.appendChild(announcer);
    wrapper.classList.add('is-playing');

    iframe.focus();
}

/**
 * Initialise lazy embed wrappers.
 *
 * Looks for `.embed-lazy` elements with `data-provider` and `data-external-id`.
 */
export function init() {
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;
        const wrapper = e.target.closest('.embed-lazy');
        if (wrapper instanceof HTMLElement) {
            activateEmbed(wrapper);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        if (!(e.target instanceof Element)) return;
        const wrapper = e.target.closest('.embed-lazy');
        if (wrapper instanceof HTMLElement) {
            e.preventDefault();
            activateEmbed(wrapper);
        }
    });

    // Re-init after SPA navigation.
    document.addEventListener('vinspe:navigate:end', () => {
        // Nothing to re-init — event delegation handles new elements.
    });
}

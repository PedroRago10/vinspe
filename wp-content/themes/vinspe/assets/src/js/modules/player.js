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
 * Mount the hero player iframe after the custom facade is clicked.
 *
 * @param {HTMLElement} player
 */
function activateHeroPlayer(player) {
    if (player.classList.contains('review-studio-player--playing')) return;

    const url = player.dataset.embedSrc ?? '';
    if (!url) return;

    const iframe = document.createElement('iframe');
    iframe.src = url;
    iframe.title = player.dataset.embedTitle ?? 'Videoclipe em destaque';
    iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
    iframe.allowFullscreen = true;
    iframe.className = 'review-studio-player__iframe';
    iframe.setAttribute('loading', 'eager');

    const announcer = document.createElement('span');
    announcer.className = 'sr-only';
    announcer.setAttribute('aria-live', 'polite');
    announcer.textContent = window.vinspei18n?.videoPlaying ?? 'Reproduzindo video...';

    player.classList.add('review-studio-player--is-loading');
    player.appendChild(iframe);
    player.appendChild(announcer);

    iframe.addEventListener('load', () => {
        player.classList.remove('review-studio-player--is-loading');
        player.classList.add('review-studio-player--playing');
    }, { once: true });

    window.setTimeout(() => {
        player.classList.remove('review-studio-player--is-loading');
        player.classList.add('review-studio-player--playing');
    }, 1200);
}

/**
 * Activate the mv-page detail player facade.
 *
 * @param {HTMLElement} player  .mv-hero__player element
 */
function activateMvPlayer(player) {
    if (player.classList.contains('mv-hero__player--playing')) return;

    const src = player.dataset.embedSrc ?? '';
    if (!src) return;

    const iframe = /** @type {HTMLIFrameElement|null} */ (player.querySelector('.mv-hero__iframe'));
    if (!iframe) return;

    // Autoplay via URL param
    const sep = src.includes('?') ? '&' : '?';
    iframe.src = src + sep + 'autoplay=1';
    iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
    iframe.allowFullscreen = true;

    player.classList.add('mv-hero__player--playing');

    const announcer = document.createElement('span');
    announcer.className = 'sr-only';
    announcer.setAttribute('aria-live', 'polite');
    announcer.textContent = window.vinspei18n?.videoPlaying ?? 'Reproduzindo vídeo...';
    player.appendChild(announcer);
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
            return;
        }

        const heroTrigger = e.target.closest('[data-hero-play], [data-hero-player]');
        if (heroTrigger instanceof HTMLElement) {
            const player = heroTrigger.closest('[data-hero-player]');
            if (player instanceof HTMLElement) {
                activateHeroPlayer(player);
            }
        }

        // mv-page detail player facade — clique no botão de play OU no player inteiro
        const mvPlayBtn = e.target.closest('.mv-hero__play-btn');
        const mvPlayerFacade = e.target.closest('.mv-hero__player--facade');
        if (mvPlayBtn || mvPlayerFacade) {
            // Nunca deixa o clique propagar para o heroTrigger
            e.stopPropagation();
            const player = /** @type {HTMLElement|null} */ (
                (mvPlayBtn ?? mvPlayerFacade)?.closest('.mv-hero__player')
            );
            if (player instanceof HTMLElement) {
                activateMvPlayer(player);
            }
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        if (!(e.target instanceof Element)) return;
        const wrapper = e.target.closest('.embed-lazy');
        if (wrapper instanceof HTMLElement) {
            e.preventDefault();
            activateEmbed(wrapper);
            return;
        }

        const heroTrigger = e.target.closest('[data-hero-play]');
        if (heroTrigger instanceof HTMLElement) {
            const player = heroTrigger.closest('[data-hero-player]');
            if (player instanceof HTMLElement) {
                e.preventDefault();
                activateHeroPlayer(player);
            }
        }
    });

    // Re-init after SPA navigation.
    document.addEventListener('vinspe:navigate:end', () => {
        // Nothing to re-init — event delegation handles new elements.
    });
}

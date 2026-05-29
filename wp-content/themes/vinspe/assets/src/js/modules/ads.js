/**
 * Vinspe — Ads module
 *
 * - Display ads: IntersectionObserver impression tracking
 * - Pre-roll ads: video overlay before music video plays
 * - Click tracking
 * - session_id via localStorage
 */
import { apiPost, apiGet } from '../utils/api.js';

// ── Session ID ────────────────────────────────────────────────────────────────

function getSessionId() {
    let sid = localStorage.getItem('vinspe_sid');
    if (!sid) {
        sid = Array.from(crypto.getRandomValues(new Uint8Array(16)))
            .map(b => b.toString(16).padStart(2, '0'))
            .join('');
        localStorage.setItem('vinspe_sid', sid);
    }
    return sid;
}

// ── Impression tracking ───────────────────────────────────────────────────────

const impressionsSent = new Set();

async function trackImpression(creativeId) {
    if (impressionsSent.has(creativeId)) return;
    impressionsSent.add(creativeId);

    try {
        await apiPost('/ads/impression', {
            creative_id: parseInt(creativeId, 10),
            session_id:  getSessionId(),
            page_url:    window.location.href,
        });
    } catch {
        // silent
    }
}

async function trackClick(creativeId, destinationUrl) {
    try {
        await apiPost('/ads/click', {
            creative_id:     parseInt(creativeId, 10),
            session_id:      getSessionId(),
            destination_url: destinationUrl,
        });
    } catch {
        // silent
    }
}

// ── Display ads: IntersectionObserver ─────────────────────────────────────────

function observeImpressions() {
    const slots = document.querySelectorAll('.ad-slot:not(.ad-slot--empty)');
    if (!slots.length) return;

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            const creativeId = entry.target instanceof HTMLElement ? entry.target.dataset.creativeId : '';
            if (!creativeId) return;
            trackImpression(creativeId);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.5 });

    slots.forEach((slot) => observer.observe(slot));
}

// ── Pre-roll engine ───────────────────────────────────────────────────────────

let prerollActive  = false;
let prerollOverlay = null;

/**
 * Fetch the next pre-roll ad from the API.
 * Returns null if no ad is available.
 */
async function fetchPreRoll() {
    try {
        const res = await apiGet('/ads/next', { position: 'pre_roll' });
        return res.data ?? null;
    } catch {
        return null;
    }
}

/**
 * Build and inject the pre-roll overlay into the player wrapper.
 *
 * @param {HTMLElement} playerWrap  The element wrapping the video player.
 * @param {object}      ad          Creative data from the API.
 * @param {function}    onDone      Callback when ad finishes or is skipped.
 */
function mountPreRoll(playerWrap, ad, onDone) {
    if (prerollActive) { onDone(); return; }
    prerollActive = true;

    const skipAfter = Math.max(0, parseInt(ad.skip_after_seconds ?? 5, 10));
    const destUrl   = ad.destination_url ?? '#';
    const videoUrl  = ad.video_url ?? '';
    const thumbUrl  = ad.content ?? '';

    // Build overlay HTML
    const overlay = document.createElement('div');
    overlay.className   = 'vinspe-preroll';
    overlay.dataset.creativeId = String(ad.id);
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-label', 'Anúncio');
    overlay.innerHTML = buildPreRollHTML(videoUrl, thumbUrl, destUrl, skipAfter);

    // Insert into player wrap
    playerWrap.style.position = 'relative';
    playerWrap.appendChild(overlay);
    prerollOverlay = overlay;

    // Track impression
    trackImpression(String(ad.id));

    // Activate YouTube facade → load iframe with autoplay
    const ytFacade = overlay.querySelector('.vinspe-preroll__yt-facade');
    const ytIframe = overlay.querySelector('.vinspe-preroll__iframe');
    if (ytFacade && ytIframe) {
        const ytId = ytFacade.dataset.ytId;
        // Load iframe immediately (user already clicked play)
        ytIframe.src = `https://www.youtube-nocookie.com/embed/${ytId}?autoplay=1&mute=0&controls=0&rel=0&modestbranding=1&iv_load_policy=3`;
        ytIframe.style.display = '';
        ytFacade.style.display = 'none';
    }

    // Start countdown
    const skipBtn     = overlay.querySelector('.vinspe-preroll__skip');
    const timerEl     = overlay.querySelector('.vinspe-preroll__timer');
    const progressBar = overlay.querySelector('.vinspe-preroll__progress-fill');
    const video       = overlay.querySelector('.vinspe-preroll__video');
    const duration    = 15; // max seconds (fallback if video has no duration)

    let elapsed     = 0;
    let canSkip     = skipAfter === 0;
    let totalDur    = 0;

    // Get actual video duration when available
    if (video) {
        video.addEventListener('loadedmetadata', () => {
            totalDur = video.duration || duration;
        });
        video.addEventListener('ended', () => {
            dismissPreRoll(overlay, onDone);
        });
        video.play().catch(() => {
            // Autoplay blocked — show play button overlay
            overlay.querySelector('.vinspe-preroll__play-fallback')?.removeAttribute('hidden');
        });
    }

    if (skipAfter > 0) {
        let remaining = skipAfter;
        if (timerEl) timerEl.textContent = String(remaining);

        const interval = setInterval(() => {
            elapsed++;
            remaining = Math.max(0, skipAfter - elapsed);
            if (timerEl) timerEl.textContent = String(remaining);

            // Progress bar
            const dur = (video && video.duration) ? video.duration : (skipAfter + 5);
            const pct = Math.min(100, (elapsed / dur) * 100);
            if (progressBar) progressBar.style.width = pct + '%';

            if (elapsed >= skipAfter && !canSkip) {
                canSkip = true;
                if (skipBtn) {
                    skipBtn.removeAttribute('disabled');
                    skipBtn.classList.add('is-active');
                    const isEn = (window.vinspeLang ?? 'pt') === 'en';
                    skipBtn.innerHTML = `<span>${isEn ? 'Skip ad' : 'Pular anúncio'}</span><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4l12 8-12 8V4z"/><rect x="18" y="4" width="2" height="16"/></svg>`;
                }
            }
        }, 1000);

        overlay.dataset.intervalId = String(setInterval(() => {}, 0)); // dummy
        overlay.addEventListener('vinspe:preroll:clear', () => clearInterval(interval));
    } else {
        // No skip — dismiss after video ends (handled above)
        if (skipBtn) skipBtn.style.display = 'none';
        if (timerEl) timerEl.style.display = 'none';
    }

    // Skip button click
    if (skipBtn) {
        skipBtn.addEventListener('click', () => {
            if (!canSkip) return;
            dismissPreRoll(overlay, onDone);
        });
    }

    // Click on ad → open destination + track
    overlay.addEventListener('click', (e) => {
        const btn  = e.target.closest('.vinspe-preroll__skip');
        const play = e.target.closest('.vinspe-preroll__play-fallback');
        if (btn || play) return; // handled separately

        const link = e.target.closest('a');
        if (link) {
            trackClick(String(ad.id), link.href);
            return;
        }

        if (destUrl && destUrl !== '#') {
            trackClick(String(ad.id), destUrl);
            window.open(destUrl, '_blank', 'noopener,noreferrer');
        }
    });

    // Play fallback button
    const playFallback = overlay.querySelector('.vinspe-preroll__play-fallback');
    if (playFallback && video) {
        playFallback.addEventListener('click', () => {
            video.play().catch(() => {});
            playFallback.setAttribute('hidden', '');
        });
    }
}

function buildPreRollHTML(videoUrl, thumbUrl, destUrl, skipAfter) {
    const isEn = (window.vinspeLang ?? 'pt') === 'en';
    const adLabel     = isEn ? 'Ad' : 'Anúncio';
    const skipLabel   = isEn ? 'Skip ad in ' : 'Pular em ';
    const visitLabel  = isEn ? 'Visit advertiser' : 'Visitar anunciante';

    let mediaHTML = '';
    if (videoUrl) {
        const ytMatch = videoUrl.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([A-Za-z0-9_-]{11})/);
        const vmMatch = videoUrl.match(/vimeo\.com\/(\d+)/);
        if (ytMatch) {
            const ytId = ytMatch[1];
            // Defer autoplay: start with thumbnail, load iframe on mount
            const poster = thumbUrl || `https://img.youtube.com/vi/${ytId}/hqdefault.jpg`;
            mediaHTML = `
                <div class="vinspe-preroll__yt-facade" data-yt-id="${ytId}" style="position:absolute;inset:0;cursor:pointer;">
                    <img src="${poster}" alt="" style="width:100%;height:100%;object-fit:cover;" loading="eager">
                    <div style="position:absolute;inset:0;background:rgba(0,0,0,0.3)"></div>
                </div>
                <iframe class="vinspe-preroll__iframe" src="" allow="autoplay; encrypted-media" allowfullscreen title="Anúncio" style="display:none"></iframe>
            `;
        } else if (vmMatch) {
            const vmId = vmMatch[1];
            mediaHTML = `<iframe class="vinspe-preroll__iframe" src="https://player.vimeo.com/video/${vmId}?autoplay=1&title=0&byline=0&portrait=0" allow="autoplay" allowfullscreen title="Anúncio"></iframe>`;
        } else {
            const poster = thumbUrl ? `poster="${thumbUrl}"` : '';
            mediaHTML = `
                <video class="vinspe-preroll__video" src="${videoUrl}" ${poster} autoplay playsinline preload="auto"></video>
                <button class="vinspe-preroll__play-fallback" hidden aria-label="Reproduzir anúncio">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="white"><path d="M8 5v14l11-7z"/></svg>
                </button>
            `;
        }
    } else if (thumbUrl) {
        mediaHTML = `<a href="${destUrl}" target="_blank" rel="noopener noreferrer sponsored" style="position:absolute;inset:0;display:block">
            <img class="vinspe-preroll__image" src="${thumbUrl}" alt="Anúncio" style="width:100%;height:100%;object-fit:cover;">
        </a>`;
    }

    const skipHTML = skipAfter > 0
        ? `<button class="vinspe-preroll__skip" disabled aria-label="${skipLabel}${skipAfter}">
               <span class="vinspe-preroll__skip-text">${skipLabel}<strong class="vinspe-preroll__timer">${skipAfter}</strong></span>
           </button>`
        : `<div class="vinspe-preroll__unskippable">${isEn ? 'Unskippable ad' : 'Anúncio sem pulo'}</div>`;

    return `
        <div class="vinspe-preroll__inner">
            <div class="vinspe-preroll__media-wrap">${mediaHTML}</div>
            <div class="vinspe-preroll__progress"><div class="vinspe-preroll__progress-fill"></div></div>
            <div class="vinspe-preroll__controls">
                <span class="vinspe-preroll__label">${adLabel}</span>
                ${destUrl && destUrl !== '#' ? `<a class="vinspe-preroll__visit" href="${destUrl}" target="_blank" rel="noopener noreferrer sponsored">${visitLabel} ›</a>` : ''}
                ${skipHTML}
            </div>
        </div>
    `;
}

function dismissPreRoll(overlay, onDone) {
    if (!overlay) return;
    overlay.dispatchEvent(new Event('vinspe:preroll:clear'));
    overlay.classList.add('is-leaving');

    // Pause any video
    const video = overlay.querySelector('video');
    if (video) { video.pause(); video.src = ''; }

    // Pause iframe by removing src
    const iframe = overlay.querySelector('iframe');
    if (iframe) iframe.src = '';

    setTimeout(() => {
        overlay.remove();
        prerollOverlay = null;
        prerollActive  = false;
        if (typeof onDone === 'function') onDone();
    }, 300);
}

/**
 * Intercept the play button click on the music video detail page.
 * Fetch a pre-roll ad; if available, show it before loading the video.
 */
function initPreRoll() {
    // Only on music video detail pages that have a facade player
    if (!document.querySelector('.mv-hero__player--facade[data-embed-src]')) return;

    let intercepted = false;

    const handler = async (e) => {
        if (prerollActive || intercepted) return;

        // Only intercept the specific play button or facade click
        const playBtn = e.target.closest('.mv-hero__play-btn');
        const facade  = e.target.closest('.mv-hero__player--facade');

        if (!playBtn && !facade) return;

        const player = (playBtn ?? facade).closest('.mv-hero__player[data-embed-src]');
        if (!player) return;

        // Don't intercept if already playing
        if (player.classList.contains('mv-hero__player--playing')) return;

        intercepted = true;
        e.stopImmediatePropagation();
        e.preventDefault();

        // Fetch ad — with timeout so page doesn't hang
        let ad = null;
        try {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 3000);
            ad = await fetchPreRoll();
            clearTimeout(timeout);
        } catch {
            ad = null;
        }

        if (!ad || !ad.id || !ad.video_url) {
            // No ad — let player handle it normally
            intercepted = false;
            // Re-trigger on the player directly
            player.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
            return;
        }

        // Mount pre-roll overlay
        const playerWrap = player.parentElement ?? player;
        mountPreRoll(playerWrap, ad, () => {
            intercepted = false;
            // After ad — trigger actual video play
            player.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        });
    };

    // Capture phase — runs before player.js (which uses bubble phase)
    document.addEventListener('click', handler, true);
}

// ── Click tracking ────────────────────────────────────────────────────────────

function initClickTracking() {
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const link = event.target.closest('[data-ad-click]');
        if (link instanceof HTMLAnchorElement) {
            const slot = link.closest('.ad-slot');
            const creativeId = slot instanceof HTMLElement ? slot.dataset.creativeId ?? '' : '';
            if (creativeId !== '') {
                trackClick(creativeId, link.href);
            }
        }

        // Dismiss mobile sticky
        const dismiss = event.target.closest('.ad-slot--mobile_sticky .ad-slot__dismiss');
        if (dismiss) {
            const slot = dismiss.closest('.ad-slot');
            if (slot instanceof HTMLElement) {
                slot.hidden = true;
                slot.setAttribute('aria-hidden', 'true');
            }
        }
    });
}

// ── Init ─────────────────────────────────────────────────────────────────────

export function init() {
    observeImpressions();
    initClickTracking();
    initPreRoll();

    document.addEventListener('vinspe:navigate:end', () => {
        impressionsSent.clear();
        prerollActive = false;
        observeImpressions();
        initPreRoll();
    });
}

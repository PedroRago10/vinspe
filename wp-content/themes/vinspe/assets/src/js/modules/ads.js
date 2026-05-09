/**
 * Vinspe — Ads module
 *
 * Handles:
 *   - Impression tracking (IntersectionObserver — fires once per creative per page view).
 *   - Click tracking via delegated event listener.
 *   - Mobile sticky ad dismiss button.
 *
 * Requirement 8.5 — Register impressions in mv_ad_impressions.
 * Requirement 8.6 — Register clicks in mv_ad_clicks.
 * Requirement 8.10 — Empty slot must not break layout.
 */

import { apiPost } from '../utils/api.js';

/** @type {Set<string>} Track which creatives have already been counted this page view. */
const impressionsSent = new Set();

/**
 * Send an impression event for a creative.
 *
 * @param {string} creativeId
 */
async function trackImpression(creativeId) {
    if (impressionsSent.has(creativeId)) return;
    impressionsSent.add(creativeId);

    try {
        await apiPost('/ads/impression', {
            creative_id: parseInt(creativeId, 10),
            page_url:    window.location.href,
        });
    } catch (err) {
        // Non-critical — silently fail.
        console.debug('[Ads] Impression tracking failed:', err);
    }
}

/**
 * Send a click event for a creative.
 *
 * @param {string} creativeId
 * @param {string} destinationUrl
 */
async function trackClick(creativeId, destinationUrl) {
    try {
        await apiPost('/ads/click', {
            creative_id:     parseInt(creativeId, 10),
            destination_url: destinationUrl,
        });
    } catch (err) {
        console.debug('[Ads] Click tracking failed:', err);
    }
}

/**
 * Observe ad slots and fire impressions when they enter the viewport.
 */
function observeImpressions() {
    const slots = document.querySelectorAll('.ad-slot:not(.ad-slot--empty)');
    if (!slots.length) return;

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                const creativeId = /** @type {HTMLElement} */ (entry.target).dataset.creativeId;
                if (creativeId) {
                    trackImpression(creativeId);
                    observer.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.5 }
    );

    slots.forEach((slot) => observer.observe(slot));
}

/**
 * Initialise the ads module.
 */
export function init() {
    observeImpressions();

    // Click tracking (delegated).
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;
        const link = e.target.closest('[data-ad-click]');
        if (!(link instanceof HTMLAnchorElement)) return;

        const slot = link.closest('.ad-slot');
        if (!(slot instanceof HTMLElement)) return;

        const creativeId = slot.dataset.creativeId ?? '';
        const dest       = link.href ?? '';
        if (creativeId) {
            trackClick(creativeId, dest);
        }
    });

    // Mobile sticky dismiss.
    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;
        const dismissBtn = e.target.closest('.ad-slot--mobile_sticky .ad-slot__dismiss');
        if (dismissBtn) {
            const slot = dismissBtn.closest('.ad-slot');
            if (slot instanceof HTMLElement) {
                slot.hidden = true;
                slot.setAttribute('aria-hidden', 'true');
            }
        }
    });

    // Re-observe after SPA navigation.
    document.addEventListener('vinspe:navigate:end', () => {
        impressionsSent.clear();
        observeImpressions();
    });
}

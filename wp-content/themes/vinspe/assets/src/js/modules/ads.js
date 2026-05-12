import { apiPost } from '../utils/api.js';

const impressionsSent = new Set();

async function trackImpression(creativeId) {
    if (impressionsSent.has(creativeId)) return;
    impressionsSent.add(creativeId);

    try {
        await apiPost('/ads/impression', {
            creative_id: parseInt(creativeId, 10),
            page_url: window.location.href,
        });
    } catch {
        return;
    }
}

async function trackClick(creativeId, destinationUrl) {
    try {
        await apiPost('/ads/click', {
            creative_id: parseInt(creativeId, 10),
            destination_url: destinationUrl,
        });
    } catch {
        return;
    }
}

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

export function init() {
    observeImpressions();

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

        const dismiss = event.target.closest('.ad-slot--mobile_sticky .ad-slot__dismiss');
        if (dismiss) {
            const slot = dismiss.closest('.ad-slot');
            if (slot instanceof HTMLElement) {
                slot.hidden = true;
                slot.setAttribute('aria-hidden', 'true');
            }
        }
    });

    document.addEventListener('vinspe:navigate:end', () => {
        impressionsSent.clear();
        observeImpressions();
    });
}

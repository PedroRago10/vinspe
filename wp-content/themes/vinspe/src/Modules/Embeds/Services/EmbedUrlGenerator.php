<?php

declare(strict_types=1);

namespace Vinspe\Modules\Embeds\Services;

/**
 * Generates embed URLs and responsive iframe HTML for YouTube and Vimeo.
 *
 * No external plugins or libraries are used — only standard iframe embed
 * patterns documented by each provider.
 *
 * Requirements:
 *   7.5 — Generate responsive embed URLs for YouTube and Vimeo without
 *          depending on external plugins.
 *   11.5 — Use loading="lazy" for images/iframes in listings.
 */
final class EmbedUrlGenerator
{
    /**
     * Generate the embed URL for a given provider and external ID.
     *
     * YouTube URL format:
     *   https://www.youtube.com/embed/{externalId}?rel=0&modestbranding=1
     *
     * Vimeo URL format:
     *   https://player.vimeo.com/video/{externalId}
     *
     * Requirement 7.5 — Standard iframe embed patterns, no external plugins.
     *
     * @param string $provider   'youtube' or 'vimeo' (case-insensitive).
     * @param string $externalId Provider-specific video identifier.
     *
     * @return string The embed URL, or an empty string for unknown providers.
     */
    public function generateEmbedUrl(string $provider, string $externalId): string
    {
        $safeId = rawurlencode($externalId);

        return match (strtolower($provider)) {
            'youtube' => "https://www.youtube.com/embed/{$safeId}?rel=0&modestbranding=1",
            'vimeo'   => "https://player.vimeo.com/video/{$safeId}",
            default   => '',
        };
    }

    /**
     * Generate a responsive iframe HTML snippet for the given provider and ID.
     *
     * The iframe is wrapped in a <div class="embed-container"> with
     * aspect-ratio: 16/9 applied inline so it works without any external CSS.
     * The iframe itself uses loading="lazy" for deferred loading and includes
     * the appropriate allow attributes for each provider.
     *
     * Requirement 7.5 — Responsive embed without external plugins.
     * Requirement 11.5 — loading="lazy" for performance.
     * Requirement 14.6 — Accessible: title attribute for screen readers.
     *
     * @param string $provider   'youtube' or 'vimeo' (case-insensitive).
     * @param string $externalId Provider-specific video identifier.
     * @param string $title      Human-readable title used as the iframe title
     *                           attribute for accessibility.
     *
     * @return string HTML string, or empty string for unknown providers.
     */
    public function generateIframeHtml(
        string $provider,
        string $externalId,
        string $title = '',
    ): string {
        $embedUrl = $this->generateEmbedUrl($provider, $externalId);

        if ($embedUrl === '') {
            return '';
        }

        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl   = htmlspecialchars($embedUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $allow = match (strtolower($provider)) {
            'youtube' => 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share',
            'vimeo'   => 'autoplay; fullscreen; picture-in-picture',
            default   => '',
        };

        return <<<HTML
<div class="embed-container" style="position:relative;width:100%;aspect-ratio:16/9;overflow:hidden;">
    <iframe
        src="{$safeUrl}"
        title="{$safeTitle}"
        loading="lazy"
        allow="{$allow}"
        allowfullscreen
        style="position:absolute;top:0;left:0;width:100%;height:100%;border:0;"
    ></iframe>
</div>
HTML;
    }
}

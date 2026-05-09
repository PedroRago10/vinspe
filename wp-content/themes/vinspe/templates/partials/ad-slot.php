<?php

declare(strict_types=1);

/**
 * Partial template: Advertisement slot.
 *
 * Expected variables:
 *   @var string $position  Ad_Position enum value (e.g. 'home_top', 'sidebar').
 *   @var object|null $creative  AdCreativeDTO or null when no ad is available.
 *
 * Requirement 8.10 — Empty slot must not break layout.
 * Requirement 14.1 — Mobile-first layout.
 */

if (!isset($position)) {
    return;
}

// If no creative is available, render an invisible placeholder to preserve layout.
if (empty($creative)) : ?>
    <div
        class="ad-slot ad-slot--<?php echo esc_attr($position); ?> ad-slot--empty"
        aria-hidden="true"
        data-ad-position="<?php echo esc_attr($position); ?>"
    ></div>
    <?php return;
endif;

$creativeId  = (int) ($creative->id ?? 0);
$type        = (string) ($creative->creative_type ?? 'image');
$content     = (string) ($creative->content ?? '');
$destUrl     = esc_url((string) ($creative->destination_url ?? ''));
$campaignId  = (int) ($creative->campaign_id ?? 0);
?>
<aside
    class="ad-slot ad-slot--<?php echo esc_attr($position); ?>"
    data-ad-position="<?php echo esc_attr($position); ?>"
    data-creative-id="<?php echo esc_attr((string) $creativeId); ?>"
    aria-label="<?php esc_attr_e('Publicidade', 'vinspe'); ?>"
>
    <span class="ad-slot__label" aria-hidden="true"><?php esc_html_e('Publicidade', 'vinspe'); ?></span>

    <?php if ($type === 'image' && $content !== '') : ?>
        <a
            href="<?php echo $destUrl; ?>"
            class="ad-slot__link"
            target="_blank"
            rel="noopener noreferrer sponsored"
            data-ad-click
            aria-label="<?php esc_attr_e('Abrir anúncio em nova aba', 'vinspe'); ?>"
        >
            <img
                src="<?php echo esc_url($content); ?>"
                alt="<?php esc_attr_e('Anúncio', 'vinspe'); ?>"
                loading="lazy"
                decoding="async"
                class="ad-slot__image"
            />
        </a>
    <?php elseif ($type === 'html' && $content !== '') : ?>
        <div class="ad-slot__html">
            <?php
            // HTML ads are stored as sanitized HTML by the admin.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo wp_kses($content, wp_kses_allowed_html('post'));
            ?>
        </div>
    <?php endif; ?>
</aside>

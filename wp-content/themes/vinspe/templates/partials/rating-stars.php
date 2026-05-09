<?php

declare(strict_types=1);

/**
 * Partial template: Rating stars display.
 *
 * Expected variables:
 *   @var float  $rating   Numeric rating 0.0–10.0.
 *   @var string $size     'sm' | 'md' | 'lg' (default: 'md').
 *   @var bool   $showNum  Whether to show the numeric value (default: true).
 *
 * Requirement 14.6 — ARIA labels for screen readers.
 */

if (!isset($rating)) {
    return;
}

$rating  = max(0.0, min(10.0, (float) $rating));
$size    = in_array($size ?? 'md', ['sm', 'md', 'lg'], true) ? ($size ?? 'md') : 'md';
$showNum = $showNum ?? true;

// Convert 0–10 scale to 0–5 stars (half-star precision).
$stars     = $rating / 2;
$fullStars = (int) floor($stars);
$halfStar  = ($stars - $fullStars) >= 0.5;
$emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);

$ariaLabel = sprintf(
    /* translators: %s: rating value */
    __('Avaliação: %s de 10', 'vinspe'),
    number_format($rating, 1)
);
?>
<span
    class="rating-stars rating-stars--<?php echo esc_attr($size); ?>"
    role="img"
    aria-label="<?php echo esc_attr($ariaLabel); ?>"
>
    <?php for ($i = 0; $i < $fullStars; $i++) : ?>
        <svg class="rating-stars__star rating-stars__star--full" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor">
            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
        </svg>
    <?php endfor; ?>

    <?php if ($halfStar) : ?>
        <svg class="rating-stars__star rating-stars__star--half" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
            <defs>
                <linearGradient id="half-grad-<?php echo esc_attr(uniqid()); ?>">
                    <stop offset="50%" stop-color="currentColor"/>
                    <stop offset="50%" stop-color="var(--star-color-empty)"/>
                </linearGradient>
            </defs>
            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" fill="url(#half-grad-<?php echo esc_attr(uniqid()); ?>)"/>
        </svg>
    <?php endif; ?>

    <?php for ($i = 0; $i < $emptyStars; $i++) : ?>
        <svg class="rating-stars__star rating-stars__star--empty" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
        </svg>
    <?php endfor; ?>

    <?php if ($showNum) : ?>
        <span class="rating-stars__value" aria-hidden="true">
            <?php echo esc_html(number_format($rating, 1)); ?>
        </span>
    <?php endif; ?>
</span>

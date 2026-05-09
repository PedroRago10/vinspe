<?php

declare(strict_types=1);

/**
 * Partial template: Review card.
 *
 * Expected variables:
 *   @var object $review  Review DTO / stdClass.
 *
 * Requirement 14.6 — ARIA labels and live regions.
 */

if (!isset($review)) {
    return;
}

$reviewId    = (int) ($review->id ?? 0);
$userId      = (int) ($review->user_id ?? 0);
$rating      = isset($review->rating) ? (float) $review->rating : null;
$reviewText  = wp_kses_post((string) ($review->review_text ?? ''));
$createdAt   = esc_html((string) ($review->created_at ?? ''));
$likeCount   = (int) ($review->like_count ?? 0);
$authorName  = esc_html((string) ($review->author_name ?? __('Usuário', 'vinspe')));
$authorSlug  = esc_attr((string) ($review->author_slug ?? ''));
$authorAvatar = get_avatar($userId, 40, '', '', ['class' => 'review-card__avatar']);

$dateFormatted = $createdAt ? date_i18n(get_option('date_format'), strtotime($createdAt)) : '';
?>
<article
    class="review-card"
    id="review-<?php echo esc_attr((string) $reviewId); ?>"
    aria-label="<?php echo esc_attr(sprintf(__('Review de %s', 'vinspe'), $authorName)); ?>"
>
    <header class="review-card__header">
        <a
            href="<?php echo esc_url(home_url('/perfil/' . $authorSlug)); ?>"
            class="review-card__author-link"
            aria-label="<?php echo esc_attr(sprintf(__('Ver perfil de %s', 'vinspe'), $authorName)); ?>"
        >
            <?php echo $authorAvatar; ?>
            <span class="review-card__author-name"><?php echo $authorName; ?></span>
        </a>

        <?php if ($rating !== null) : ?>
            <div class="review-card__rating">
                <?php
                include __DIR__ . '/rating-stars.php';
                // Pass $rating and $size to the partial.
                $size    = 'sm';
                $showNum = true;
                include __DIR__ . '/rating-stars.php';
                ?>
            </div>
        <?php endif; ?>

        <?php if ($dateFormatted !== '') : ?>
            <time class="review-card__date" datetime="<?php echo esc_attr($createdAt); ?>">
                <?php echo esc_html($dateFormatted); ?>
            </time>
        <?php endif; ?>
    </header>

    <?php if ($reviewText !== '') : ?>
        <div class="review-card__body">
            <p class="review-card__text"><?php echo $reviewText; ?></p>
        </div>
    <?php endif; ?>

    <footer class="review-card__footer">
        <button
            type="button"
            class="btn-like review-card__like"
            data-object-type="review"
            data-object-id="<?php echo esc_attr((string) $reviewId); ?>"
            aria-label="<?php echo esc_attr(sprintf(__('Curtir review de %s (%d curtidas)', 'vinspe'), $authorName, $likeCount)); ?>"
            aria-pressed="false"
        >
            <svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
            <span class="review-card__like-count" aria-live="polite" aria-atomic="true">
                <?php echo esc_html((string) $likeCount); ?>
            </span>
        </button>
    </footer>
</article>

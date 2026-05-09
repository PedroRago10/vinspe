<?php

declare(strict_types=1);

/**
 * Partial template: Music Video listing card.
 *
 * Expected variables (passed via set_query_var / extract):
 *   @var object $mv  Row from mv_music_videos (stdClass).
 *
 * Requirement 11.5 — Lazy-load listing images to defer off-screen requests.
 * Requirement 11.6 — Thumbnail URLs reference Vite-hashed assets when local.
 */

if (!isset($mv)) {
    return;
}

$thumbnailUrl = esc_url((string) ($mv->thumbnail_url ?? ''));
$title        = esc_html((string) ($mv->title ?? ''));
$slug         = esc_attr((string) ($mv->slug ?? ''));
$avgRating    = isset($mv->avg_rating) ? number_format((float) $mv->avg_rating, 1) : '—';
$releaseYear  = isset($mv->release_year) ? (int) $mv->release_year : null;
?>
<article class="mv-card" data-slug="<?php echo $slug; ?>">
    <?php if ($thumbnailUrl !== '') : ?>
        <a href="<?php echo esc_url(home_url('/videoclipe/' . $slug)); ?>" class="mv-card__thumb-link">
            <img
                src="<?php echo $thumbnailUrl; ?>"
                alt="<?php echo $title; ?>"
                loading="lazy"
                decoding="async"
                width="320"
                height="180"
                class="mv-card__thumb"
            />
        </a>
    <?php endif; ?>

    <div class="mv-card__body">
        <h3 class="mv-card__title">
            <a href="<?php echo esc_url(home_url('/videoclipe/' . $slug)); ?>">
                <?php echo $title; ?>
            </a>
        </h3>

        <?php if ($releaseYear !== null) : ?>
            <span class="mv-card__year"><?php echo esc_html((string) $releaseYear); ?></span>
        <?php endif; ?>

        <span class="mv-card__rating" aria-label="<?php esc_attr_e('Avaliação média', 'vinspe'); ?>">
            <?php echo esc_html($avgRating); ?>
        </span>
    </div>
</article>

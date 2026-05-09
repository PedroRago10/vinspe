<?php

declare(strict_types=1);

/**
 * Partial template: Artist listing card.
 *
 * Expected variables:
 *   @var object $artist  Row / DTO with artist data.
 *
 * Requirement 11.5 — Lazy-load images.
 * Requirement 14.7 — WebP with JPEG/PNG fallback via <picture>.
 */

if (!isset($artist)) {
    return;
}

$name        = esc_html((string) ($artist->name ?? ''));
$slug        = esc_attr((string) ($artist->slug ?? ''));
$thumbWebp   = esc_url((string) ($artist->thumb_webp ?? ''));
$thumbFallback = esc_url((string) ($artist->thumb_url ?? ''));
$reviewCount = isset($artist->review_count) ? (int) $artist->review_count : 0;
$artistUrl   = esc_url(home_url('/artista/' . $slug));
?>
<article class="artist-card" aria-label="<?php echo esc_attr(sprintf(__('Artista: %s', 'vinspe'), $name)); ?>">

    <a href="<?php echo $artistUrl; ?>" class="artist-card__thumb-link" tabindex="-1" aria-hidden="true">
        <picture class="artist-card__picture">
            <?php if ($thumbWebp !== '') : ?>
                <source srcset="<?php echo $thumbWebp; ?>" type="image/webp" />
            <?php endif; ?>
            <img
                src="<?php echo $thumbFallback !== '' ? $thumbFallback : esc_url(get_template_directory_uri() . '/assets/dist/images/artist-placeholder.jpg'); ?>"
                alt=""
                loading="lazy"
                decoding="async"
                width="200"
                height="200"
                class="artist-card__thumb"
            />
        </picture>
    </a>

    <div class="artist-card__body">
        <h3 class="artist-card__name">
            <a href="<?php echo $artistUrl; ?>" class="artist-card__name-link" data-spa-link>
                <?php echo $name; ?>
            </a>
        </h3>

        <?php if ($reviewCount > 0) : ?>
            <span class="artist-card__meta">
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %d: number of reviews */
                        _n('%d avaliação', '%d avaliações', $reviewCount, 'vinspe'),
                        $reviewCount
                    )
                );
                ?>
            </span>
        <?php endif; ?>
    </div>

</article>

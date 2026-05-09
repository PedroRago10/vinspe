<?php

declare(strict_types=1);

/**
 * Page template: Music Video detail.
 *
 * Expected variables:
 *   @var object $mv       MusicVideoDTO.
 *   @var array  $reviews  Array of ReviewDTO.
 *   @var object|null $userReview  Current user's review, if any.
 *   @var array  $embeds   Array of video embed objects.
 *
 * Requirement 7.3  — Primary embed + secondary embeds.
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.5 — SPA-like navigation.
 * Requirement 14.6 — ARIA labels and live regions.
 * Requirement 14.7 — WebP with fallback via <picture>.
 */

if (!isset($mv)) {
    wp_die(esc_html__('Videoclipe não encontrado.', 'vinspe'), 404);
}

get_header();

$title       = esc_html((string) ($mv->title ?? ''));
$slug        = esc_attr((string) ($mv->slug ?? ''));
$avgRating   = isset($mv->avg_rating) ? (float) $mv->avg_rating : null;
$ratingCount = (int) ($mv->rating_count ?? 0);
$releaseYear = isset($mv->release_year) ? (int) $mv->release_year : null;
$description = wp_kses_post((string) ($mv->description ?? ''));
$thumbWebp   = esc_url((string) ($mv->thumb_webp ?? ''));
$thumbLarge  = esc_url((string) ($mv->thumb_large ?? ''));

$primaryEmbed = null;
$otherEmbeds  = [];
if (!empty($embeds)) {
    foreach ($embeds as $embed) {
        if ($embed->is_primary && $embed->status === 'active') {
            $primaryEmbed = $embed;
        } elseif ($embed->status === 'active') {
            $otherEmbeds[] = $embed;
        }
    }
}
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container">

        <article class="mv-detail" aria-labelledby="mv-detail-title">

            <!-- Breadcrumb -->
            <nav class="breadcrumb" aria-label="<?php esc_attr_e('Localização atual', 'vinspe'); ?>">
                <ol class="breadcrumb__list" role="list">
                    <li class="breadcrumb__item">
                        <a href="<?php echo esc_url(home_url('/')); ?>" data-spa-link><?php esc_html_e('Início', 'vinspe'); ?></a>
                    </li>
                    <li class="breadcrumb__item" aria-hidden="true">›</li>
                    <li class="breadcrumb__item">
                        <a href="<?php echo esc_url(home_url('/videoclipes')); ?>" data-spa-link><?php esc_html_e('Videoclipes', 'vinspe'); ?></a>
                    </li>
                    <li class="breadcrumb__item" aria-hidden="true">›</li>
                    <li class="breadcrumb__item" aria-current="page"><?php echo $title; ?></li>
                </ol>
            </nav>

            <!-- Header -->
            <header class="mv-detail__header">
                <picture class="mv-detail__picture">
                    <?php if ($thumbWebp !== '') : ?>
                        <source srcset="<?php echo $thumbWebp; ?>" type="image/webp" />
                    <?php endif; ?>
                    <img
                        src="<?php echo $thumbLarge !== '' ? $thumbLarge : esc_url(get_template_directory_uri() . '/assets/dist/images/mv-placeholder.jpg'); ?>"
                        alt="<?php echo esc_attr(sprintf(__('Capa de %s', 'vinspe'), $title)); ?>"
                        loading="eager"
                        decoding="async"
                        width="640"
                        height="360"
                        class="mv-detail__thumb"
                    />
                </picture>

                <div class="mv-detail__meta">
                    <h1 id="mv-detail-title" class="mv-detail__title"><?php echo $title; ?></h1>

                    <?php if ($releaseYear !== null) : ?>
                        <span class="mv-detail__year"><?php echo esc_html((string) $releaseYear); ?></span>
                    <?php endif; ?>

                    <?php if ($avgRating !== null) : ?>
                        <div class="mv-detail__rating">
                            <?php
                            $rating  = $avgRating;
                            $size    = 'lg';
                            $showNum = true;
                            include get_template_directory() . '/templates/partials/rating-stars.php';
                            ?>
                            <span class="mv-detail__rating-count">
                                <?php
                                echo esc_html(
                                    sprintf(
                                        _n('(%d avaliação)', '(%d avaliações)', $ratingCount, 'vinspe'),
                                        $ratingCount
                                    )
                                );
                                ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <!-- Action buttons -->
                    <div class="mv-detail__actions" role="group" aria-label="<?php esc_attr_e('Ações do videoclipe', 'vinspe'); ?>">
                        <button
                            type="button"
                            class="btn btn--primary btn-favorite"
                            data-mv-id="<?php echo esc_attr((string) ($mv->id ?? '')); ?>"
                            aria-label="<?php esc_attr_e('Adicionar aos favoritos', 'vinspe'); ?>"
                            aria-pressed="false"
                        >
                            <?php esc_html_e('Favoritar', 'vinspe'); ?>
                        </button>
                        <button
                            type="button"
                            class="btn btn--outline btn-playlist-add"
                            data-mv-id="<?php echo esc_attr((string) ($mv->id ?? '')); ?>"
                            aria-label="<?php esc_attr_e('Adicionar a uma playlist', 'vinspe'); ?>"
                            aria-haspopup="dialog"
                        >
                            <?php esc_html_e('+ Playlist', 'vinspe'); ?>
                        </button>
                    </div>
                </div>
            </header>

            <!-- Primary video embed -->
            <?php if ($primaryEmbed !== null) : ?>
                <section class="mv-detail__video" aria-labelledby="video-heading">
                    <h2 id="video-heading" class="sr-only"><?php esc_html_e('Videoclipe', 'vinspe'); ?></h2>
                    <div class="embed-responsive embed-responsive--16x9">
                        <?php
                        $provider   = (string) $primaryEmbed->provider;
                        $externalId = esc_attr((string) $primaryEmbed->external_id);
                        if ($provider === 'youtube') :
                            $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $externalId;
                        elseif ($provider === 'vimeo') :
                            $embedUrl = 'https://player.vimeo.com/video/' . $externalId;
                        else :
                            $embedUrl = '';
                        endif;
                        if ($embedUrl !== '') :
                        ?>
                            <iframe
                                src="<?php echo esc_url($embedUrl); ?>"
                                title="<?php echo esc_attr(sprintf(__('Videoclipe: %s', 'vinspe'), $title)); ?>"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowfullscreen
                                loading="lazy"
                                class="embed-responsive__iframe"
                            ></iframe>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Description -->
            <?php if ($description !== '') : ?>
                <section class="mv-detail__description" aria-labelledby="description-heading">
                    <h2 id="description-heading" class="mv-detail__section-title"><?php esc_html_e('Sobre', 'vinspe'); ?></h2>
                    <div class="mv-detail__description-text"><?php echo $description; ?></div>
                </section>
            <?php endif; ?>

            <!-- Other embeds -->
            <?php if (!empty($otherEmbeds)) : ?>
                <section class="mv-detail__other-embeds" aria-labelledby="other-embeds-heading">
                    <h2 id="other-embeds-heading" class="mv-detail__section-title"><?php esc_html_e('Outros Vídeos', 'vinspe'); ?></h2>
                    <ul class="mv-detail__embed-list" role="list">
                        <?php foreach ($otherEmbeds as $embed) : ?>
                            <li class="mv-detail__embed-item">
                                <span class="mv-detail__embed-type">
                                    <?php echo esc_html(ucfirst((string) $embed->embed_type)); ?>
                                </span>
                                <a
                                    href="<?php echo esc_url('https://www.' . $embed->provider . '.com/watch?v=' . $embed->external_id); ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mv-detail__embed-link"
                                >
                                    <?php echo esc_html(strtoupper((string) $embed->provider)); ?>
                                    <span class="sr-only"><?php esc_html_e('(abre em nova aba)', 'vinspe'); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <!-- Reviews section -->
            <section class="mv-detail__reviews" aria-labelledby="reviews-heading">
                <h2 id="reviews-heading" class="mv-detail__section-title">
                    <?php esc_html_e('Avaliações', 'vinspe'); ?>
                </h2>

                <!-- Review form (logged-in users only) -->
                <?php if (is_user_logged_in() && $userReview === null) : ?>
                    <div class="review-form-wrapper" id="review-form-wrapper">
                        <?php
                        $mvId = (int) ($mv->id ?? 0);
                        include get_template_directory() . '/templates/partials/review-form.php';
                        ?>
                    </div>
                <?php endif; ?>

                <!-- Reviews list -->
                <div
                    class="reviews-list"
                    id="reviews-list"
                    aria-live="polite"
                    aria-busy="false"
                    aria-label="<?php esc_attr_e('Lista de avaliações', 'vinspe'); ?>"
                >
                    <?php
                    if (!empty($reviews)) {
                        foreach ($reviews as $review) {
                            include get_template_directory() . '/templates/partials/review-card.php';
                        }
                    } else {
                        echo '<p class="empty-state">' . esc_html__('Seja o primeiro a avaliar este videoclipe.', 'vinspe') . '</p>';
                    }
                    ?>
                </div>
            </section>

        </article>

        <!-- Sidebar ad -->
        <aside class="mv-detail__sidebar" aria-label="<?php esc_attr_e('Barra lateral', 'vinspe'); ?>">
            <?php
            $position = 'sidebar';
            $creative = null;
            include get_template_directory() . '/templates/partials/ad-slot.php';
            ?>
        </aside>

    </div><!-- /.container -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

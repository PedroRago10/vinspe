<?php

declare(strict_types=1);

/**
 * Page template: Artist detail.
 *
 * Expected variables:
 *   @var object $artist      ArtistDTO.
 *   @var array  $musicVideos Paginated list of MusicVideoDTO.
 *   @var object $pagination  Pagination meta.
 *
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA labels.
 * Requirement 14.7 — WebP with fallback.
 */

if (!isset($artist)) {
    wp_die(esc_html__('Artista não encontrado.', 'vinspe'), 404);
}

get_header();

$name        = esc_html((string) ($artist->name ?? ''));
$bio         = wp_kses_post((string) ($artist->bio ?? ''));
$thumbWebp   = esc_url((string) ($artist->thumb_webp ?? ''));
$thumbUrl    = esc_url((string) ($artist->thumb_url ?? ''));
$mvCount     = (int) ($artist->mv_count ?? 0);
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container">

        <article class="artist-detail" aria-labelledby="artist-detail-title">

            <!-- Breadcrumb -->
            <nav class="breadcrumb" aria-label="<?php esc_attr_e('Localização atual', 'vinspe'); ?>">
                <ol class="breadcrumb__list" role="list">
                    <li class="breadcrumb__item"><a href="<?php echo esc_url(home_url('/')); ?>" data-spa-link><?php esc_html_e('Início', 'vinspe'); ?></a></li>
                    <li class="breadcrumb__item" aria-hidden="true">›</li>
                    <li class="breadcrumb__item"><a href="<?php echo esc_url(home_url('/artistas')); ?>" data-spa-link><?php esc_html_e('Artistas', 'vinspe'); ?></a></li>
                    <li class="breadcrumb__item" aria-hidden="true">›</li>
                    <li class="breadcrumb__item" aria-current="page"><?php echo $name; ?></li>
                </ol>
            </nav>

            <!-- Artist header -->
            <header class="artist-detail__header">
                <picture class="artist-detail__picture">
                    <?php if ($thumbWebp !== '') : ?>
                        <source srcset="<?php echo $thumbWebp; ?>" type="image/webp" />
                    <?php endif; ?>
                    <img
                        src="<?php echo $thumbUrl !== '' ? $thumbUrl : esc_url(get_template_directory_uri() . '/assets/dist/images/artist-placeholder.jpg'); ?>"
                        alt="<?php echo esc_attr(sprintf(__('Foto de %s', 'vinspe'), $name)); ?>"
                        loading="eager"
                        decoding="async"
                        width="200"
                        height="200"
                        class="artist-detail__thumb"
                    />
                </picture>

                <div class="artist-detail__meta">
                    <h1 id="artist-detail-title" class="artist-detail__name"><?php echo $name; ?></h1>

                    <p class="artist-detail__mv-count">
                        <?php
                        echo esc_html(
                            sprintf(
                                _n('%d videoclipe', '%d videoclipes', $mvCount, 'vinspe'),
                                $mvCount
                            )
                        );
                        ?>
                    </p>

                    <?php if ($bio !== '') : ?>
                        <div class="artist-detail__bio"><?php echo $bio; ?></div>
                    <?php endif; ?>
                </div>
            </header>

            <!-- Music videos by this artist -->
            <section class="artist-detail__videos" aria-labelledby="artist-videos-heading">
                <h2 id="artist-videos-heading" class="artist-detail__section-title">
                    <?php esc_html_e('Videoclipes', 'vinspe'); ?>
                </h2>

                <div
                    class="grid grid--mv-cards"
                    id="artist-videos-grid"
                    aria-live="polite"
                    aria-busy="false"
                >
                    <?php
                    if (!empty($musicVideos)) {
                        foreach ($musicVideos as $mv) {
                            include get_template_directory() . '/templates/partials/music-video-card.php';
                        }
                    } else {
                        echo '<p class="empty-state">' . esc_html__('Nenhum videoclipe encontrado.', 'vinspe') . '</p>';
                    }
                    ?>
                </div>

                <?php if (!empty($pagination) && $pagination->total_pages > 1) : ?>
                    <nav class="pagination" aria-label="<?php esc_attr_e('Paginação de videoclipes', 'vinspe'); ?>">
                        <?php
                        echo paginate_links([
                            'total'   => $pagination->total_pages,
                            'current' => $pagination->current_page,
                        ]);
                        ?>
                    </nav>
                <?php endif; ?>
            </section>

        </article>

    </div><!-- /.container -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

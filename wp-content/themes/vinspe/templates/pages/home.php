<?php

declare(strict_types=1);

/**
 * Page template: Home.
 *
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.5 — SPA-like navigation.
 * Requirement 14.6 — ARIA landmarks.
 */

get_header();
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">

    <!-- Hero ad slot -->
    <?php
    $position = 'home_top';
    $creative = null; // Populated by AdSelectionService via controller.
    include get_template_directory() . '/templates/partials/ad-slot.php';
    ?>

    <!-- Featured / Latest music videos -->
    <section class="section section--featured" aria-labelledby="featured-heading">
        <div class="container">
            <h2 id="featured-heading" class="section__title">
                <?php esc_html_e('Videoclipes em Destaque', 'vinspe'); ?>
            </h2>

            <div
                class="grid grid--mv-cards"
                id="featured-grid"
                aria-live="polite"
                aria-busy="false"
            >
                <?php
                if (!empty($featuredVideos)) {
                    foreach ($featuredVideos as $mv) {
                        include get_template_directory() . '/templates/partials/music-video-card.php';
                    }
                } else {
                    echo '<p class="empty-state">' . esc_html__('Nenhum videoclipe disponível ainda.', 'vinspe') . '</p>';
                }
                ?>
            </div>

            <a href="<?php echo esc_url(home_url('/videoclipes')); ?>" class="btn btn--outline section__more-link" data-spa-link>
                <?php esc_html_e('Ver todos os videoclipes', 'vinspe'); ?>
            </a>
        </div>
    </section>

    <!-- Mid-page ad -->
    <?php
    $position = 'home_mid';
    $creative = null;
    include get_template_directory() . '/templates/partials/ad-slot.php';
    ?>

    <!-- Top-rated section -->
    <section class="section section--top-rated" aria-labelledby="top-rated-heading">
        <div class="container">
            <h2 id="top-rated-heading" class="section__title">
                <?php esc_html_e('Mais Bem Avaliados', 'vinspe'); ?>
            </h2>

            <div class="grid grid--mv-cards" id="top-rated-grid" aria-live="polite" aria-busy="false">
                <?php
                if (!empty($topRatedVideos)) {
                    foreach ($topRatedVideos as $mv) {
                        include get_template_directory() . '/templates/partials/music-video-card.php';
                    }
                }
                ?>
            </div>
        </div>
    </section>

    <!-- Featured artists -->
    <section class="section section--artists" aria-labelledby="artists-heading">
        <div class="container">
            <h2 id="artists-heading" class="section__title">
                <?php esc_html_e('Artistas em Destaque', 'vinspe'); ?>
            </h2>

            <div class="grid grid--artist-cards" id="artists-grid">
                <?php
                if (!empty($featuredArtists)) {
                    foreach ($featuredArtists as $artist) {
                        include get_template_directory() . '/templates/partials/artist-card.php';
                    }
                }
                ?>
            </div>
        </div>
    </section>

</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>

<?php get_footer(); ?>

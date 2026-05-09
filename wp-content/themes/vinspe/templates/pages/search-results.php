<?php

declare(strict_types=1);

/**
 * Page template: Search results.
 *
 * Expected variables:
 *   @var string $query        Search query string.
 *   @var array  $musicVideos  Matching MusicVideoDTO array.
 *   @var array  $artists      Matching ArtistDTO array.
 *   @var object $pagination   Pagination meta.
 *
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA live regions for dynamic results.
 */

get_header();

$query = esc_html(sanitize_text_field((string) ($query ?? get_query_var('q', ''))));
$totalMv = count($musicVideos ?? []);
$totalArtists = count($artists ?? []);
$totalResults = $totalMv + $totalArtists;
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container">

        <header class="search-results__header">
            <h1 class="search-results__title">
                <?php
                if ($query !== '') {
                    echo esc_html(
                        sprintf(
                            /* translators: %s: search query */
                            __('Resultados para "%s"', 'vinspe'),
                            $query
                        )
                    );
                } else {
                    esc_html_e('Busca', 'vinspe');
                }
                ?>
            </h1>

            <p
                class="search-results__count"
                aria-live="polite"
                aria-atomic="true"
            >
                <?php
                echo esc_html(
                    sprintf(
                        _n('%d resultado encontrado', '%d resultados encontrados', $totalResults, 'vinspe'),
                        $totalResults
                    )
                );
                ?>
            </p>
        </header>

        <!-- Search form (repeat for refinement) -->
        <form
            class="search-results__form"
            role="search"
            action="<?php echo esc_url(home_url('/busca')); ?>"
            method="get"
            aria-label="<?php esc_attr_e('Refinar busca', 'vinspe'); ?>"
        >
            <label for="search-refine" class="sr-only"><?php esc_html_e('Buscar', 'vinspe'); ?></label>
            <input
                id="search-refine"
                type="search"
                name="q"
                class="search-results__input"
                value="<?php echo esc_attr(sanitize_text_field((string) ($query ?? ''))); ?>"
                placeholder="<?php esc_attr_e('Buscar videoclipes, artistas…', 'vinspe'); ?>"
                aria-label="<?php esc_attr_e('Refinar busca', 'vinspe'); ?>"
            />
            <button type="submit" class="btn btn--primary"><?php esc_html_e('Buscar', 'vinspe'); ?></button>
        </form>

        <?php if ($totalResults === 0) : ?>
            <p class="empty-state search-results__empty">
                <?php esc_html_e('Nenhum resultado encontrado. Tente outros termos.', 'vinspe'); ?>
            </p>
        <?php else : ?>

            <!-- Music videos results -->
            <?php if (!empty($musicVideos)) : ?>
                <section class="search-results__section" aria-labelledby="search-mv-heading">
                    <h2 id="search-mv-heading" class="search-results__section-title">
                        <?php esc_html_e('Videoclipes', 'vinspe'); ?>
                    </h2>
                    <div class="grid grid--mv-cards" aria-live="polite" aria-busy="false">
                        <?php foreach ($musicVideos as $mv) : ?>
                            <?php include get_template_directory() . '/templates/partials/music-video-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Artists results -->
            <?php if (!empty($artists)) : ?>
                <section class="search-results__section" aria-labelledby="search-artists-heading">
                    <h2 id="search-artists-heading" class="search-results__section-title">
                        <?php esc_html_e('Artistas', 'vinspe'); ?>
                    </h2>
                    <div class="grid grid--artist-cards">
                        <?php foreach ($artists as $artist) : ?>
                            <?php include get_template_directory() . '/templates/partials/artist-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (!empty($pagination) && $pagination->total_pages > 1) : ?>
                <nav class="pagination" aria-label="<?php esc_attr_e('Paginação dos resultados', 'vinspe'); ?>">
                    <?php
                    echo paginate_links([
                        'total'   => $pagination->total_pages,
                        'current' => $pagination->current_page,
                    ]);
                    ?>
                </nav>
            <?php endif; ?>

        <?php endif; ?>

    </div><!-- /.container -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

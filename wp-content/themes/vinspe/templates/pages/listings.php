<?php

declare(strict_types=1);

/**
 * Page template: Music video listings (browse/filter).
 *
 * Expected variables:
 *   @var array  $musicVideos  Array of MusicVideoDTO.
 *   @var object $pagination   Pagination meta.
 *   @var array  $filters      Active filter values.
 *   @var array  $genres       Available genres for filter.
 *   @var array  $countries    Available countries for filter.
 *
 * Requirement 9.4  — Filter by genre, country, artist, year, rating.
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA labels and live regions.
 */

get_header();
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container listings-layout">

        <!-- Filters sidebar -->
        <aside class="listings-filters" aria-label="<?php esc_attr_e('Filtros de busca', 'vinspe'); ?>">
            <form
                class="filter-form"
                id="filter-form"
                method="get"
                action="<?php echo esc_url(home_url('/videoclipes')); ?>"
                aria-label="<?php esc_attr_e('Filtrar videoclipes', 'vinspe'); ?>"
            >
                <h2 class="filter-form__title"><?php esc_html_e('Filtrar', 'vinspe'); ?></h2>

                <!-- Genre filter -->
                <fieldset class="filter-form__group">
                    <legend class="filter-form__legend"><?php esc_html_e('Gênero', 'vinspe'); ?></legend>
                    <select
                        name="genre"
                        id="filter-genre"
                        class="filter-form__select"
                        aria-label="<?php esc_attr_e('Filtrar por gênero', 'vinspe'); ?>"
                    >
                        <option value=""><?php esc_html_e('Todos os gêneros', 'vinspe'); ?></option>
                        <?php if (!empty($genres)) : ?>
                            <?php foreach ($genres as $genre) : ?>
                                <option
                                    value="<?php echo esc_attr((string) $genre->slug); ?>"
                                    <?php selected(($filters['genre'] ?? ''), $genre->slug); ?>
                                >
                                    <?php echo esc_html((string) $genre->name); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </fieldset>

                <!-- Country filter -->
                <fieldset class="filter-form__group">
                    <legend class="filter-form__legend"><?php esc_html_e('País', 'vinspe'); ?></legend>
                    <select
                        name="country"
                        id="filter-country"
                        class="filter-form__select"
                        aria-label="<?php esc_attr_e('Filtrar por país', 'vinspe'); ?>"
                    >
                        <option value=""><?php esc_html_e('Todos os países', 'vinspe'); ?></option>
                        <?php if (!empty($countries)) : ?>
                            <?php foreach ($countries as $country) : ?>
                                <option
                                    value="<?php echo esc_attr((string) $country->code); ?>"
                                    <?php selected(($filters['country'] ?? ''), $country->code); ?>
                                >
                                    <?php echo esc_html((string) $country->name); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </fieldset>

                <!-- Year filter -->
                <fieldset class="filter-form__group">
                    <legend class="filter-form__legend"><?php esc_html_e('Ano', 'vinspe'); ?></legend>
                    <label for="filter-year" class="sr-only"><?php esc_html_e('Ano de lançamento', 'vinspe'); ?></label>
                    <input
                        type="number"
                        id="filter-year"
                        name="year"
                        class="filter-form__input"
                        min="1960"
                        max="<?php echo esc_attr((string) date('Y')); ?>"
                        value="<?php echo esc_attr((string) ($filters['year'] ?? '')); ?>"
                        placeholder="<?php esc_attr_e('Ex: 2023', 'vinspe'); ?>"
                        aria-label="<?php esc_attr_e('Filtrar por ano', 'vinspe'); ?>"
                    />
                </fieldset>

                <!-- Min rating filter -->
                <fieldset class="filter-form__group">
                    <legend class="filter-form__legend"><?php esc_html_e('Nota mínima', 'vinspe'); ?></legend>
                    <label for="filter-rating" class="sr-only"><?php esc_html_e('Nota mínima', 'vinspe'); ?></label>
                    <input
                        type="range"
                        id="filter-rating"
                        name="min_rating"
                        class="filter-form__range"
                        min="0"
                        max="10"
                        step="0.5"
                        value="<?php echo esc_attr((string) ($filters['min_rating'] ?? '0')); ?>"
                        aria-label="<?php esc_attr_e('Nota mínima', 'vinspe'); ?>"
                        aria-valuemin="0"
                        aria-valuemax="10"
                        aria-valuenow="<?php echo esc_attr((string) ($filters['min_rating'] ?? '0')); ?>"
                    />
                    <output for="filter-rating" class="filter-form__range-output">
                        <?php echo esc_html((string) ($filters['min_rating'] ?? '0')); ?>
                    </output>
                </fieldset>

                <!-- Sort -->
                <fieldset class="filter-form__group">
                    <legend class="filter-form__legend"><?php esc_html_e('Ordenar por', 'vinspe'); ?></legend>
                    <select
                        name="orderby"
                        id="filter-orderby"
                        class="filter-form__select"
                        aria-label="<?php esc_attr_e('Ordenar resultados', 'vinspe'); ?>"
                    >
                        <option value="date" <?php selected(($filters['orderby'] ?? 'date'), 'date'); ?>><?php esc_html_e('Mais recentes', 'vinspe'); ?></option>
                        <option value="rating" <?php selected(($filters['orderby'] ?? ''), 'rating'); ?>><?php esc_html_e('Melhor avaliados', 'vinspe'); ?></option>
                        <option value="reviews" <?php selected(($filters['orderby'] ?? ''), 'reviews'); ?>><?php esc_html_e('Mais avaliados', 'vinspe'); ?></option>
                        <option value="title" <?php selected(($filters['orderby'] ?? ''), 'title'); ?>><?php esc_html_e('Título A–Z', 'vinspe'); ?></option>
                    </select>
                </fieldset>

                <button type="submit" class="btn btn--primary filter-form__submit">
                    <?php esc_html_e('Aplicar filtros', 'vinspe'); ?>
                </button>
                <a href="<?php echo esc_url(home_url('/videoclipes')); ?>" class="btn btn--ghost filter-form__reset" data-spa-link>
                    <?php esc_html_e('Limpar', 'vinspe'); ?>
                </a>
            </form>
        </aside>

        <!-- Results -->
        <section class="listings-results" aria-labelledby="listings-heading">
            <h1 id="listings-heading" class="listings-results__title">
                <?php esc_html_e('Videoclipes', 'vinspe'); ?>
            </h1>

            <p class="listings-results__count" aria-live="polite" aria-atomic="true">
                <?php
                $total = (int) ($pagination->total ?? 0);
                echo esc_html(
                    sprintf(
                        _n('%d resultado', '%d resultados', $total, 'vinspe'),
                        $total
                    )
                );
                ?>
            </p>

            <div
                class="grid grid--mv-cards"
                id="listings-grid"
                aria-live="polite"
                aria-busy="false"
            >
                <?php
                if (!empty($musicVideos)) {
                    foreach ($musicVideos as $mv) {
                        include get_template_directory() . '/templates/partials/music-video-card.php';
                    }
                } else {
                    echo '<p class="empty-state">' . esc_html__('Nenhum videoclipe encontrado com os filtros selecionados.', 'vinspe') . '</p>';
                }
                ?>
            </div>

            <?php if (!empty($pagination) && $pagination->total_pages > 1) : ?>
                <nav class="pagination" aria-label="<?php esc_attr_e('Paginação', 'vinspe'); ?>">
                    <?php
                    echo paginate_links([
                        'total'   => $pagination->total_pages,
                        'current' => $pagination->current_page,
                    ]);
                    ?>
                </nav>
            <?php endif; ?>
        </section>

    </div><!-- /.container -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

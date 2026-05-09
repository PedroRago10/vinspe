<?php

declare(strict_types=1);

/**
 * Page template: Rankings.
 *
 * Expected variables:
 *   @var array  $rankings    Array of MusicVideoDTO ordered by avg_rating.
 *   @var object $pagination  Pagination meta.
 *   @var array  $filters     Active filter values (genre, country, period).
 *   @var array  $genres      Available genres.
 *
 * Requirement 3.7  — Rankings filterable by genre, country, artist, period.
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA labels.
 */

get_header();
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container">

        <h1 class="page-title"><?php esc_html_e('Rankings', 'vinspe'); ?></h1>

        <!-- Filter tabs -->
        <div class="rankings-filters" role="group" aria-label="<?php esc_attr_e('Filtros de ranking', 'vinspe'); ?>">
            <form class="rankings-filter-form" method="get" action="<?php echo esc_url(home_url('/rankings')); ?>">

                <label for="ranking-genre" class="sr-only"><?php esc_html_e('Gênero', 'vinspe'); ?></label>
                <select
                    id="ranking-genre"
                    name="genre"
                    class="filter-form__select"
                    aria-label="<?php esc_attr_e('Filtrar ranking por gênero', 'vinspe'); ?>"
                >
                    <option value=""><?php esc_html_e('Todos os gêneros', 'vinspe'); ?></option>
                    <?php foreach ($genres ?? [] as $genre) : ?>
                        <option value="<?php echo esc_attr((string) $genre->slug); ?>" <?php selected(($filters['genre'] ?? ''), $genre->slug); ?>>
                            <?php echo esc_html((string) $genre->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="ranking-period" class="sr-only"><?php esc_html_e('Período', 'vinspe'); ?></label>
                <select
                    id="ranking-period"
                    name="period"
                    class="filter-form__select"
                    aria-label="<?php esc_attr_e('Filtrar ranking por período', 'vinspe'); ?>"
                >
                    <option value="all" <?php selected(($filters['period'] ?? 'all'), 'all'); ?>><?php esc_html_e('Todos os tempos', 'vinspe'); ?></option>
                    <option value="year" <?php selected(($filters['period'] ?? ''), 'year'); ?>><?php esc_html_e('Este ano', 'vinspe'); ?></option>
                    <option value="month" <?php selected(($filters['period'] ?? ''), 'month'); ?>><?php esc_html_e('Este mês', 'vinspe'); ?></option>
                </select>

                <button type="submit" class="btn btn--primary"><?php esc_html_e('Filtrar', 'vinspe'); ?></button>
            </form>
        </div>

        <!-- Rankings list -->
        <section aria-labelledby="rankings-list-heading">
            <h2 id="rankings-list-heading" class="sr-only"><?php esc_html_e('Lista de rankings', 'vinspe'); ?></h2>

            <ol
                class="rankings-list"
                aria-live="polite"
                aria-busy="false"
                aria-label="<?php esc_attr_e('Videoclipes mais bem avaliados', 'vinspe'); ?>"
            >
                <?php
                if (!empty($rankings)) :
                    $position = 0;
                    foreach ($rankings as $mv) :
                        $position++;
                        $mvTitle  = esc_html((string) ($mv->title ?? ''));
                        $mvSlug   = esc_attr((string) ($mv->slug ?? ''));
                        $mvRating = isset($mv->avg_rating) ? (float) $mv->avg_rating : 0.0;
                        $mvCount  = (int) ($mv->rating_count ?? 0);
                ?>
                    <li class="rankings-list__item" data-rank="<?php echo esc_attr((string) $position); ?>">
                        <span class="rankings-list__rank" aria-label="<?php echo esc_attr(sprintf(__('Posição %d', 'vinspe'), $position)); ?>">
                            <?php echo esc_html((string) $position); ?>
                        </span>

                        <a
                            href="<?php echo esc_url(home_url('/videoclipe/' . $mvSlug)); ?>"
                            class="rankings-list__title"
                            data-spa-link
                        >
                            <?php echo $mvTitle; ?>
                        </a>

                        <div class="rankings-list__rating">
                            <?php
                            $rating  = $mvRating;
                            $size    = 'sm';
                            $showNum = true;
                            include get_template_directory() . '/templates/partials/rating-stars.php';
                            ?>
                            <span class="rankings-list__count">
                                (<?php echo esc_html((string) $mvCount); ?>)
                            </span>
                        </div>
                    </li>
                <?php
                    endforeach;
                else :
                    echo '<li class="empty-state">' . esc_html__('Nenhum videoclipe avaliado ainda.', 'vinspe') . '</li>';
                endif;
                ?>
            </ol>

            <?php if (!empty($pagination) && $pagination->total_pages > 1) : ?>
                <nav class="pagination" aria-label="<?php esc_attr_e('Paginação do ranking', 'vinspe'); ?>">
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

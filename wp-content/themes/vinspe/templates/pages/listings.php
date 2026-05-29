<?php

declare(strict_types=1);

/**
 * Page template: Videoclipes — full product listing page.
 *
 * Variables from ListingsPageController / page-videoclipes.php:
 *   @var array   $musicVideos       Items on the current page (stdClass[]).
 *   @var object  $pagination        {total, total_pages, current_page}
 *   @var array   $listingFilters    Active filter state.
 *   @var array   $listingGenres     WP_Term[] for mv_genre taxonomy.
 *   @var array   $listingCountries  CountryDTO[] from CountryRepository.
 *   @var array   $userFavoriteIds   Logged-in user's favorite MV IDs.
 *   @var array   $userLikedObjects  Logged-in user's liked object keys.
 *
 * Requirement 9.4  — Filter by genre, country, year, rating.
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA labels and live regions.
 */

// Normalise variable names (page-videoclipes.php uses $listingFilters, etc.)
$filters   = $listingFilters   ?? [];
$genres    = $listingGenres    ?? [];
$countries = $listingCountries ?? [];
$total     = (int) ($pagination->total ?? 0);

$activeTab  = (string) ($filters['tab']        ?? 'recentes');
$genreSlug  = (string) ($filters['genre']      ?? '');
$countryVal = (string) ($filters['country']    ?? '');
$yearVal    = (string) ($filters['year']       ?? '');
$ratingVal  = (string) ($filters['min_rating'] ?? '');

$tabs = [
    'recentes'  => vto('listings.tab_recent',   'Recentes'),
    'avaliados' => vto('listings.tab_reviewed',  'Mais avaliados'),
    'revistos'  => vto('listings.tab_trending',  'Em alta'),
    'curtidos'  => vto('listings.tab_favorites', 'Favoritos'),
];

$activeFilterCount = 0;
foreach (['genre' => $genreSlug, 'country' => $countryVal, 'year' => $yearVal, 'min_rating' => $ratingVal] as $v) {
    if ($v !== '') $activeFilterCount++;
}

// Compute editorial header label
$headerLabel = '';
$headerSub   = '';
if ($genreSlug !== '' && !empty($genres)) {
    foreach ($genres as $g) {
        if ($g->slug === $genreSlug) {
            $headerLabel = esc_html($g->name);
            $headerSub   = sprintf(vto('listings.genre_sub', 'Gênero musical · %d videoclipes'), $total);
            break;
        }
    }
} elseif ($countryVal !== '' && !empty($countries)) {
    foreach ($countries as $c) {
        if ($c->code === $countryVal) {
            $headerLabel = esc_html($c->name_pt_br ?? $c->code);
            $headerSub   = sprintf(vto('listings.country_sub', 'País · %d videoclipes'), $total);
            break;
        }
    }
} elseif ($yearVal !== '') {
    $headerLabel = esc_html($yearVal);
    $headerSub   = sprintf(vto('listings.year_sub', 'Lançamentos de %s · %d videoclipes'), esc_html($yearVal), $total);
} elseif ($ratingVal !== '') {
    $headerLabel = sprintf(vto('listings.rating_sub', 'Nota ≥ %s'), esc_html($ratingVal));
    $headerSub   = sprintf(vto('listings.total_sub', '%d videoclipes'), $total);
}

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>

<main id="main-content" class="site-main listings-page" role="main" tabindex="-1">

    <!-- ══════════════════════════════════════════════════════════
         EDITORIAL HEADER
    ═══════════════════════════════════════════════════════════════ -->
    <div class="listings-page__header">
        <div class="container listings-page__header-inner">
            <div class="listings-page__header-text">
                <?php if ($headerLabel !== '') : ?>
                    <p class="listings-page__eyebrow"><?php esc_html_e('Videoclipes', 'vinspe'); ?></p>
                    <h1 class="listings-page__title"><?php echo $headerLabel; ?></h1>
                    <?php if ($headerSub !== '') : ?>
                        <p class="listings-page__subtitle"><?php echo $headerSub; ?></p>
                    <?php endif; ?>
                <?php else : ?>
                    <h1 class="listings-page__title"><?php echo esc_html(vto('listings.title', 'Videoclipes')); ?></h1>
                    <p class="listings-page__subtitle">
                        <?php echo esc_html(sprintf(
                            vtp('plural.review', $total, '%d music video reviewed', '%d music videos reviewed') ?: (_n('%d videoclipe avaliado pela comunidade', '%d videoclipes avaliados pela comunidade', $total, 'vinspe')),
                            $total
                        )); ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Mobile filter toggle -->
            <button
                type="button"
                class="filter-toggle btn btn--outline"
                id="filter-toggle"
                aria-expanded="false"
                aria-controls="filter-drawer"
                aria-label="<?php echo esc_attr(vto('listings.open_filters', 'Abrir filtros')); ?>"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                </svg>
                <?php echo esc_html(vto('listings.filter', 'Filtrar')); ?>
                <?php if ($activeFilterCount > 0) : ?>
                    <span class="filter-toggle__count" aria-label="<?php echo esc_attr(sprintf(vto('listings.active_filters', '%d filtros ativos'), $activeFilterCount)); ?>">
                        <?php echo esc_html((string) $activeFilterCount); ?>
                    </span>
                <?php endif; ?>
            </button>
        </div>

        <!-- TABS — view mode -->
        <div class="container">
            <nav class="listings-tabs" aria-label="<?php esc_attr_e('Modo de visualização', 'vinspe'); ?>">
                <?php foreach ($tabs as $tabKey => $tabLabel) :
                    $tabUrl = add_query_arg(
                        array_filter(['tab' => $tabKey !== 'recentes' ? $tabKey : null, 'genre' => $genreSlug ?: null, 'country' => $countryVal ?: null, 'year' => $yearVal ?: null, 'min_rating' => $ratingVal ?: null]),
                        home_url('/videoclipes')
                    );
                ?>
                <a
                    class="listings-tabs__item<?php echo $activeTab === $tabKey ? ' is-active' : ''; ?>"
                    href="<?php echo esc_url($tabUrl); ?>"
                    data-tab="<?php echo esc_attr($tabKey); ?>"
                    <?php if ($activeTab === $tabKey) echo 'aria-current="page"'; ?>
                >
                    <?php echo esc_html($tabLabel); ?>
                </a>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════
         LAYOUT: SIDEBAR + RESULTS
    ═══════════════════════════════════════════════════════════════ -->
    <div class="container listings-layout">

        <!-- ── FILTER SIDEBAR (desktop) ─────────────────────── -->
        <aside class="listings-filters" id="listings-filters-sidebar" aria-label="<?php esc_attr_e('Filtros de busca', 'vinspe'); ?>">
            <?php $filterFormId = 'filter-form'; ?>
            <?php include __DIR__ . '/../partials/listings-filter-form.php'; ?>
        </aside>

        <!-- ── RESULTS COLUMN ────────────────────────────────── -->
        <section class="listings-results" aria-labelledby="listings-heading">

            <!-- Chip bar — active filters -->
            <div class="chip-bar" id="chip-bar" aria-label="<?php esc_attr_e('Filtros ativos', 'vinspe'); ?>" <?php echo $activeFilterCount === 0 ? 'hidden' : ''; ?>>
                <?php
                $chipDefs = [
                    'genre'      => ['label' => vto('listings.genre',      'Gênero'),   'val' => $genreSlug],
                    'country'    => ['label' => vto('listings.country',    'País'),      'val' => $countryVal],
                    'year'       => ['label' => vto('listings.year',       'Ano'),       'val' => $yearVal],
                    'min_rating' => ['label' => vto('listings.min_rating', 'Nota mín.'), 'val' => $ratingVal],
                ];
                foreach ($chipDefs as $chipKey => $chip) :
                    if ($chip['val'] === '') continue;
                    $displayVal = $chip['val'];
                    // Resolve genre label
                    if ($chipKey === 'genre' && !empty($genres)) {
                        foreach ($genres as $g) { if ($g->slug === $chip['val']) { $displayVal = $g->name; break; } }
                    }
                    if ($chipKey === 'country' && !empty($countries)) {
                        foreach ($countries as $c) { if ($c->code === $chip['val']) { $displayVal = $c->name_pt_br ?? $c->code; break; } }
                    }
                    if ($chipKey === 'min_rating') $displayVal = '≥ ' . $chip['val'];
                ?>
                <span class="chip" data-chip-key="<?php echo esc_attr($chipKey); ?>" data-chip-val="<?php echo esc_attr($chip['val']); ?>">
                    <span class="chip__label"><?php echo esc_html($chip['label']); ?>: <strong><?php echo esc_html($displayVal); ?></strong></span>
                    <button
                        type="button"
                        class="chip__remove"
                        aria-label="<?php echo esc_attr(sprintf(__('Remover filtro: %s %s', 'vinspe'), $chip['label'], $displayVal)); ?>"
                    >×</button>
                </span>
                <?php endforeach; ?>
                <?php if ($activeFilterCount >= 2) : ?>
                    <button
                        type="button"
                        class="chip chip--clear"
                        id="chip-clear-all">
                        <?php echo esc_html(vto('listings.clear_all', 'Limpar tudo')); ?>
                </button>
                <?php endif; ?>
            </div>

            <!-- Results meta row -->
            <div class="listings-results__meta">
                <p
                    class="listings-results__count"
                    id="listings-heading"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    <?php echo esc_html(sprintf(
                            $total === 1 ? vto('listings.total_sub', '%d music video') : vto('listings.total_sub', '%d music videos'),
                            $total
                        ) ?: sprintf(_n('%d resultado', '%d resultados', $total, 'vinspe'), $total)); ?>
                </p>

                <!-- View toggle: grid / list -->
                <div class="listings-view-toggle" role="group" aria-label="<?php esc_attr_e('Modo de exibição', 'vinspe'); ?>">
                    <button type="button" class="listings-view-toggle__btn is-active" data-view="grid" aria-pressed="true" aria-label="<?php echo esc_attr(vto('listings.view_grid', 'Grade')); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                    </button>
                    <button type="button" class="listings-view-toggle__btn" data-view="list" aria-pressed="false" aria-label="<?php echo esc_attr(vto('listings.view_list', 'Lista')); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                    </button>
                </div>
            </div>

            <!-- Grid -->
            <div
                class="grid grid--mv-cards"
                id="listings-grid"
                aria-live="polite"
                aria-busy="false"
                data-listings-grid
            >
                <?php if (!empty($musicVideos)) :
                    foreach ($musicVideos as $mv) :
                        include get_template_directory() . '/templates/partials/video-card.php';
                    endforeach;
                else : ?>
                    <div class="listings-empty">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                        <p><?php echo esc_html(vto('listings.empty', 'Nenhum videoclipe encontrado com esses filtros.')); ?></p>
                        <a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="btn btn--outline btn--sm"><?php echo esc_html(vto('listings.view_all', 'Ver todos')); ?></a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Load more / Pagination -->
            <?php if (!empty($pagination) && $pagination->total_pages > 1) : ?>
            <div class="listings-pagination">
                <?php if ($pagination->current_page < $pagination->total_pages) : ?>
                <button
                    type="button"
                    class="btn btn--outline listings-load-more"
                    id="listings-load-more"
                    data-page="<?php echo esc_attr((string) ($pagination->current_page + 1)); ?>"
                    data-total-pages="<?php echo esc_attr((string) $pagination->total_pages); ?>"
                    aria-label="<?php echo esc_attr(vto('listings.load_more', 'Carregar mais videoclipes')); ?>"
                >
                    <?php echo esc_html(vto('listings.load_more', 'Carregar mais')); ?>
                    <span class="listings-load-more__count">
                        <?php
                        $remaining = max(0, (int) ($pagination->total - count($musicVideos) * $pagination->current_page));
                        echo esc_html(sprintf(vto('listings.remaining', '(%d restantes)'), $remaining));
                        ?>
                    </span>
                </button>
                <?php endif; ?>
                <nav class="pagination" aria-label="<?php esc_attr_e('Paginação', 'vinspe'); ?>">
                    <?php
                    $currentPageUrl = add_query_arg(
                        array_filter(['tab' => $activeTab !== 'recentes' ? $activeTab : null, 'genre' => $genreSlug ?: null, 'country' => $countryVal ?: null, 'year' => $yearVal ?: null, 'min_rating' => $ratingVal ?: null]),
                        home_url('/videoclipes')
                    );
                    echo paginate_links([
                        'base'    => $currentPageUrl . '%_%',
                        'format'  => '&paged=%#%',
                        'total'   => $pagination->total_pages,
                        'current' => $pagination->current_page,
                        'prev_text' => '‹',
                        'next_text' => '›',
                    ]);
                    ?>
                </nav>
            </div>
            <?php endif; ?>

        </section><!-- /.listings-results -->
    </div><!-- /.container.listings-layout -->

    <!-- ══════════════════════════════════════════════════════════
         FILTER DRAWER (mobile)
    ═══════════════════════════════════════════════════════════════ -->
    <div
        class="filter-drawer"
        id="filter-drawer"
        role="dialog"
        aria-modal="true"
        aria-label="<?php esc_attr_e('Filtros', 'vinspe'); ?>"
        aria-labelledby="filter-drawer-title"
        hidden
    >
        <div class="filter-drawer__backdrop" id="filter-drawer-backdrop"></div>
        <div class="filter-drawer__panel">
            <div class="filter-drawer__header">
                <h2 class="filter-drawer__title" id="filter-drawer-title">
                    <?php esc_html_e('Filtros', 'vinspe'); ?>
                    <?php if ($activeFilterCount > 0) : ?>
                        <span class="filter-drawer__count"><?php echo esc_html((string) $activeFilterCount); ?></span>
                    <?php endif; ?>
                </h2>
                <button type="button" class="filter-drawer__close btn-icon" id="filter-drawer-close" aria-label="<?php esc_attr_e('Fechar filtros', 'vinspe'); ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="filter-drawer__body">
                <!-- Form is moved here by JS on mobile; on desktop lives in sidebar -->
            </div>
        </div>
    </div>

</main>

<!-- JSON data for JS module -->
<script id="listings-data" type="application/json">
<?php echo wp_json_encode([
    'baseUrl'      => home_url('/videoclipes'),
    'restBase'     => rest_url('mvp/v1/music-videos'),
    'currentTab'   => $activeTab,
    'activeFilters' => array_filter($filters, static fn ($v) => $v !== '' && $v !== '0'),
    'pagination'   => [
        'total'       => $pagination->total,
        'total_pages' => $pagination->total_pages,
        'current_page'=> $pagination->current_page,
    ],
    'genres'    => array_map(static fn ($g) => ['slug' => $g->slug, 'name' => $g->name, 'term_id' => $g->term_id], $genres),
    'countries' => array_map(static fn ($c) => ['code' => $c->code, 'name' => $c->name_pt_br ?? $c->code], $countries),
    'perPage'     => 24,
    'totalLoaded' => count($musicVideos),
    // Pass user state so AJAX-rendered cards can show correct favorite/like state
    'userFavoriteIds' => $userFavoriteIds ?? [],
    'userLikedMvIds'  => array_values(array_map(
        static fn ($key) => (int) explode(':', $key)[1],
        array_filter(array_keys($userLikedObjects ?? []), static fn ($k) => str_starts_with($k, 'music_video:'))
    )),
], JSON_UNESCAPED_UNICODE); ?>
</script>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

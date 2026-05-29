<?php declare(strict_types=1);
/**
 * Template: Listagem de entidades (artistas / diretores / produtoras)
 */
get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';

$navLinks = [
    'artist'   => ['url' => vinspe_url('/artistas'),   'label' => vto('entity.artist_label', 'Artistas')],
    'director' => ['url' => vinspe_url('/diretores'),  'label' => vto('entity.director_label', 'Diretores')],
    'studio'   => ['url' => vinspe_url('/produtoras'), 'label' => vto('entity.studio_label', 'Produtoras')],
];
$mostActiveLabel = vto('entity.most_active', 'Mais ativos');
$byClipsLabel    = vto('entity.by_clips', 'por número de videoclipes');
$clipWord        = static fn(int $n) => $isEn ? ($n . ' clip' . ($n !== 1 ? 's' : '')) : ($n . ' clipe' . ($n !== 1 ? 's' : ''));
$searchPlaceholder = ($isEn ? 'Search ' : 'Buscar ') . strtolower($cfg['label']) . '…';
$noResultsLabel  = vto('entity.no_results', 'Nenhum resultado encontrado.');
$viewAllLabel    = vto('entity.view_all', 'Ver todos');
$prevLabel       = vto('ui.prev', 'Anterior');
$nextLabel       = vto('ui.next', 'Próxima');
$catalogLabel    = $isEn
    ? sprintf('%d %s catalogued', $total, strtolower($cfg['label']))
    : sprintf('%d %s catalogados', $total, strtolower($cfg['label']));
?>
<main id="main-content" class="site-main entity-list-page" tabindex="-1">

    <!-- ═══ HERO ═══ -->
    <div class="entity-list-hero">
        <div class="entity-list-hero__bg" aria-hidden="true"></div>
        <div class="container entity-list-hero__inner">
            <div class="entity-list-hero__copy">
                <p class="entity-list-hero__eyebrow"><?php echo esc_html($cfg['eyebrow']); ?></p>
                <h1 class="entity-list-hero__title"><?php echo esc_html($cfg['label']); ?></h1>
                <p class="entity-list-hero__sub"><?php echo esc_html($catalogLabel); ?></p>
            </div>
            <!-- Nav entre tipos -->
            <nav class="entity-type-nav" aria-label="<?php echo esc_attr(vto('people.explore_type', 'Tipo de entidade')); ?>">
                <?php foreach ($navLinks as $type => $link) : ?>
                <a href="<?php echo esc_url($link['url']); ?>" class="entity-type-nav__link<?php echo $type === $entityType ? ' is-active' : ''; ?>">
                    <?php echo esc_html($link['label']); ?>
                </a>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>

    <!-- ═══ DESTAQUES ═══ -->
    <?php if (!empty($topEntities)) : ?>
    <section class="container entity-list-top" aria-label="<?php echo esc_attr($mostActiveLabel); ?>">
        <div class="entity-list-top__header">
            <h2 class="entity-list-top__title"><?php echo esc_html($mostActiveLabel); ?></h2>
            <span class="entity-list-top__sub"><?php echo esc_html($byClipsLabel); ?></span>
        </div>
        <div class="entity-top-grid">
            <?php foreach ($topEntities as $i => $te) :
                $teUrl = home_url('/' . $cfg['url_prefix'] . '/' . $te->post_name);
            ?>
            <a href="<?php echo esc_url($teUrl); ?>" class="entity-top-card">
                <span class="entity-top-card__rank">#<?php echo $i + 1; ?></span>
                <div class="entity-top-card__info">
                    <strong class="entity-top-card__name"><?php echo esc_html($te->post_title); ?></strong>
                    <span class="entity-top-card__count"><?php echo esc_html($clipWord((int)$te->mv_count)); ?></span>
                </div>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="entity-top-card__arrow" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- ═══ BUSCA + GRID ═══ -->
    <div class="container entity-list-body">

        <!-- Busca -->
        <form class="entity-list-search" method="get" action="<?php echo esc_url($currentUrl); ?>" role="search">
            <div class="entity-list-search__wrap">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <input
                    type="search"
                    name="busca"
                    value="<?php echo esc_attr($search); ?>"
                    placeholder="<?php echo esc_attr($searchPlaceholder); ?>"
                    class="entity-list-search__input"
                    autocomplete="off"
                >
                <?php if ($search) : ?>
                <a href="<?php echo esc_url($currentUrl); ?>" class="entity-list-search__clear" aria-label="<?php echo esc_attr(vto('listings.clear_all', 'Limpar busca')); ?>">×</a>
                <?php endif; ?>
            </div>
            <?php if ($search) : ?>
            <p class="entity-list-search__result">
                <?php echo esc_html($isEn
                    ? sprintf('%d result%s for "%s"', $total, $total !== 1 ? 's' : '', $search)
                    : sprintf('%d resultado%s para "%s"', $total, $total !== 1 ? 's' : '', $search)); ?>
            </p>
            <?php endif; ?>
        </form>

        <!-- Grid -->
        <?php if (empty($entities)) : ?>
        <div class="entity-list-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            <p><?php echo esc_html($noResultsLabel); ?></p>
            <?php if ($search) : ?><a href="<?php echo esc_url($currentUrl); ?>" class="btn btn--outline btn--sm"><?php echo esc_html($viewAllLabel); ?></a><?php endif; ?>
        </div>
        <?php else : ?>
        <div class="entity-grid">
            <?php foreach ($entities as $post) :
                $data = $entityData[$post->ID];
                $initial = mb_strtoupper(mb_substr($post->post_title, 0, 1));
            ?>
            <a href="<?php echo esc_url($data['url']); ?>" class="entity-card">
                <!-- Avatar -->
                <div class="entity-card__avatar-wrap">
                    <?php if ($data['thumb']) : ?>
                    <img src="<?php echo esc_url($data['thumb']); ?>" alt="<?php echo esc_attr($post->post_title); ?>" width="80" height="80" class="entity-card__avatar" loading="lazy" decoding="async">
                    <?php else : ?>
                    <div class="entity-card__avatar entity-card__avatar--fallback" aria-hidden="true"><?php echo esc_html($initial); ?></div>
                    <?php endif; ?>
                    <?php if ($data['mv_count'] > 0) : ?>
                    <span class="entity-card__mv-count"><?php echo esc_html($data['mv_count']); ?></span>
                </div>
                <!-- Info -->
                <div class="entity-card__info">
                    <strong class="entity-card__name"><?php echo esc_html($post->post_title); ?></strong>
                    <?php if ($data['country']) : ?>
                    <span class="entity-card__country"><?php echo esc_html(strtoupper($data['country'])); ?></span>
                    <?php endif; ?>
                    <?php if ($data['bio']) : ?>
                    <p class="entity-card__bio"><?php echo esc_html(wp_trim_words($data['bio'], 12)); ?></p>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Paginação -->
        <?php if ($totalPages > 1) : ?>
        <nav class="entity-list-pagination" aria-label="<?php echo esc_attr(vto('listings.pagination', 'Paginação')); ?>">
            <?php if ($paged > 1) : ?>
            <a href="<?php echo esc_url(add_query_arg(['paged' => $paged - 1, 'busca' => $search ?: null], $currentUrl)); ?>" class="entity-list-pagination__btn">← <?php echo esc_html($prevLabel); ?></a>
            <?php endif; ?>
            <span class="entity-list-pagination__info"><?php echo esc_html(($isEn ? 'Page ' : 'Página ') . $paged . ($isEn ? ' of ' : ' de ') . $totalPages); ?></span>
            <?php if ($paged < $totalPages) : ?>
            <a href="<?php echo esc_url(add_query_arg(['paged' => $paged + 1, 'busca' => $search ?: null], $currentUrl)); ?>" class="entity-list-pagination__btn"><?php echo esc_html($nextLabel); ?> →</a>
            <?php endif; ?>
        </nav>
        <?php endif; ?>
        <?php endif; ?>

    </div>
</main>
<?php include get_template_directory() . '/templates/partials/footer.php'; get_footer(); ?>

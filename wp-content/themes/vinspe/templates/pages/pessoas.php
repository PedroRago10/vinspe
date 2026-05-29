<?php
declare(strict_types=1);
/**
 * Template: /pessoas — Artistas, Diretores e Produtoras unificados
 */
get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';
?>
<main id="main-content" class="site-main pessoas-page" tabindex="-1">

    <!-- ═══════════════ HERO ═══════════════ -->
    <div class="pessoas-hero">
        <div class="pessoas-hero__bg" aria-hidden="true"></div>
        <div class="container pessoas-hero__inner">
            <div class="pessoas-hero__copy">
                <p class="pessoas-hero__eyebrow"><?php echo esc_html(vto('people.eyebrow', 'Catálogo completo')); ?></p>
                <h1 class="pessoas-hero__title"><?php echo esc_html(vto('people.title', 'Pessoas por trás dos clipes')); ?></h1>
                <p class="pessoas-hero__sub">
                    <?php echo esc_html(vto('people.subtitle', 'Artistas, diretores e produtoras que fazem o universo do videoclipe acontecer.')); ?>
                </p>
            </div>

            <!-- Estatísticas gerais -->
            <div class="pessoas-hero__stats">
                <div class="pessoas-hero__stat">
                    <strong class="pessoas-hero__stat-num"><?php echo esc_html(number_format($counts['artistas'])); ?></strong>
                    <span class="pessoas-hero__stat-label"><?php echo esc_html(vto('people.tab_artists', 'Artistas')); ?></span>
                </div>
                <div class="pessoas-hero__stat-sep" aria-hidden="true"></div>
                <div class="pessoas-hero__stat">
                    <strong class="pessoas-hero__stat-num"><?php echo esc_html(number_format($counts['diretores'])); ?></strong>
                    <span class="pessoas-hero__stat-label"><?php echo esc_html(vto('people.tab_directors', 'Diretores')); ?></span>
                </div>
                <div class="pessoas-hero__stat-sep" aria-hidden="true"></div>
                <div class="pessoas-hero__stat">
                    <strong class="pessoas-hero__stat-num"><?php echo esc_html(number_format($counts['produtoras'])); ?></strong>
                    <span class="pessoas-hero__stat-label"><?php echo esc_html(vto('people.tab_studios', 'Produtoras')); ?></span>
                </div>
                <div class="pessoas-hero__stat-sep" aria-hidden="true"></div>
                <div class="pessoas-hero__stat">
                    <strong class="pessoas-hero__stat-num"><?php echo esc_html(number_format($totalPeople)); ?></strong>
                    <span class="pessoas-hero__stat-label"><?php echo esc_html(vto('people.total', 'Total')); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══════════════ BODY ═══════════════ -->
    <div class="pessoas-body">
        <div class="container pessoas-body__inner">

            <!-- ── Tabs + Busca ── -->
            <div class="pessoas-toolbar">
                <!-- Tabs -->
                <nav class="pessoas-tabs" aria-label="<?php echo esc_attr(vto('people.eyebrow', 'Tipo de pessoa')); ?>" role="tablist">
                    <?php foreach ($tabConfig as $key => $tc) : ?>
                    <a
                        href="<?php echo esc_url(add_query_arg(['tab' => $key, 'busca' => $search ?: null], $currentUrl)); ?>"
                        class="pessoas-tab<?php echo $key === $tab ? ' is-active' : ''; ?>"
                        role="tab"
                        aria-selected="<?php echo $key === $tab ? 'true' : 'false'; ?>"
                    >
                        <?php echo esc_html($tc['label']); ?>
                        <span class="pessoas-tab__count"><?php echo esc_html(number_format($counts[$key])); ?></span>
                    </a>
                    <?php endforeach; ?>
                </nav>

                <!-- Busca -->
                <form class="pessoas-search" method="get" action="<?php echo esc_url($currentUrl); ?>" role="search">
                    <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
                    <div class="pessoas-search__wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                        <input
                            type="search"
                            name="busca"
                            value="<?php echo esc_attr($search); ?>"
                            placeholder="<?php echo esc_attr(($isEn ? 'Search ' : 'Buscar ') . strtolower($cfg['label']) . '…'); ?>"
                            class="pessoas-search__input"
                            autocomplete="off"
                        >
                        <?php if ($search) : ?>
                        <a href="<?php echo esc_url(add_query_arg(['tab' => $tab], $currentUrl)); ?>" class="pessoas-search__clear" aria-label="<?php echo esc_attr(vto('listings.clear_all', 'Limpar busca')); ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Resultado da busca / descrição -->
            <div class="pessoas-context">
                <?php if ($search) : ?>
                <p class="pessoas-context__text">
                    <strong><?php echo esc_html($total); ?></strong>
                    <?php echo $isEn ? ('result' . ($total !== 1 ? 's' : '')) : ('resultado' . ($total !== 1 ? 's' : '')); ?>
                    <?php echo $isEn ? 'for' : 'para'; ?>
                    "<em><?php echo esc_html($search); ?></em>"
                    <?php echo $isEn ? 'in' : 'em'; ?> <?php echo esc_html(strtolower($cfg['label'])); ?>
                    &mdash; <a href="<?php echo esc_url(add_query_arg(['tab' => $tab], $currentUrl)); ?>" class="pessoas-context__reset"><?php echo esc_html(vto('people.context_reset', 'limpar')); ?></a>
                </p>
                <?php else : ?>
                <p class="pessoas-context__text"><?php echo esc_html($cfg['desc']); ?></p>
                <?php endif; ?>
            </div>

            <div class="pessoas-layout">

                <!-- ── MAIN: Grid ── -->
                <div class="pessoas-main">

                    <?php if (empty($entities)) : ?>
                    <div class="pessoas-empty">
                        <div class="pessoas-empty__icon" aria-hidden="true">
                            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                        </div>
                        <strong class="pessoas-empty__title"><?php echo esc_html(vto('people.empty_title', 'Nenhum resultado')); ?></strong>
                        <p class="pessoas-empty__sub"><?php echo esc_html(vto('people.empty_sub', 'Tente outro termo ou veja todos os')); ?> <?php echo esc_html(strtolower($cfg['label'])); ?>.</p>
                        <?php if ($search) : ?>
                        <a href="<?php echo esc_url(add_query_arg(['tab' => $tab], $currentUrl)); ?>" class="btn btn--outline btn--sm"><?php echo esc_html(vto('people.view_all', 'Ver todos')); ?></a>
                        <?php endif; ?>
                    </div>
                    <?php else : ?>

                    <div class="pessoas-grid">
                        <?php foreach ($entities as $post) :
                            $data    = $entityData[$post->ID];
                            $initial = mb_strtoupper(mb_substr($post->post_title, 0, 1, 'UTF-8'));
                            $clipWord = $isEn ? ('clip' . ($data['mv_count'] !== 1 ? 's' : '')) : ('clipe' . ($data['mv_count'] !== 1 ? 's' : ''));
                        ?>
                        <a href="<?php echo esc_url($data['url']); ?>" class="pessoa-card">
                            <!-- Avatar -->
                            <div class="pessoa-card__avatar-wrap">
                                <?php if ($data['thumb']) : ?>
                                <img src="<?php echo esc_url($data['thumb']); ?>" alt="<?php echo esc_attr($post->post_title); ?>" width="72" height="72" class="pessoa-card__avatar" loading="lazy" decoding="async">
                                <?php else : ?>
                                <div class="pessoa-card__avatar pessoa-card__avatar--fallback" aria-hidden="true"><?php echo esc_html($initial); ?></div>
                                <?php endif; ?>
                                <?php if ($data['mv_count'] > 0) : ?>
                                <span class="pessoa-card__badge" title="<?php echo esc_attr($data['mv_count'] . ' ' . $clipWord); ?>">
                                    <?php echo esc_html($data['mv_count']); ?>
                                </span>
                                <?php endif; ?>
                            </div>

                            <!-- Conteúdo -->
                            <div class="pessoa-card__content">
                                <strong class="pessoa-card__name"><?php echo esc_html($post->post_title); ?></strong>
                                <div class="pessoa-card__meta">
                                    <?php if ($data['country']) : ?>
                                    <span class="pessoa-card__country"><?php echo esc_html(strtoupper($data['country'])); ?></span>
                                    <?php endif; ?>
                                    <?php if ($data['mv_count'] > 0) : ?>
                                    <span class="pessoa-card__clips">
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                        <?php echo esc_html($data['mv_count'] . ' ' . $clipWord); ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($data['bio']) : ?>
                                <p class="pessoa-card__bio"><?php echo esc_html(wp_trim_words($data['bio'], 14)); ?></p>
                                <?php endif; ?>
                            </div>

                            <svg class="pessoa-card__arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </a>
                        <?php endforeach; ?>
                    </div>

                    <!-- Paginação -->
                    <?php if ($totalPages > 1) : ?>
                    <nav class="pessoas-pagination" aria-label="<?php echo esc_attr(vto('ui.page_of', 'Paginação')); ?>">
                        <?php if ($paged > 1) : ?>
                        <a href="<?php echo esc_url(add_query_arg(['tab' => $tab, 'paged' => $paged - 1, 'busca' => $search ?: null], $currentUrl)); ?>" class="pessoas-pagination__btn">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M19 12H5M12 5l-7 7 7 7"/></svg>
                            <?php echo esc_html(vto('ui.prev', 'Anterior')); ?>
                        </a>
                        <?php endif; ?>
                        <span class="pessoas-pagination__info">
                            <?php echo $isEn ? 'Page' : 'Página'; ?> <strong><?php echo esc_html($paged); ?></strong> <?php echo $isEn ? 'of' : 'de'; ?> <strong><?php echo esc_html($totalPages); ?></strong>
                        </span>
                        <?php if ($paged < $totalPages) : ?>
                        <a href="<?php echo esc_url(add_query_arg(['tab' => $tab, 'paged' => $paged + 1, 'busca' => $search ?: null], $currentUrl)); ?>" class="pessoas-pagination__btn">
                            <?php echo esc_html(vto('ui.next', 'Próxima')); ?>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </a>
                        <?php endif; ?>
                    </nav>
                    <?php endif; ?>

                    <?php endif; ?>
                </div><!-- /.pessoas-main -->

                <!-- ── SIDEBAR: Top 5 ── -->
                <?php if (!empty($topEntities)) : ?>
                <aside class="pessoas-sidebar" aria-label="<?php echo esc_attr(vto('people.most_active', 'Mais ativos')); ?>">
                    <div class="pessoas-sidebar__card">
                        <h2 class="pessoas-sidebar__title">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                            <?php echo esc_html(vto('people.most_active', 'Mais ativos')); ?>
                        </h2>
                        <p class="pessoas-sidebar__sub"><?php echo esc_html(vto('people.by_count', 'por número de videoclipes')); ?></p>
                        <ol class="pessoas-top-list">
                            <?php foreach ($topEntities as $i => $te) :
                            $teUrl = $isEn
                                    ? home_url('/en/' . $cfg['url_prefix'] . '/' . $te->post_name)
                                    : home_url('/' . $cfg['url_prefix'] . '/' . $te->post_name);
                                $clipWord2 = $isEn ? ('clip' . ($te->mv_count !== 1 ? 's' : '')) : ('clipe' . ($te->mv_count !== 1 ? 's' : ''));
                            ?>
                            <li class="pessoas-top-item">
                                <span class="pessoas-top-item__rank"><?php echo $i + 1; ?></span>
                                <div class="pessoas-top-item__info">
                                    <a href="<?php echo esc_url($teUrl); ?>" class="pessoas-top-item__name"><?php echo esc_html($te->post_title); ?></a>
                                    <span class="pessoas-top-item__count"><?php echo esc_html($te->mv_count . ' ' . $clipWord2); ?></span>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>

                    <!-- Atalhos -->
                    <div class="pessoas-sidebar__card pessoas-sidebar__shortcuts">
                        <h2 class="pessoas-sidebar__title">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                            <?php echo esc_html(vto('people.explore_type', 'Explorar por tipo')); ?>
                        </h2>
                        <nav class="pessoas-shortcuts" aria-label="<?php echo esc_attr(vto('people.explore_type', 'Atalhos por tipo')); ?>">
                            <?php foreach ($tabConfig as $key => $tc) : ?>
                            <a href="<?php echo esc_url(add_query_arg(['tab' => $key], $currentUrl)); ?>" class="pessoas-shortcut<?php echo $key === $tab ? ' is-active' : ''; ?>">
                                <span class="pessoas-shortcut__label"><?php echo esc_html($tc['label']); ?></span>
                                <span class="pessoas-shortcut__count"><?php echo esc_html(number_format($counts[$key])); ?></span>
                            </a>
                            <?php endforeach; ?>
                        </nav>
                    </div>
                </aside>
                <?php endif; ?>

            </div><!-- /.pessoas-layout -->
        </div>
    </div><!-- /.pessoas-body -->

</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; get_footer(); ?>

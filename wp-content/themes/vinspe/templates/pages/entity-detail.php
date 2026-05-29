<?php declare(strict_types=1);
/**
 * Template: Detalhe de entidade (artista / diretor / produtora)
 */
get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';

$initial = mb_strtoupper(mb_substr($entityName, 0, 1));
$collabLabel = $entityType === 'artist'
    ? vto('', $isEn ? 'Partner directors' : 'Diretores parceiros')
    : ($entityType === 'director'
        ? ($isEn ? 'Artists directed' : 'Artistas que dirigiu')
        : ($isEn ? 'Artists produced' : 'Artistas que produziu'));
$collabUrlPrefix = $isEn
    ? ($entityType === 'artist' ? 'director' : 'artist')
    : ($entityType === 'artist' ? 'diretor' : 'artista');
$videoclipesLabel = $isEn ? 'Music Videos' : 'Videoclipes';
$avgLabel         = $isEn ? 'Overall avg.' : 'Média geral';
$officialSite     = $isEn ? 'Official website' : 'Site oficial';
$inListsLabel     = $isEn ? 'Appears in lists' : 'Aparece nas listas';
$noMvsLabel       = $isEn ? 'No music videos catalogued yet.' : 'Nenhum videoclipe catalogado ainda.';
$contribuirLabel  = $isEn ? 'Submit a clip' : 'Contribuir com um clipe';
$clipWord         = static fn(int $n) => $isEn ? ($n . ' clip' . ($n !== 1 ? 's' : '')) : ($n . ' clipe' . ($n !== 1 ? 's' : ''));
?>
<main id="main-content" class="site-main entity-detail-page" tabindex="-1">

    <!-- ═══ HERO ═══ -->
    <div class="entity-hero">
        <div class="entity-hero__bg" aria-hidden="true">
            <?php if ($thumb) : ?>
            <img src="<?php echo esc_url($thumb); ?>" alt="" aria-hidden="true" class="entity-hero__bg-img">
            <?php endif; ?>
            <div class="entity-hero__bg-overlay"></div>
        </div>

        <div class="container entity-hero__inner">
            <!-- Breadcrumb -->
            <nav class="entity-hero__breadcrumb" aria-label="Navegação">
                <a href="<?php echo esc_url($cfg['list_url']); ?>"><?php echo esc_html($cfg['plural']); ?></a>
                <span aria-hidden="true">›</span>
                <span><?php echo esc_html($entityName); ?></span>
            </nav>

            <!-- Avatar + info -->
            <div class="entity-hero__profile">
                <div class="entity-hero__avatar-wrap">
                    <?php if ($thumb) : ?>
                    <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($entityName); ?>" width="120" height="120" class="entity-hero__avatar" loading="eager">
                    <?php else : ?>
                    <div class="entity-hero__avatar entity-hero__avatar--fallback" aria-hidden="true"><?php echo esc_html($initial); ?></div>
                    <?php endif; ?>
                </div>

                <div class="entity-hero__info">
                    <span class="entity-hero__type-badge"><?php echo esc_html($cfg['label']); ?></span>
                    <h1 class="entity-hero__name"><?php echo esc_html($entityName); ?></h1>

                    <div class="entity-hero__meta-row">
                        <?php if ($country) : ?>
                        <span class="entity-hero__meta-chip">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>
                            <?php echo esc_html(strtoupper($country)); ?>
                        </span>
                        <?php endif; ?>
                        <span class="entity-hero__meta-chip">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
                            <?php echo esc_html($mvCount . ($isEn ? (' music video' . ($mvCount !== 1 ? 's' : '')) : (' videoclipe' . ($mvCount !== 1 ? 's' : '')))); ?>
                        </span>
                        <?php if ($avgRating !== null && $mvCount > 0) : ?>
                        <span class="entity-hero__meta-chip entity-hero__meta-chip--rating">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                            <?php echo esc_html(number_format($avgRating, 1)); ?> média
                        </span>
                        <?php endif; ?>
                        <?php if ($website) : ?>
                        <a href="<?php echo esc_url($website); ?>" class="entity-hero__meta-chip entity-hero__meta-chip--link" target="_blank" rel="noopener noreferrer">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                            <?php echo esc_html($officialSite); ?>
                        </a>
                        <?php endif; ?>
                    </div>

                    <?php if ($bio) : ?>
                    <p class="entity-hero__bio"><?php echo esc_html(wp_trim_words($bio, 40)); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ STATS BAR ═══ -->
    <div class="entity-stats-bar">
        <div class="container entity-stats-bar__inner">
            <div class="entity-stat">
                <strong><?php echo esc_html($mvCount); ?></strong>
                <span><?php echo esc_html($videoclipesLabel); ?></span>
            </div>
            <?php if ($avgRating !== null && $mvCount > 0) : ?>
            <div class="entity-stat entity-stat--rating">
                <strong>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                    <?php echo esc_html(number_format($avgRating, 1)); ?>
                </strong>
                <span><?php echo esc_html($avgLabel); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($collabs)) : ?>
            <div class="entity-stat">
                <strong><?php echo count($collabs); ?></strong>
                <span><?php echo esc_html($collabLabel); ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="container entity-detail-body">
        <div class="entity-detail-layout">

            <!-- ═══ VIDEOCLIPES ═══ -->
            <section class="entity-videos" aria-labelledby="entity-videos-heading">
                <div class="entity-section-header">
                    <h2 id="entity-videos-heading" class="entity-section-title"><?php echo esc_html($videoclipesLabel); ?></h2>
                    <span class="entity-section-count"><?php echo esc_html($mvCount); ?></span>
                </div>

                <?php if (empty($mvRows)) : ?>
                <div class="entity-empty">
                    <p><?php echo esc_html($noMvsLabel); ?></p>
                    <a href="<?php echo esc_url(vinspe_url('/contribuir')); ?>" class="btn btn--primary btn--sm" data-spa-link><?php echo esc_html($contribuirLabel); ?></a>
                </div>
                <?php else : ?>
                <div class="grid grid--mv-cards entity-videos-grid">
                    <?php foreach ($mvRows as $mv) :
                        $thumb = $mv->thumb_large ?: $mv->thumb_original ?: '';
                        $mvUrl = vinspe_url('/videoclipe/' . $mv->slug);
                    ?>
                    <article class="video-card" itemscope itemtype="https://schema.org/MusicVideoObject">
                        <a class="video-card__thumb" href="<?php echo esc_url($mvUrl); ?>" tabindex="-1" aria-hidden="true">
                            <?php if ($thumb) : ?>
                            <img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async" width="320" height="180">
                            <?php else : ?>
                            <div class="video-card__thumb-fallback"></div>
                            <?php endif; ?>
                            <?php if ($mv->avg_rating > 0) : ?>
                            <span class="video-card__rating-badge">
                                <svg width="10" height="10" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                                <?php echo esc_html(number_format((float)$mv->avg_rating, 1)); ?>
                            </span>
                            <?php endif; ?>
                        </a>
                        <div class="video-card__body">
                            <?php if ($entityType !== 'artist' && !empty($mv->artist_name)) : ?>
                            <span class="video-card__artist" itemprop="byArtist"><?php echo esc_html($mv->artist_name); ?></span>
                            <?php endif; ?>
                            <a class="video-card__title" href="<?php echo esc_url($mvUrl); ?>" itemprop="name">
                                <?php echo esc_html($mv->title ?? ''); ?>
                            </a>
                            <?php if ($mv->release_year) : ?>
                            <span class="video-card__year"><?php echo esc_html((string)$mv->release_year); ?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <!-- ═══ SIDEBAR ═══ -->
            <aside class="entity-sidebar">

                <!-- Colaborações -->
                <?php if (!empty($collabs)) : ?>
                <div class="entity-sidebar-card">
                    <h3 class="entity-sidebar-card__title"><?php echo esc_html($collabLabel); ?></h3>
                    <ul class="entity-collab-list">
                        <?php foreach ($collabs as $collab) :
                            $collabUrl = $isEn
                                ? home_url('/en/' . $collabUrlPrefix . '/' . $collab->post_name)
                                : home_url('/' . $collabUrlPrefix . '/' . $collab->post_name);
                        ?>
                        <li class="entity-collab-item">
                            <a href="<?php echo esc_url($collabUrl); ?>" class="entity-collab-link">
                                <div class="entity-collab-avatar">
                                    <?php echo esc_html(mb_strtoupper(mb_substr($collab->post_title, 0, 1))); ?>
                                </div>
                                <div class="entity-collab-info">
                                    <span class="entity-collab-name"><?php echo esc_html($collab->post_title); ?></span>
                                    <span class="entity-collab-count"><?php echo esc_html($collab->collab_count . ' clipe' . ($collab->collab_count > 1 ? 's' : '')); ?></span>
                                </div>
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <!-- Aparece nas listas -->
                <?php if (!empty($inLists)) : ?>
                <div class="entity-sidebar-card">
                    <h3 class="entity-sidebar-card__title"><?php echo esc_html($inListsLabel); ?></h3>
                    <ul class="entity-list-items">
                        <?php foreach ($inLists as $list) :
                            $listUrl = home_url('/lista/' . $list->slug);
                        ?>
                        <li>
                            <a href="<?php echo esc_url($listUrl); ?>" class="entity-list-item-link">
                                <div class="entity-list-item-icon" aria-hidden="true">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                                </div>
                                <div class="entity-list-item-body">
                                    <span class="entity-list-item-title"><?php echo esc_html($list->title); ?></span>
                                    <span class="entity-list-item-meta"><?php echo esc_html($list->creator_name); ?> · <?php echo esc_html($clipWord((int)$list->item_count)); ?></span>
                                </div>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

            </aside>

        </div>
    </div>

</main>
<?php include get_template_directory() . '/templates/partials/footer.php'; get_footer(); ?>

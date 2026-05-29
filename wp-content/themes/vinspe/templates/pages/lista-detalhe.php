<?php

declare(strict_types=1);

/**
 * Template da página /lista/{slug}
 */

$canonicalUrl = home_url('/lista/' . esc_attr($list->slug ?? ''));
$ogTitle      = esc_attr(($list->title ?? '') . ' — Vinspe');
$ogDesc       = esc_attr(wp_trim_words($list->description ?? '', 20, '…'));

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';

if ($list->visibility === 'public') :
    // Injeta Open Graph
    add_action('wp_head', static function () use ($canonicalUrl, $ogTitle, $ogDesc, $list): void {
        echo '<meta property="og:title" content="' . $ogTitle . '">' . "\n";
        echo '<meta property="og:description" content="' . $ogDesc . '">' . "\n";
        echo '<meta property="og:url" content="' . esc_url($canonicalUrl) . '">' . "\n";
        if (!empty($list->thumbnail_url)) {
            echo '<meta property="og:image" content="' . esc_url($list->thumbnail_url) . '">' . "\n";
        }
    }, 5);
endif;

$colors  = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55'],['#1b1206','#d46b1f']];
$c       = $colors[(int)$list->id % 4];
$initial = $list->author_name ? mb_strtoupper(mb_substr($list->author_name, 0, 1)) : '?';
$profileUrl = vinspe_url('/perfil/' . ($list->author_slug ?? ''));
$isEn = vinspe_lang() === 'en';

$jsData = wp_json_encode([
    'listId'        => (int) $list->id,
    'listSlug'      => $list->slug ?? '',
    'isOwner'       => $isOwner,
    'isLoggedIn'    => $currentUserId > 0,
    'userLikedList' => $userLikedList,
    'userForked'    => $userForkedList,
    'apiBase'       => rest_url('mvp/v1'),
    'totalItems'    => $totalItems,
    'totalPages'    => $totalPages,
    'currentPage'   => $page,
    'shareUrl'      => home_url('/lista/' . ($list->slug ?? '')),
]);
?>
<script id="lista-detalhe-data" type="application/json"><?php echo $jsData; ?></script>

<main id="main-content" class="site-main lista-detalhe-page" tabindex="-1">

    <!-- ╔══════════════════════════════════════════════════════╗
         HERO — 2 colunas: info + cover visual
    ╚══════════════════════════════════════════════════════════╝ -->
    <div class="lista-detalhe__hero">
        <!-- Cover full-bleed blur de fundo -->
        <div class="lista-detalhe__hero-bg" aria-hidden="true">
            <?php if ($heroThumb) : ?><img src="<?php echo esc_url($heroThumb); ?>" alt="" aria-hidden="true"><?php endif; ?>
            <div class="lista-detalhe__hero-bg-overlay"></div>
        </div>

        <div class="container lista-detalhe__hero-layout">

            <!-- Coluna esquerda: metadados + ações ─────────── -->
            <div class="lista-detalhe__meta">
                <p class="lista-detalhe__eyebrow">
                    <?php if ($list->visibility === 'private') : ?>
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <?php echo esc_html($isEn ? 'Private list' : 'Lista privada'); ?>
                    <?php else : ?>
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                    <?php echo esc_html($isEn ? 'Public list' : 'Lista pública'); ?>                    <?php endif; ?>
                </p>

                <h1 class="lista-detalhe__title"><?php echo esc_html($list->title ?? ''); ?></h1>

                <?php if (!empty($list->description)) : ?>
                <p class="lista-detalhe__description"><?php echo esc_html($list->description); ?></p>
                <?php endif; ?>

                <!-- Stats em linha ─────────────── -->
                <div class="lista-detalhe__stats">
                    <span class="lista-detalhe__stat">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5z"/><polyline points="14 2 14 8 20 8"/></svg>
                        <?php echo esc_html(sprintf(_n('%d clipe', '%d clipes', $totalItems, 'vinspe'), $totalItems)); ?>
                    </span>
                    <?php if ($listAvgRating !== null) : ?>
                    <span class="lista-detalhe__stat lista-detalhe__stat--rating">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                        <?php echo esc_html(number_format($listAvgRating, 1)); ?> <?php echo esc_html($isEn ? 'avg.' : 'média'); ?>
                    </span>
                    <?php endif; ?>
                    <?php if ((int)($list->like_count ?? 0) > 0) : ?>
                    <span class="lista-detalhe__stat">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
                        <?php echo esc_html(number_format((int)$list->like_count)); ?>
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($list->created_at)) : ?>
                    <span class="lista-detalhe__stat">
                        <?php echo esc_html($ptbrDate((string)$list->created_at)); ?>
                    </span>
                    <?php endif; ?>
                </div>

                <!-- Autor ───────────────────────── -->
                <a href="<?php echo esc_url($profileUrl); ?>" class="lista-detalhe__author">
                    <?php if (!empty($list->author_avatar_url)) : ?>
                    <img src="<?php echo esc_url($list->author_avatar_url); ?>" alt="<?php echo esc_attr($list->author_name ?? ''); ?>" width="32" height="32" class="lista-detalhe__author-avatar">
                    <?php else : ?>
                    <span class="lista-detalhe__author-avatar lista-detalhe__author-avatar--fallback" aria-hidden="true"><?php echo esc_html($initial); ?></span>
                    <?php endif; ?>
                    <div class="lista-detalhe__author-info">
                        <span class="lista-detalhe__author-label"><?php echo esc_html($isEn ? 'by' : 'por'); ?></span>
                        <span class="lista-detalhe__author-name"><?php echo esc_html($list->author_name ?? ''); ?></span>
                    </div>
                </a>

                <!-- Ações ───────────────────────── -->
                <div class="lista-detalhe__actions-row">

                    <!-- Like -->
                    <button type="button"
                        class="lista-detalhe__action-btn lista-detalhe__action-btn--like<?php echo $userLikedList ? ' is-active' : ''; ?>"
                        id="hero-like-btn"
                        data-list-like="<?php echo esc_attr((string)$list->id); ?>"
                        aria-label="<?php esc_attr_e('Curtir esta lista', 'vinspe'); ?>"
                        aria-pressed="<?php echo $userLikedList ? 'true' : 'false'; ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="<?php echo $userLikedList ? 'currentColor' : 'none'; ?>" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
                        <span id="hero-like-count"><?php echo (int)($list->like_count ?? 0) > 0 ? esc_html(number_format((int)$list->like_count)) : ''; ?></span>
                    </button>

                    <!-- Compartilhar -->
                    <button type="button" class="lista-detalhe__action-btn" id="share-btn" aria-label="<?php esc_attr_e('Compartilhar', 'vinspe'); ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        <span><?php echo esc_html($isEn ? 'Share' : 'Compartilhar'); ?></span>
                    </button>

                    <?php if (!$isOwner && $currentUserId > 0) : ?>
                    <!-- Salvar (fork) -->
                    <button type="button"
                        class="lista-detalhe__action-btn<?php echo $userForkedList ? ' is-active' : ''; ?>"
                        id="fork-btn"
                        data-list-fork="<?php echo esc_attr((string)$list->id); ?>"
                        data-list-title="<?php echo esc_attr($list->title ?? ''); ?>"
                        aria-label="<?php esc_attr_e('Salvar uma cópia desta lista', 'vinspe'); ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                        <span><?php echo $userForkedList ? esc_html__('Salva', 'vinspe') : esc_html__('Salvar', 'vinspe'); ?></span>
                    </button>
                    <?php endif; ?>

                    <?php if ($isOwner) : ?>
                    <button type="button" class="lista-detalhe__action-btn" data-list-edit="<?php echo esc_attr((string)$list->id); ?>"
                            data-title="<?php echo esc_attr($list->title ?? ''); ?>"
                            data-description="<?php echo esc_attr($list->description ?? ''); ?>"
                            data-visibility="<?php echo esc_attr($list->visibility ?? 'public'); ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span><?php echo esc_html($isEn ? 'Edit' : 'Editar'); ?></span>
                    </button>
                    <button type="button" class="lista-detalhe__action-btn lista-detalhe__action-btn--danger"
                            data-list-delete="<?php echo esc_attr((string)$list->id); ?>"
                            data-list-title="<?php echo esc_attr($list->title ?? ''); ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                        <span><?php echo esc_html($isEn ? 'Delete' : 'Excluir'); ?></span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Coluna direita: cover mosaico ──────────────── -->
            <div class="lista-detalhe__cover-col" aria-hidden="true">
                <div class="lista-detalhe__cover">
                    <?php if (!empty($coverThumbs)) : ?>
                    <div class="lista-detalhe__cover-grid">
                        <?php foreach (array_slice($coverThumbs, 0, 4) as $i => $ct) : ?>
                        <div class="lista-detalhe__cover-cell">
                            <?php $th = $ct->thumb_large ?: $ct->thumb_original; ?>
                            <?php if ($th) : ?><img src="<?php echo esc_url($th); ?>" alt="" loading="lazy" decoding="async" width="320" height="180"><?php else : ?><div class="lista-detalhe__cover-placeholder" style="background:linear-gradient(135deg,<?php echo esc_attr($c[0]); ?>,<?php echo esc_attr($c[1]); ?>)"></div><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <?php for ($i = count($coverThumbs); $i < 4; $i++) : ?>
                        <div class="lista-detalhe__cover-cell lista-detalhe__cover-cell--empty" style="background:linear-gradient(135deg,<?php echo esc_attr($c[0]); ?>,<?php echo esc_attr($c[1]); ?>)"></div>
                        <?php endfor; ?>
                    </div>
                    <?php else : ?>
                    <div class="lista-detalhe__cover-fallback" style="background:linear-gradient(135deg,<?php echo esc_attr($c[0]); ?> 0%,<?php echo esc_attr($c[1]); ?> 100%)"></div>
                    <?php endif; ?>
                    <div class="lista-detalhe__cover-overlay"></div>
                </div>
            </div>

        </div><!-- /.container -->
    </div><!-- /.lista-detalhe__hero -->

    <!-- ╔══════════════════════════════════════════════════════╗
         BODY — 2 colunas: items + sidebar social
    ╚══════════════════════════════════════════════════════════╝ -->
    <div class="container lista-detalhe__body">
        <div class="lista-detalhe__layout">

            <!-- Ações do dono -->
            <?php if ($isOwner) : ?>
            <div class="lista-detalhe__owner-actions">
                <button type="button" class="btn btn--outline btn--sm" data-list-edit="<?php echo esc_attr((string)$list->id); ?>"
                        data-title="<?php echo esc_attr($list->title ?? ''); ?>"
                        data-description="<?php echo esc_attr($list->description ?? ''); ?>"
                        data-visibility="<?php echo esc_attr($list->visibility ?? 'public'); ?>">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    <?php echo esc_html($isEn ? 'Edit' : 'Editar'); ?>
                </button>
                <button type="button" class="btn btn--outline btn--sm btn--danger" data-list-delete="<?php echo esc_attr((string)$list->id); ?>" data-list-title="<?php echo esc_attr($list->title ?? ''); ?>">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                    <?php echo esc_html($isEn ? 'Delete' : 'Excluir'); ?>
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div><!-- /.lista-detalhe__hero -->

    <div class="container lista-detalhe__body">
        <div class="lista-detalhe__layout">
        <!-- ── Videoclipes ──────────────────────────────────── -->
        <section class="lista-detalhe__main" aria-labelledby="items-heading">
            <div class="lista-detalhe__tracks-header">
                <h2 id="items-heading" class="lista-detalhe__section-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                    <?php echo esc_html($isEn ? 'Music videos' : 'Videoclipes desta lista'); ?>
                    <?php if ($totalItems > 0) : ?><span class="lista-detalhe__count-badge"><?php echo esc_html((string)$totalItems); ?></span><?php endif; ?>
                </h2>
                <?php if (!empty($listItems) && $currentUserId > 0) : ?>
                <button type="button" class="lista-detalhe__add-all-btn btn btn--outline btn--sm" id="add-all-btn">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    <?php echo esc_html($isEn ? 'Add all' : 'Adicionar todos'); ?>                </button>
                <?php endif; ?>
            </div>

            <?php if (empty($listItems)) : ?>
            <div class="listas-empty">
                <p><?php echo esc_html($isEn ? 'This list has no music videos yet.' : 'Esta lista ainda não tem videoclipes.'); ?></p>
                <?php if ($isOwner) : ?><a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="btn btn--primary btn--sm"><?php echo esc_html($isEn ? 'Explore music videos' : 'Explorar videoclipes'); ?></a><?php endif; ?>
            </div>
            <?php else : ?>
            <ol class="lista-detalhe__tracks" id="lista-items-grid" aria-label="<?php echo esc_attr($isEn ? 'List items' : 'Itens da lista'); ?>">
                <?php foreach ($listItems as $idx => $mv) :
                    $mvUrl  = vinspe_url('/videoclipe/' . $mv->slug);
                    $thumb  = $mv->thumb_large ?: $mv->thumb_original ?: '';
                    $grads  = ['linear-gradient(135deg,#36070e,#bc1f2e)','linear-gradient(135deg,#090a16,#263a7e)','linear-gradient(135deg,#071711,#178a55)','linear-gradient(135deg,#1b1206,#d46b1f)'];
                    $grad   = $grads[(int)$mv->id % 4];
                    $absPos = ($page - 1) * $perPage + $idx + 1;
                ?>
                <li class="lista-detalhe__track" data-item-id="<?php echo esc_attr((string)$mv->item_id); ?>" data-mv-id="<?php echo esc_attr((string)$mv->id); ?>">
                    <div class="lista-detalhe__track-pos">
                        <span class="lista-detalhe__track-num" aria-hidden="true"><?php echo esc_html((string)$absPos); ?></span>
                        <a class="lista-detalhe__track-play-icon" href="<?php echo esc_url($mvUrl); ?>" tabindex="-1" aria-hidden="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                        </a>
                    </div>
                    <a class="lista-detalhe__track-thumb" href="<?php echo esc_url($mvUrl); ?>" tabindex="-1" aria-hidden="true">
                        <?php if ($thumb) : ?><img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async" width="80" height="45"><?php else : ?><div style="width:80px;height:45px;background:<?php echo esc_attr($grad); ?>;border-radius:6px;"></div><?php endif; ?>
                    </a>
                    <div class="lista-detalhe__track-info">
                        <a class="lista-detalhe__track-title" href="<?php echo esc_url($mvUrl); ?>"><?php echo esc_html($mv->title ?? ''); ?></a>
                        <span class="lista-detalhe__track-meta">
                            <?php if (!empty($mv->artist_name)) : ?><?php echo esc_html($mv->artist_name); ?><?php endif; ?>
                            <?php if (!empty($mv->release_year)) : ?> <span aria-hidden="true">·</span> <?php echo esc_html((string)$mv->release_year); ?><?php endif; ?>
                        </span>
                    </div>
                    <div class="lista-detalhe__track-right">
                        <?php if ($mv->avg_rating > 0) : ?>
                        <div class="lista-detalhe__track-score">
                            <svg width="10" height="10" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                            <?php echo esc_html(number_format((float)$mv->avg_rating, 1)); ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($currentUserId > 0) : ?>
                        <button type="button" class="lista-detalhe__track-action btn-list-add" data-list-add data-mv-id="<?php echo esc_attr((string)$mv->id); ?>" aria-label="<?php echo esc_attr(sprintf(__('Salvar %s em lista', 'vinspe'), $mv->title ?? '')); ?>">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        </button>
                        <?php endif; ?>
                        <?php if ($isOwner) : ?>
                        <button type="button" class="lista-detalhe__track-action lista-detalhe__track-remove" data-remove-item="<?php echo esc_attr((string)$mv->item_id); ?>" data-mv-id="<?php echo esc_attr((string)$mv->id); ?>" aria-label="<?php echo esc_attr(sprintf(__('Remover %s', 'vinspe'), $mv->title ?? '')); ?>">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        </button>
                        <?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php if ($totalPages > 1) : ?>
            <nav class="lista-detalhe__pagination" aria-label="<?php esc_attr_e('Paginação', 'vinspe'); ?>">
                <?php for ($p = 1; $p <= $totalPages; $p++) : ?>
                <a href="<?php echo esc_url(add_query_arg('paged', $p, $canonicalUrl)); ?>" class="lista-detalhe__page-btn<?php echo $p === $page ? ' is-active' : ''; ?>" <?php echo $p === $page ? 'aria-current="page"' : ''; ?>><?php echo esc_html((string)$p); ?></a>
                <?php endfor; ?>
            </nav>
            <?php endif; ?>
            <?php endif; ?>
        </section>

        <!-- ── Comentários inline (após tracks) ───────────── -->
        <?php if ($list->visibility === 'public') : ?>
        <section class="lista-detalhe__comments" aria-labelledby="comments-heading">
            <div class="lista-detalhe__comments-header">
                <h2 id="comments-heading" class="lista-detalhe__section-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    <?php echo esc_html($isEn ? 'Comments' : 'Comentários'); ?>
                    <?php if ($totalComments > 0) : ?><span class="lista-detalhe__count-badge"><?php echo esc_html(number_format($totalComments)); ?></span><?php endif; ?>
                </h2>
            </div>
            <?php if ($currentUserId > 0) : ?>
            <form class="lista-detalhe__comment-form" id="comment-form" novalidate>
                <?php $me = get_user_by('id', $currentUserId); $meInitial = $me ? mb_strtoupper(mb_substr($me->display_name, 0, 1)) : '?'; $meAvatar = (string)get_user_meta($currentUserId, 'vinspe_avatar_url', true); ?>
                <?php if ($meAvatar) : ?><img src="<?php echo esc_url($meAvatar); ?>" alt="" width="36" height="36" class="lista-detalhe__comment-avatar" loading="lazy"><?php else : ?><span class="lista-detalhe__comment-avatar lista-detalhe__comment-avatar--fallback"><?php echo esc_html($meInitial); ?></span><?php endif; ?>
                <div class="lista-detalhe__comment-input-wrap">
                    <textarea id="comment-body" name="body" class="lista-detalhe__comment-textarea" rows="3" maxlength="1000" placeholder="<?php echo esc_attr($isEn ? 'Write a comment about this list...' : 'Escreva um comentário sobre esta lista...'); ?>" required></textarea>
                    <div class="lista-detalhe__comment-form-footer">
                        <span class="lista-detalhe__comment-chars" id="comment-chars">0/1000</span>
                        <button type="submit" class="btn btn--primary btn--sm"><?php echo esc_html($isEn ? 'Comment' : 'Comentar'); ?></button>
                    </div>
                </div>
            </form>
            <?php else : ?>
            <div class="lista-detalhe__comment-login">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span><a href="<?php echo esc_url(wp_login_url($canonicalUrl)); ?>"><?php echo esc_html($isEn ? 'Sign in' : 'Faça login'); ?></a> <?php echo esc_html($isEn ? 'to comment.' : 'para comentar.'); ?></span>
            </div>
            <?php endif; ?>
            <div class="lista-detalhe__comments-list" id="comments-list" aria-live="polite">
                <?php foreach ($comments as $comment) : $cInitial = $comment->author_name ? mb_strtoupper(mb_substr($comment->author_name, 0, 1)) : '?'; $cProfile = vinspe_url('/perfil/' . ($comment->author_slug ?? '')); $isCommentOwner = $currentUserId > 0 && ((int)$comment->user_id === $currentUserId || $isOwner); ?>
                <article class="lista-detalhe__comment" data-comment-id="<?php echo esc_attr((string)$comment->id); ?>">
                    <a href="<?php echo esc_url($cProfile); ?>" class="lista-detalhe__comment-avatar-link" tabindex="-1" aria-hidden="true">
                        <?php if (!empty($comment->author_avatar_url)) : ?><img src="<?php echo esc_url($comment->author_avatar_url); ?>" alt="<?php echo esc_attr($comment->author_name ?? ''); ?>" width="36" height="36" class="lista-detalhe__comment-avatar"><?php else : ?><span class="lista-detalhe__comment-avatar lista-detalhe__comment-avatar--fallback"><?php echo esc_html($cInitial); ?></span><?php endif; ?>
                    </a>
                    <div class="lista-detalhe__comment-content">
                        <div class="lista-detalhe__comment-header">
                            <a href="<?php echo esc_url($cProfile); ?>" class="lista-detalhe__comment-author"><?php echo esc_html($comment->author_name ?? ''); ?></a>
                            <time class="lista-detalhe__comment-time" datetime="<?php echo esc_attr($comment->created_at ?? ''); ?>"><?php echo esc_html($ptbrAgo((string)($comment->created_at ?? ''))); ?></time>
                            <?php if ($isCommentOwner) : ?>
                            <button type="button" class="lista-detalhe__comment-delete" data-delete-comment="<?php echo esc_attr((string)$comment->id); ?>" aria-label="<?php esc_attr_e('Excluir comentário', 'vinspe'); ?>">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                            </button>
                            <?php endif; ?>
                        </div>
                        <p class="lista-detalhe__comment-body"><?php echo nl2br(esc_html($comment->body ?? '')); ?></p>
                    </div>
                </article>
                <?php endforeach; ?>
                <?php if (empty($comments)) : ?><p class="lista-detalhe__no-comments"><?php echo esc_html($isEn ? 'No comments yet. Be the first!' : 'Ainda sem comentários. Seja o primeiro!'); ?></p><?php endif; ?>
            </div>
            <?php if ($totalComments > count($comments)) : ?>
            <button type="button" class="btn btn--outline btn--sm" id="load-more-comments" data-page="2"><?php echo esc_html($isEn ? 'Load more comments' : 'Carregar mais comentários'); ?></button>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        </section><!-- /.lista-detalhe__main -->

        <!-- ── Sidebar social ──────────────────────────────── -->
        <aside class="lista-detalhe__sidebar">
            <?php if (!empty($otherLists)) :
                // Fetch cover thumbs for other lists
                $otherIds = array_column($otherLists, 'id');
                $otherCoverMap = [];
                if (!empty($otherIds)) {
                    $phOther = implode(',', array_fill(0, count($otherIds), '%d'));
                    $otherRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT pi.playlist_id, mv.thumb_large, mv.thumb_original FROM {$prefix}mv_playlist_items pi INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id WHERE pi.playlist_id IN ({$phOther}) ORDER BY pi.playlist_id, pi.position ASC",
                        ...$otherIds
                    )) ?: [];
                    foreach ($otherRows as $or) {
                        $opid = (int)$or->playlist_id;
                        if (!isset($otherCoverMap[$opid])) $otherCoverMap[$opid] = [];
                        if (count($otherCoverMap[$opid]) < 1) $otherCoverMap[$opid][] = $or->thumb_large ?: $or->thumb_original ?: '';
                    }
                }
            ?>
            <section class="lista-detalhe__sidebar-card" aria-labelledby="other-lists-heading">
                <h3 id="other-lists-heading" class="lista-detalhe__sidebar-title">
                    <?php echo esc_html(sprintf(__('Mais de %s', 'vinspe'), $list->author_name ?? '')); ?>
                </h3>
                <div class="lista-detalhe__other-lists">
                    <?php foreach ($otherLists as $ol) : $olUrl = vinspe_url('/lista/' . $ol->slug); $olThumb = $otherCoverMap[(int)$ol->id][0] ?? ''; ?>
                    <a href="<?php echo esc_url($olUrl); ?>" class="lista-detalhe__other-list-item">
                        <div class="lista-detalhe__other-thumb">
                            <?php if ($olThumb) : ?><img src="<?php echo esc_url($olThumb); ?>" alt="" loading="lazy" decoding="async" width="56" height="32"><?php else : ?><div style="width:56px;height:32px;background:linear-gradient(135deg,<?php echo esc_attr($c[0]); ?>,<?php echo esc_attr($c[1]); ?>);border-radius:5px;"></div><?php endif; ?>
                        </div>
                        <div class="lista-detalhe__other-info">
                            <span class="lista-detalhe__other-title"><?php echo esc_html($ol->title ?? ''); ?></span>
                            <span class="lista-detalhe__other-count"><?php echo esc_html(sprintf(_n('%d clipe', '%d clipes', (int)$ol->item_count, 'vinspe'), (int)$ol->item_count)); ?></span>
                        </div>
                    </a>
                    <?php endforeach; ?>
                    <a href="<?php echo esc_url($profileUrl); ?>" class="lista-detalhe__sidebar-see-all">
                        <?php echo esc_html($isEn ? 'View full profile' : 'Ver perfil completo'); ?>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
            </section>
            <?php endif; ?>

            <!-- Share card -->
            <div class="lista-detalhe__sidebar-card lista-detalhe__share-card">
                <h3 class="lista-detalhe__sidebar-title"><?php echo esc_html($isEn ? 'Share' : 'Compartilhar'); ?></h3>
                <div class="lista-detalhe__share-url">
                    <span class="lista-detalhe__share-url-text" id="share-url-text"><?php echo esc_html(home_url('/lista/' . ($list->slug ?? ''))); ?></span>
                    <button type="button" class="btn btn--outline btn--sm" id="share-copy-btn">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                        <?php echo esc_html($isEn ? 'Copy link' : 'Copiar link'); ?>
                    </button>
                </div>
            </div>
        </aside>

    </div><!-- /.lista-detalhe__layout -->
    </div><!-- /.container -->
</main>

<!-- Modal editar lista (injetado pelo JS via lista-page.js) -->
<div id="list-form-modal" class="vinspe-modal" hidden role="dialog" aria-modal="true" aria-labelledby="list-form-modal-title">
    <div class="vinspe-modal__backdrop" data-modal-close></div>
    <div class="vinspe-modal__dialog">
        <div class="vinspe-modal__header">
            <h2 id="list-form-modal-title" class="vinspe-modal__title">
                <?php echo esc_html($isEn ? 'Edit list' : 'Editar lista'); ?>
            </h2>
            <button type="button" class="vinspe-modal__close" data-modal-close aria-label="<?php esc_attr_e('Fechar', 'vinspe'); ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form id="list-form" class="vinspe-modal__body" novalidate>
            <input type="hidden" id="list-form-id" name="id">
            <div class="form-field">
                <label for="list-form-title" class="form-field__label"><?php echo esc_html($isEn ? 'Title' : 'Título'); ?> <span aria-hidden="true">*</span></label>
                <input type="text" id="list-form-title" name="title" class="form-field__input" maxlength="100" required autocomplete="off">
                <span class="form-field__error" id="list-form-title-error" role="alert"></span>
            </div>
            <div class="form-field">
                <label for="list-form-desc" class="form-field__label"><?php echo esc_html($isEn ? 'Description' : 'Descrição'); ?></label>
                <textarea id="list-form-desc" name="description" class="form-field__textarea" maxlength="500" rows="3"></textarea>
            </div>
            <div class="form-field">
                <span class="form-field__label"><?php echo esc_html($isEn ? 'Visibility' : 'Visibilidade'); ?></span>
                <div class="form-field__radio-group">
                    <label class="form-field__radio"><input type="radio" name="visibility" value="public"> <span><?php echo esc_html($isEn ? 'Public' : 'Pública'); ?></span></label>
                    <label class="form-field__radio"><input type="radio" name="visibility" value="private"> <span><?php echo esc_html($isEn ? 'Private' : 'Privada'); ?></span></label>
                </div>
            </div>
            <div class="vinspe-modal__footer">
                <button type="button" class="btn btn--outline" data-modal-close><?php echo esc_html($isEn ? 'Cancel' : 'Cancelar'); ?></button>
                <button type="submit" class="btn btn--primary" id="list-form-submit"><?php echo esc_html($isEn ? 'Save' : 'Salvar'); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

<?php

declare(strict_types=1);

/**
 * Template da página /listas
 */

// ── Listas em destaque para o hero
$heroFeatured = array_slice(
    array_filter($communityLists, static fn ($l) => !empty($coverMap[(int)$l->id])),
    0, 3
);
if (count($heroFeatured) < 3) {
    $heroFeatured = array_slice($communityLists, 0, 3);
}

// ── Thumbs para mosaico
$allBgThumbs = [];
foreach ($communityLists as $cl) {
    $pid = (int) $cl->id;
    if (!empty($coverMap[$pid])) {
        foreach ($coverMap[$pid] as $th) {
            if ($th !== '') $allBgThumbs[] = $th;
            if (count($allBgThumbs) >= 12) break 2;
        }
    }
}

// ── Criadores ativos
$heroCreators = [];
$seenUsers    = [];
foreach ($communityLists as $cl) {
    $uid = (string) ($cl->author_slug ?? '');
    if ($uid && !in_array($uid, $seenUsers, true)) {
        $heroCreators[] = $cl;
        $seenUsers[]    = $uid;
        if (count($heroCreators) >= 5) break;
    }
}

$jsData = wp_json_encode([
    'baseUrl'        => home_url('/listas'),
    'currentOrder'   => $order,
    'communityTotal' => $communityTotal,
    'feedTotal'      => $feedTotal,
    'isLoggedIn'     => $isLoggedIn,
    'currentUserId'  => $currentUserId,
    'createUrl'      => rest_url('mvp/v1/playlists'),
    'feedUrl'        => rest_url('mvp/v1/playlists/feed'),
    'communityUrl'   => rest_url('mvp/v1/playlists'),
    'myPlaylistsUrl' => rest_url('mvp/v1/users/me/playlists'),
]);

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';
?>

<script id="listas-data" type="application/json"><?php echo $jsData; ?></script>

<main id="main-content" class="site-main listas-page" tabindex="-1">

    <div class="listas-hero" aria-label="<?php esc_attr_e('Cabeçalho da página de listas', 'vinspe'); ?>">

        <div class="listas-hero__mosaic" aria-hidden="true">
            <?php foreach (array_slice($allBgThumbs, 0, 12) as $i => $bgThumb) : ?>
            <div class="listas-hero__mosaic-cell" style="--i:<?php echo esc_attr((string)$i); ?>">
                <img src="<?php echo esc_url($bgThumb); ?>" alt="" loading="eager" decoding="async">
            </div>
            <?php endforeach; ?>
            <div class="listas-hero__mosaic-overlay"></div>
        </div>

        <div class="container listas-hero__inner">

            <div class="listas-hero__copy">
                <p class="listas-hero__eyebrow">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                    <?php echo esc_html(vto('lists.eyebrow', 'Curadoria da comunidade')); ?>
                </p>

                <h1 class="listas-hero__title">
                    <?php echo $isEn ? 'Lists that' : esc_html__('Listas que', 'vinspe'); ?>
                    <span class="listas-hero__title-accent"><?php echo esc_html(vto('lists.title', 'definem gostos.')); ?></span>
                </h1>
                <p class="listas-hero__subtitle">
                    <?php echo esc_html(vto('lists.subtitle', 'Curadoria de quem realmente assiste. Cada lista é um ponto de vista.')); ?>
                </p>

                <?php if (!empty($heroCreators)) : ?>
                <div class="listas-hero__creators">
                    <div class="listas-hero__creators-avatars" aria-hidden="true">
                        <?php foreach ($heroCreators as $hc) :
                            $hcInitial = mb_strtoupper(mb_substr((string)($hc->author_name ?? '?'), 0, 1));
                            $hcAvatar  = (string)($hc->author_avatar_url ?? '');
                        ?>
                        <span class="listas-hero__creator-avatar">
                            <?php if ($hcAvatar) : ?><img src="<?php echo esc_url($hcAvatar); ?>" alt="<?php echo esc_attr((string)($hc->author_name ?? '')); ?>" width="28" height="28" loading="eager"><?php else : ?><span><?php echo esc_html($hcInitial); ?></span><?php endif; ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                    <p class="listas-hero__creators-label">
                        <?php
                        $totalCreators = count(array_unique(array_column($communityLists, 'author_slug')));
                        echo esc_html(sprintf(_n('%d curador ativo', '%d curadores ativos', $totalCreators, 'vinspe'), $totalCreators));
                        ?>
                    </p>
                </div>
                <?php endif; ?>

                <div class="listas-hero__stats">
                    <?php if ($communityTotal > 0) : ?>
                    <div class="listas-hero__stat">
                        <strong><?php echo esc_html(number_format($communityTotal)); ?></strong>
                        <span><?php echo esc_html(vto('lists.field_title', 'listas')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php
                    $totalClipes = (int) $wpdb->get_var("SELECT SUM(item_count) FROM {$wpdb->prefix}mv_playlists WHERE visibility = 'public'");
                    if ($totalClipes > 0) :
                    ?>
                    <div class="listas-hero__stat">
                        <strong><?php echo esc_html(number_format($totalClipes)); ?></strong>
                        <span><?php echo esc_html($isEn ? 'catalogued clips' : 'clipes catalogados'); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="listas-hero__actions">
                    <?php if ($isLoggedIn) : ?>
                    <button type="button" class="btn btn--primary listas-hero__cta-primary" data-list-create>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        <?php echo esc_html(vto('lists.create', 'Criar lista')); ?>
                    </button>
                    <?php else : ?>
                    <a href="<?php echo esc_url(wp_login_url(vinspe_url('/listas'))); ?>" class="btn btn--primary listas-hero__cta-primary">
                        <?php echo esc_html(vto('lists.signin_create', 'Entrar para criar')); ?>
                    </a>
                    <?php endif; ?>
                    <a href="#community-grid" class="btn listas-hero__cta-ghost">
                        <?php echo esc_html(vto('lists.explore', 'Explorar listas')); ?>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 19l7-7-7-7"/><path d="M5 12h14"/></svg>
                    </a>
                </div>
            </div>

            <?php if (!empty($heroFeatured)) : ?>
            <div class="listas-hero__featured" aria-label="<?php esc_attr_e('Listas em destaque', 'vinspe'); ?>">
                <?php foreach (array_slice($heroFeatured, 0, 3) as $fi => $fl) :
                    $flId     = (int) $fl->id;
                    $flSlug   = (string)($fl->slug ?? '');
                    $flUrl    = $flSlug ? home_url('/lista/' . $flSlug) : '#';
                    $flThumbs = $coverMap[$flId] ?? [];
                    $flColors = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55']];
                    $flC      = $flColors[$fi % 3];
                    $flCount  = (int)($fl->item_count ?? 0);
                    $flAuthor = (string)($fl->author_name ?? '');
                    $flDesc   = (string)($fl->description ?? '');
                    $flInitial = mb_strtoupper(mb_substr($flAuthor ?: '?', 0, 1));
                    $flAvatar  = (string)($fl->author_avatar_url ?? '');
                ?>
                <a href="<?php echo esc_url($flUrl); ?>"
                   class="listas-hero__featured-card listas-hero__featured-card--<?php echo esc_attr((string)$fi); ?>"
                   aria-label="<?php echo esc_attr(sprintf('%s — %s', (string)($fl->title ?? ''), $flAuthor)); ?>">
                    <div class="listas-hero__fc-cover">
                        <?php if (!empty($flThumbs[0])) : ?>
                        <img src="<?php echo esc_url($flThumbs[0]); ?>" alt="" loading="eager" decoding="async" class="listas-hero__fc-cover-img">
                        <?php else : ?>
                        <div class="listas-hero__fc-cover-fallback" style="background:linear-gradient(135deg,<?php echo esc_attr($flC[0]); ?>,<?php echo esc_attr($flC[1]); ?>)"></div>
                        <?php endif; ?>
                        <div class="listas-hero__fc-overlay"></div>
                        <span class="listas-hero__fc-count">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5z"/><polyline points="14 2 14 8 20 8"/></svg>
                            <?php echo esc_html(sprintf(_n('%d clipe', '%d clipes', $flCount, 'vinspe'), $flCount)); ?>
                        </span>
                    </div>
                    <div class="listas-hero__fc-body">
                        <p class="listas-hero__fc-title"><?php echo esc_html((string)($fl->title ?? '')); ?></p>
                        <?php if ($flDesc !== '') : ?>
                        <p class="listas-hero__fc-desc"><?php echo esc_html(wp_trim_words($flDesc, 10, '…')); ?></p>
                        <?php endif; ?>
                        <div class="listas-hero__fc-author">
                            <?php if ($flAvatar) : ?>
                            <img src="<?php echo esc_url($flAvatar); ?>" alt="" width="18" height="18" class="listas-hero__fc-author-avatar" loading="lazy">
                            <?php else : ?>
                            <span class="listas-hero__fc-author-fallback"><?php echo esc_html($flInitial); ?></span>
                            <?php endif; ?>
                            <span><?php echo esc_html($flAuthor); ?></span>
                        </div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        </div>

        <div class="listas-hero__bar">
            <div class="container listas-hero__bar-inner">
                <div class="listas-hero__search-wrap">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    <input type="search" id="listas-search" class="listas-hero__search" placeholder="<?php esc_attr_e('Buscar listas...', 'vinspe'); ?>" autocomplete="off">
                </div>
                <div class="listas-hero__order-pills">
                    <a href="<?php echo esc_url(add_query_arg('order', 'recent', vinspe_url('/listas'))); ?>"
                       class="listas-hero__order-pill<?php echo $order === 'recent' ? ' is-active' : ''; ?>">
                        <?php echo esc_html(vto('lists.order_recent', 'Recentes')); ?>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('order', 'popular', vinspe_url('/listas'))); ?>"
                       class="listas-hero__order-pill<?php echo $order === 'popular' ? ' is-active' : ''; ?>">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        <?php echo esc_html(vto('lists.order_popular', 'Mais populares')); ?>
                    </a>
                </div>
            </div>
        </div>

    </div>

    <div class="container listas-page__body">

        <?php if ($isLoggedIn && !empty($myLists)) : ?>
        <section class="listas-section" aria-labelledby="my-lists-heading">
            <div class="listas-section__header">
                <h2 id="my-lists-heading" class="listas-section__title">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <?php echo esc_html(vto('lists.my_lists', 'Minhas listas')); ?>
                </h2>
                <button type="button" class="btn btn--outline btn--sm" data-list-create><?php echo esc_html(vto('lists.new_list', '+ Nova lista')); ?></button>
            </div>
            <div class="listas-grid" id="my-lists-grid">
                <?php foreach ($myLists as $list) :
                    $thumbs    = $coverMap[(int)$list->id] ?? [];
                    $listUrl   = home_url('/lista/' . $list->slug);
                    $colors    = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55'],['#1b1206','#d46b1f']];
                    $c         = $colors[(int)$list->id % 4];
                    $isPrivate = $list->visibility === 'private';
                ?>
                <article class="list-card" data-list-id="<?php echo esc_attr((string)$list->id); ?>">
                    <a class="list-card__cover" href="<?php echo esc_url($listUrl); ?>">
                        <div class="list-card__cover-grid">
                            <?php for ($i = 0; $i < 4; $i++) : ?>
                            <?php if (!empty($thumbs[$i])) : ?>
                            <span class="list-card__cover-cell"><img src="<?php echo esc_url($thumbs[$i]); ?>" alt="" loading="lazy" decoding="async" width="180" height="100"></span>
                            <?php else : ?>
                            <span class="list-card__cover-cell list-card__cover-cell--empty" style="background:linear-gradient(135deg,<?php echo esc_attr($c[0]); ?>,<?php echo esc_attr($c[1]); ?>)"></span>
                            <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <span class="list-card__cover-overlay" aria-hidden="true"></span>
                        <?php if ($isPrivate) : ?>
                        <span class="list-card__badge list-card__badge--private">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <?php esc_html_e('Privada', 'vinspe'); ?>
                        </span>
                        <?php else : ?>
                        <span class="list-card__badge"><?php esc_html_e('curadoria', 'vinspe'); ?></span>
                        <?php endif; ?>
                    </a>
                    <div class="list-card__body">
                        <h3 class="list-card__title"><a href="<?php echo esc_url($listUrl); ?>"><?php echo esc_html($list->title); ?></a></h3>
                        <div class="list-card__owner-actions">
                            <a href="<?php echo esc_url($listUrl); ?>" class="list-card__cta"><?php esc_html_e('Abrir', 'vinspe'); ?></a>
                            <button type="button" class="list-card__action-btn" data-list-edit="<?php echo esc_attr((string)$list->id); ?>"
                                    data-title="<?php echo esc_attr($list->title); ?>"
                                    data-description="<?php echo esc_attr((string)($list->description ?? '')); ?>"
                                    data-visibility="<?php echo esc_attr($list->visibility ?? 'public'); ?>"
                                    aria-label="<?php esc_attr_e('Editar lista', 'vinspe'); ?>">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            </button>
                            <button type="button" class="list-card__action-btn list-card__action-btn--danger" data-list-delete="<?php echo esc_attr((string)$list->id); ?>" data-list-title="<?php echo esc_attr($list->title); ?>" aria-label="<?php esc_attr_e('Excluir lista', 'vinspe'); ?>">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                            </button>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($isLoggedIn && !empty($feedLists)) : ?>
        <section class="listas-section" aria-labelledby="feed-heading">
            <div class="listas-section__header">
                <h2 id="feed-heading" class="listas-section__title">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <?php echo esc_html(vto('lists.following', 'Quem você segue')); ?>
                </h2>
            </div>
            <div class="listas-grid" id="feed-grid" data-listas-feed data-total="<?php echo esc_attr((string)$feedTotal); ?>" data-loaded="<?php echo esc_attr((string)count($feedLists)); ?>">
                <?php foreach ($feedLists as $list) :
                    $thumbs  = $coverMap[(int)$list->id] ?? [];
                    $listUrl = home_url('/lista/' . $list->slug);
                    $colors  = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55'],['#1b1206','#d46b1f']];
                    $c       = $colors[(int)$list->id % 4];
                    $initial = $list->author_name ? mb_strtoupper(mb_substr($list->author_name, 0, 1)) : '?';
                    include get_template_directory() . '/templates/partials/list-card.php';
                endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="listas-section" aria-labelledby="community-heading">
            <div class="listas-section__header">
                <h2 id="community-heading" class="listas-section__title">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    <?php echo esc_html(vto('lists.community', 'Comunidade')); ?>
                </h2>
            </div>

            <div class="listas-grid" id="community-grid" aria-live="polite" data-listas-community data-total="<?php echo esc_attr((string)$communityTotal); ?>" data-loaded="<?php echo esc_attr((string)count($communityLists)); ?>">
                <?php if (empty($communityLists)) : ?>
                <div class="listas-empty">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                    <p><?php echo esc_html(vto('lists.empty', 'Nenhuma lista pública encontrada.')); ?></p>
                    <?php if ($isLoggedIn) : ?>
                    <button type="button" class="btn btn--primary btn--sm" data-list-create><?php echo esc_html(vto('lists.create', 'Criar lista')); ?></button>
                    <?php endif; ?>
                </div>
                <?php else : ?>
                    <?php foreach ($communityLists as $list) :
                        $thumbs  = $coverMap[(int)$list->id] ?? [];
                        $listUrl = home_url('/lista/' . $list->slug);
                        $colors  = [['#36070e','#bc1f2e'],['#090a16','#263a7e'],['#071711','#178a55'],['#1b1206','#d46b1f']];
                        $c       = $colors[(int)$list->id % 4];
                        $initial = $list->author_name ? mb_strtoupper(mb_substr($list->author_name, 0, 1)) : '?';
                        include get_template_directory() . '/templates/partials/list-card.php';
                    endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

    </div>
</main>

<!-- Modal criar/editar lista -->
<div id="list-form-modal" class="vinspe-modal" hidden role="dialog" aria-modal="true" aria-labelledby="list-form-modal-title">
    <div class="vinspe-modal__backdrop" data-modal-close></div>
    <div class="vinspe-modal__dialog">
        <div class="vinspe-modal__header">
            <h2 id="list-form-modal-title" class="vinspe-modal__title">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                <?php echo esc_html(vto('lists.modal_title', 'Nova lista')); ?>
            </h2>
            <button type="button" class="vinspe-modal__close" data-modal-close aria-label="<?php esc_attr_e('Fechar', 'vinspe'); ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form id="list-form" class="vinspe-modal__body" novalidate>
            <input type="hidden" id="list-form-id" name="id" value="">
            <div class="form-field">
                <label for="list-form-title" class="form-field__label"><?php echo esc_html(vto('lists.field_title', 'Título')); ?> <span aria-hidden="true">*</span></label>
                <input type="text" id="list-form-title" name="title" class="form-field__input" maxlength="100" required autocomplete="off" placeholder="<?php echo esc_attr(vto('lists.field_title_ph', 'Nome da lista...')); ?>">
                <span class="form-field__error" id="list-form-title-error" role="alert"></span>
            </div>
            <div class="form-field">
                <label for="list-form-desc" class="form-field__label"><?php echo esc_html(vto('lists.field_desc', 'Descrição')); ?></label>
                <textarea id="list-form-desc" name="description" class="form-field__textarea" maxlength="500" rows="3" placeholder="<?php echo esc_attr(vto('lists.field_desc_ph', 'Opcional — do que se trata esta lista?')); ?>"></textarea>
            </div>
            <div class="form-field">
                <span class="form-field__label"><?php echo esc_html(vto('lists.visibility', 'Visibilidade')); ?></span>
                <div class="form-field__radio-group">
                    <label class="form-field__radio">
                        <input type="radio" name="visibility" value="public" checked>
                        <span>
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/></svg>
                            <?php echo esc_html(vto('lists.public', 'Pública')); ?>
                        </span>
                    </label>
                    <label class="form-field__radio">
                        <input type="radio" name="visibility" value="private">
                        <span>
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <?php esc_html_e('Privada', 'vinspe'); ?>
                        </span>
                    </label>
                </div>
            </div>
            <div class="vinspe-modal__footer">
                <button type="button" class="btn btn--outline" data-modal-close><?php echo esc_html(vto('lists.cancel', 'Cancelar')); ?></button>
                <button type="submit" class="btn btn--primary" id="list-form-submit"><?php echo esc_html(vto('lists.submit', 'Criar lista')); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

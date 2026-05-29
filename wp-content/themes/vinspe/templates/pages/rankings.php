<?php

declare(strict_types=1);

/**
 * Rankings page — multi-dimensional editorial ranking + social layer.
 */

$ptbrAgo = static function (string $dt): string {
    if (!$dt) return '';
    $ts  = strtotime($dt);
    if (!$ts) return '';
    $ago = time() - $ts;
    $isEn = vinspe_lang() === 'en';
    if ($ago < 60)     return $isEn ? 'just now' : __('agora mesmo', 'vinspe');
    if ($ago < 3600)   return $isEn ? sprintf('%d min ago', max(1, intdiv($ago, 60))) : sprintf(__('há %d min', 'vinspe'), max(1, intdiv($ago, 60)));
    if ($ago < 86400)  return $isEn ? sprintf('%dh ago', intdiv($ago, 3600)) : sprintf(__('há %dh', 'vinspe'), intdiv($ago, 3600));
    if ($ago < 604800) return $isEn ? sprintf('%d days ago', intdiv($ago, 86400)) : sprintf(__('há %d dias', 'vinspe'), intdiv($ago, 86400));
    $m = [1=>'jan',2=>'fev',3=>'mar',4=>'abr',5=>'mai',6=>'jun',7=>'jul',8=>'ago',9=>'set',10=>'out',11=>'nov',12=>'dez'];
    return gmdate('j', $ts) . ' de ' . $m[(int)gmdate('n', $ts)] . ' de ' . gmdate('Y', $ts);
};

// Helper: ordinal em pt-BR
$ptbrOrdinal = static function (int $n): string {
    return $n . '°';
};

$loggedIn = is_user_logged_in();

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';
?>

<main id="main-content" class="site-main rankings-page" tabindex="-1">

    <!-- ╔══════════════════════════════════════════════════════════════════╗
         HERO — estatísticas vivas + filtros
    ╚══════════════════════════════════════════════════════════════════╝ -->
    <div class="rankings-page__hero">
        <div class="rankings-page__hero-bg" aria-hidden="true"></div>
        <div class="container rankings-page__hero-inner">

            <div class="rankings-page__hero-copy">
                <p class="rankings-page__eyebrow">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><defs><linearGradient id="eyebrow-grad" x1="4" y1="2" x2="20" y2="22" gradientUnits="userSpaceOnUse"><stop stop-color="#ffd166"/><stop offset="1" stop-color="#e08c0a"/></linearGradient></defs><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z" fill="url(#eyebrow-grad)"/></svg>
                    <?php echo esc_html(vto('rankings.eyebrow', 'Rankings da comunidade')); ?>
                </p>
                <h1 class="rankings-page__title"><?php echo esc_html(vto('rankings.title', 'Os melhores videoclipes, segundo quem assistiu.')); ?></h1>

                <div class="rankings-page__stats" aria-label="<?php esc_attr_e('Estatísticas', 'vinspe'); ?>">
                    <?php if ($totalReviews > 0) : ?>
                    <div class="rankings-hero-stat">
                        <strong><?php echo esc_html(number_format($totalReviews)); ?></strong>
                        <span><?php echo esc_html(vto('rankings.stat_reviews', 'avaliações')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($totalVideos > 0) : ?>
                    <div class="rankings-hero-stat">
                        <strong><?php echo esc_html(number_format($totalVideos)); ?></strong>
                        <span><?php echo esc_html(vto('rankings.stat_videos', 'videoclipes')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($topCritics)) : ?>
                    <div class="rankings-hero-stat">
                        <strong><?php echo esc_html(number_format(count($topCritics))); ?></strong>
                        <span><?php echo esc_html(vto('rankings.stat_critics', 'críticos ativos')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($lastActivity !== '') : ?>
                    <div class="rankings-hero-stat rankings-hero-stat--live">
                        <span class="rankings-live-dot" aria-hidden="true"></span>
                        <span><?php echo esc_html(sprintf(__('última atividade %s', 'vinspe'), $ptbrAgo($lastActivity))); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($loggedIn && $currentUserRank !== null) : ?>
                <div class="rankings-user-badge" aria-label="<?php esc_attr_e('Sua posição no ranking', 'vinspe'); ?>">
                    <div class="rankings-user-badge__rank">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><defs><linearGradient id="badge-grad" x1="4" y1="2" x2="20" y2="22" gradientUnits="userSpaceOnUse"><stop stop-color="#ffd166"/><stop offset="1" stop-color="#e08c0a"/></linearGradient></defs><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z" fill="url(#badge-grad)"/></svg>
                        <strong><?php echo esc_html($ptbrOrdinal($currentUserRank)); ?></strong>
                        <span><?php echo esc_html(vto('rankings.my_rank', 'no ranking de críticos')); ?></span>
                    </div>
                    <div class="rankings-user-badge__sep" aria-hidden="true"></div>
                    <div class="rankings-user-badge__stats">
                        <span><?php echo esc_html($isEn
                            ? sprintf('%d review%s', $currentUserReviews, $currentUserReviews !== 1 ? 's' : '')
                            : sprintf(_n('%d avaliação', '%d avaliações', $currentUserReviews, 'vinspe'), $currentUserReviews)); ?></span>
                        <?php if ($currentUserAvg !== null) : ?>
                        <span class="rankings-user-badge__avg">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                            <?php echo esc_html(number_format($currentUserAvg, 1)); ?> média dada
                        </span>
                        <?php endif; ?>
                    </div>
                    <a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="rankings-user-badge__cta">
                        <?php echo esc_html(vto('rankings.rate_more', 'Avaliar mais')); ?>
                        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
                <?php elseif (!$loggedIn) : ?>
                <div class="rankings-user-badge rankings-user-badge--guest">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span><?php echo esc_html(vto('rankings.signin_rank', 'Faça login para ver sua posição no ranking.')); ?></span>
                    <a href="<?php echo esc_url(wp_login_url(vinspe_url('/rankings'))); ?>" class="rankings-user-badge__cta"><?php echo esc_html(vto('rankings.signin', 'Entrar')); ?></a>
                </div>
                <?php endif; ?>
            </div>

            <!-- Filtros -->
            <form class="rankings-filters-bar" method="get" action="<?php echo esc_url(vinspe_url('/rankings')); ?>" aria-label="<?php esc_attr_e('Filtros', 'vinspe'); ?>">
                <div class="rankings-filters-bar__periods" role="group" aria-label="<?php esc_attr_e('Período', 'vinspe'); ?>">
                    <?php
                    $periods = ['all' => vto('rankings.period_all', 'Todos'), 'year' => vto('rankings.period_year', 'Ano'), 'month' => vto('rankings.period_month', 'Mês'), 'week' => vto('rankings.period_week', 'Semana')];
                    foreach ($periods as $pKey => $pLabel) :
                    $pUrl = add_query_arg(array_filter(['period' => $pKey !== 'all' ? $pKey : null, 'genre' => $genreSlug ?: null, 'country' => ($activeFilters['country'] ?? '') ?: null]), vinspe_url('/rankings'));
                    ?>
                    <a href="<?php echo esc_url($pUrl); ?>"
                       class="rankings-period-chip<?php echo $period === $pKey ? ' is-active' : ''; ?>"
                       <?php echo $period === $pKey ? 'aria-current="true"' : ''; ?>
                    ><?php echo esc_html($pLabel); ?></a>
                    <?php endforeach; ?>
                </div>

                <div class="rankings-filters-bar__selects">
                    <?php if (!empty($rankingGenres)) : ?>
                    <select name="genre" class="rankings-filter-select" onchange="this.form.submit()" aria-label="<?php esc_attr_e('Gênero', 'vinspe'); ?>">
                        <option value=""><?php echo esc_html(vto('rankings.genre', 'Gênero')); ?></option>
                        <?php foreach ($rankingGenres as $g) : ?>
                        <option value="<?php echo esc_attr($g->slug); ?>" <?php selected($genreSlug, $g->slug); ?>><?php echo esc_html($g->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>

                    <?php if (!empty($rankingCountries)) : ?>
                    <select name="country" class="rankings-filter-select" onchange="this.form.submit()" aria-label="<?php esc_attr_e('País', 'vinspe'); ?>">
                        <option value=""><?php echo esc_html(vto('rankings.country', 'País')); ?></option>
                        <?php foreach ($rankingCountries as $c) : ?>
                        <option value="<?php echo esc_attr($c->code); ?>" <?php selected(($activeFilters['country'] ?? ''), $c->code); ?>><?php echo esc_html($c->name_pt_br); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>

                    <?php if ($period !== 'all' || $genreSlug !== '' || !empty($activeFilters['country'])) : ?>
                    <a href="<?php echo esc_url(vinspe_url('/rankings')); ?>" class="rankings-filter-clear" aria-label="<?php esc_attr_e('Limpar filtros', 'vinspe'); ?>">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </a>
                    <?php endif; ?>
                </div>
            </form>

        </div>
    </div><!-- /.rankings-page__hero -->

    <div class="container rankings-page__body">

        <!-- ╔══════════════════════════════════════════════════════════════╗
             LAYOUT: dimensões (2/3) + coluna social (1/3)
        ╚══════════════════════════════════════════════════════════════╝ -->
        <div class="rankings-page__layout">

            <!-- Coluna principal: podium + cards -->
            <div class="rankings-page__main">

                <!-- ── PODIUM ── -->
                <?php if (!empty($podium)) : ?>
                <section class="rankings-podium" aria-labelledby="podium-heading">
                    <div class="rankings-podium__label-row">
                        <h2 id="podium-heading" class="rankings-section-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                            <?php echo esc_html(vto('rankings.podium', 'Pódio geral')); ?>
                        </h2>
                        <?php if ($period !== 'all') : ?>
                        <span class="rankings-section-period"><?php echo esc_html($periods[$period] ?? $period); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="rankings-podium__grid">
                        <?php
                        // Visual order: 2nd left, 1st center, 3rd right
                        $podiumVisualOrder = [1, 0, 2];
                        $podiumMedals = [
                            0 => ['label' => '1°', 'class' => 'gold'],
                            1 => ['label' => '2°', 'class' => 'silver'],
                            2 => ['label' => '3°', 'class' => 'bronze'],
                        ];
                        foreach ($podiumVisualOrder as $idx) :
                            if (!isset($podium[$idx])) continue;
                            $pMv    = $podium[$idx];
                            $thumb  = (string) ($pMv->thumb_large ?? $pMv->thumb_original ?? '');
                            $url    = vinspe_url('/videoclipe/' . (string) $pMv->slug);
                            $medal  = $podiumMedals[$idx];
                        ?>
                        <article class="rankings-podium__card rankings-podium__card--<?php echo esc_attr($medal['class']); ?>"
                                 aria-label="<?php echo esc_attr(sprintf('%s: %s', $medal['label'], (string) ($pMv->title ?? ''))); ?>">
                            <div class="rankings-podium__position" aria-hidden="true">
                                <span class="rankings-podium__medal rankings-podium__medal--<?php echo esc_attr($medal['class']); ?>"><?php echo esc_html($medal['label']); ?></span>
                            </div>
                            <a href="<?php echo esc_url($url); ?>" class="rankings-podium__thumb" tabindex="-1" aria-hidden="true">
                                <?php if ($thumb !== '') : ?>
                                <img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async">
                                <?php else : ?>
                                <div class="rankings-podium__placeholder"></div>
                                <?php endif; ?>
                                <div class="rankings-podium__overlay"></div>
                            </a>
                            <div class="rankings-podium__info">
                                <a href="<?php echo esc_url($url); ?>" class="rankings-podium__title"><?php echo esc_html((string) ($pMv->title ?? '')); ?></a>
                                <span class="rankings-podium__artist"><?php echo esc_html((string) ($pMv->artist_name ?? '')); ?></span>
                                <div class="rankings-podium__score">
                                    <strong><?php echo esc_html(number_format((float) ($pMv->avg_rating ?? 0), 1)); ?></strong>
                                    <span><?php echo esc_html($isEn
                                        ? sprintf('%d rev.', (int)($pMv->rating_count ?? 0))
                                        : sprintf(_n('%d av.', '%d av.', (int)($pMv->rating_count ?? 0), 'vinspe'), (int)($pMv->rating_count ?? 0))); ?></span>
                                </div>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <!-- ── 6 DIMENSION CARDS ── -->
                <section aria-labelledby="dimensions-heading">
                    <h2 id="dimensions-heading" class="rankings-section-label">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                        <?php echo esc_html(vto('rankings.by_dimension', 'Por dimensão')); ?>
                    </h2>

                    <div class="rankings-dimensions__grid">
                        <?php foreach ($dimensions as $dimKey => $dim) :
                            $rows = $rankingData[$dimKey] ?? [];
                            if (empty($rows)) continue;
                            $scoreField = $dimKey === 'em_alta' ? 'avg_rating' : $dimKey;
                        ?>
                        <div class="rankings-card" style="--dim-color: <?php echo esc_attr($dim['color']); ?>; --dim-glow: <?php echo esc_attr($dim['glow']); ?>; --dim-grad-from: <?php echo esc_attr($dim['gradient_from']); ?>; --dim-grad-to: <?php echo esc_attr($dim['gradient_to']); ?>">
                            <header class="rankings-card__header">
                                <span class="rankings-card__icon-wrap" aria-hidden="true">
                                    <?php echo $dim['icon']; ?>
                                </span>
                                <h3 class="rankings-card__title"><?php echo esc_html($dim['label']); ?></h3>
                                <?php if ($dimKey === 'em_alta') : ?>
                                <span class="rankings-card__badge">
                                    <span class="rankings-live-dot rankings-live-dot--sm" aria-hidden="true"></span>
                                    30d
                                </span>
                                <?php endif; ?>
                            </header>

                            <ol class="ranking-list ranking-list--compact rankings-card__list" aria-label="<?php echo esc_attr($dim['label']); ?>">
                                <?php foreach (array_slice($rows, 0, 5) as $pos => $mv) :
                                    $thumb = (string) ($mv->thumb_large ?? $mv->thumb_original ?? '');
                                    $mvUrl = vinspe_url('/videoclipe/' . (string) $mv->slug);
                                    $score = isset($mv->$scoreField) ? (float) $mv->$scoreField : 0.0;
                                ?>
                                <li class="ranking-item">
                                    <span class="ranking-item__pos"><?php echo esc_html((string) ($pos + 1)); ?></span>
                                    <a class="ranking-item__thumb" href="<?php echo esc_url($mvUrl); ?>"
                                       style="<?php echo $thumb ? 'background-image:url(' . esc_url($thumb) . ');background-size:cover;background-position:center;' : ''; ?>"
                                       tabindex="-1" aria-hidden="true">
                                        <?php if ($thumb !== '') : ?>
                                        <img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async" width="112" height="64">
                                        <?php endif; ?>
                                        <span class="ranking-thumb-play" aria-hidden="true">
                                            <svg width="8" height="8" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                                        </span>
                                    </a>
                                    <div class="ranking-item__info">
                                        <a class="ranking-item__title" href="<?php echo esc_url($mvUrl); ?>"><?php echo esc_html((string) ($mv->title ?? '')); ?></a>
                                        <span class="ranking-item__artist"><?php echo esc_html((string) ($mv->artist_name ?? '')); ?><?php if (!empty($mv->release_year)) : ?> · <?php echo esc_html((string) $mv->release_year); ?><?php endif; ?></span>
                                    </div>
                                    <div class="ranking-item__score">
                                        <span class="ranking-item__score-value rankings-card__score-val"><?php echo esc_html(number_format($score, 1)); ?></span>
                                        <span class="ranking-item__score-count"><?php echo esc_html((int) ($mv->rating_count ?? 0)); ?> av.</span>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ol>

                            <footer class="rankings-card__footer">
                                <a href="<?php echo esc_url(add_query_arg(['tab' => 'avaliados'], vinspe_url('/videoclipes'))); ?>" class="rankings-card__see-all">
                                    <?php echo esc_html(vto('rankings.see_more', 'Ver mais')); ?>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                                </a>
                            </footer>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </section>

            </div><!-- /.rankings-page__main -->

            <!-- ╔══════════════════════════════════════════════════════════╗
                 COLUNA SOCIAL
            ╚══════════════════════════════════════════════════════════╝ -->
            <aside class="rankings-page__social" aria-label="<?php esc_attr_e('Comunidade', 'vinspe'); ?>">

                <!-- Top críticos -->
                <?php if (!empty($topCritics)) : ?>
                <section class="rankings-social-card" aria-labelledby="critics-heading">
                    <header class="rankings-social-card__header">
                        <h2 id="critics-heading" class="rankings-social-card__title">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <?php echo esc_html(vto('rankings.top_critics', 'Top críticos')); ?>
                        </h2>
                        <span class="rankings-social-card__sub"><?php echo esc_html(vto('rankings.most_active', 'mais ativos')); ?></span>
                    </header>
                    <ol class="rankings-critics-list">
                        <?php foreach (array_slice($topCritics, 0, 8) as $ci => $critic) :
                            $avatar = (string) ($critic->avatar_url ?? '');
                            $initial = mb_strtoupper(mb_substr((string) $critic->display_name, 0, 1));
                            $profileUrl = vinspe_url('/perfil/' . (string) $critic->user_login);
                            $isMe       = $loggedIn && get_current_user_id() === (int) $critic->user_id;
                            $isFollowing = in_array((int) $critic->user_id, $currentUserFollowing, true);
                            $isMedal    = $ci < 3;
                        ?>
                        <li class="rankings-critic <?php echo $isMe ? 'rankings-critic--me' : ''; ?>" aria-label="<?php echo esc_attr(sprintf('%d. %s', $ci + 1, (string) $critic->display_name)); ?>">
                            <span class="rankings-critic__rank" aria-hidden="true"><?php echo esc_html((string) ($ci + 1)); ?></span>
                            <a href="<?php echo esc_url($profileUrl); ?>" class="rankings-critic__avatar-link" tabindex="-1" aria-hidden="true">
                                <?php if ($avatar !== '') : ?>
                                <img src="<?php echo esc_url($avatar); ?>" alt="<?php echo esc_attr((string) $critic->display_name); ?>" loading="lazy" decoding="async" width="36" height="36" class="rankings-critic__avatar">
                                <?php else : ?>
                                <span class="rankings-critic__avatar rankings-critic__avatar--fallback"><?php echo esc_html($initial); ?></span>
                                <?php endif; ?>
                            </a>
                            <div class="rankings-critic__info">
                                <a href="<?php echo esc_url($profileUrl); ?>" class="rankings-critic__name">
                                    <?php echo esc_html((string) $critic->display_name); ?>
                                    <?php if ($isMe) : ?><span class="rankings-critic__you-badge"><?php echo esc_html(vto('rankings.you_badge', 'você')); ?></span><?php endif; ?>
                                </a>
                                <span class="rankings-critic__meta">
                                    <?php echo esc_html($isEn
                                        ? sprintf('%d review%s', (int)$critic->review_count, (int)$critic->review_count !== 1 ? 's' : '')
                                        : sprintf(_n('%d avaliação', '%d avaliações', (int)$critic->review_count, 'vinspe'), (int)$critic->review_count)); ?>
                                    <?php if ((int)($critic->follower_count ?? 0) > 0) : ?>
                                    · <?php echo esc_html($isEn
                                        ? sprintf('%d follower%s', (int)$critic->follower_count, (int)$critic->follower_count !== 1 ? 's' : '')
                                        : sprintf(_n('%d seguidor', '%d seguidores', (int)$critic->follower_count, 'vinspe'), (int)$critic->follower_count)); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="rankings-critic__right">
                                <div class="rankings-critic__avg" title="<?php esc_attr_e('Média dada', 'vinspe'); ?>">
                                    <svg width="9" height="9" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                                    <?php echo esc_html(number_format((float) ($critic->avg_given ?? 0), 1)); ?>
                                </div>
                                <?php if ($loggedIn && !$isMe) : ?>
                                <button
                                    type="button"
                                    class="rankings-follow-btn<?php echo $isFollowing ? ' is-following' : ''; ?>"
                                    data-user-id="<?php echo esc_attr((string) $critic->user_id); ?>"
                                    data-action="<?php echo $isFollowing ? 'unfollow' : 'follow'; ?>"
                                    aria-label="<?php echo $isFollowing ? esc_attr(sprintf(__('Deixar de seguir %s', 'vinspe'), (string) $critic->display_name)) : esc_attr(sprintf(__('Seguir %s', 'vinspe'), (string) $critic->display_name)); ?>"
                                    aria-pressed="<?php echo $isFollowing ? 'true' : 'false'; ?>"
                                >
                                    <?php if ($isFollowing) : ?>
                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                    <span><?php echo esc_html(vto('action.following', 'Seguindo')); ?></span>
                                    <?php else : ?>
                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    <span><?php echo esc_html(vto('action.follow', 'Seguir')); ?></span>
                                    <?php endif; ?>
                                </button>
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
                <?php endif; ?>

                <!-- Atividade recente nas posições do ranking -->
                <?php if (!empty($recentActivity)) : ?>
                <section class="rankings-social-card" aria-labelledby="activity-heading">
                    <header class="rankings-social-card__header">
                        <h2 id="activity-heading" class="rankings-social-card__title">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                            <?php echo esc_html(vto('rankings.recent_act', 'Atividade recente')); ?>
                        </h2>
                        <span class="rankings-social-card__sub"><?php echo esc_html(vto('rankings.on_ranked', 'nos ranked')); ?></span>
                    </header>
                    <div class="rankings-activity-list">
                        <?php foreach ($recentActivity as $act) :
                            $actAvatar  = (string) ($act->author_avatar_url ?? '');
                            $actInitial = mb_strtoupper(mb_substr((string) $act->author_name, 0, 1));
                            $actProfileUrl = vinspe_url('/perfil/' . (string) $act->author_slug);
                            $actMvUrl   = vinspe_url('/videoclipe/' . (string) $act->mv_slug);
                            $actText    = wp_trim_words((string) ($act->review_text ?? ''), 12, '…');
                        ?>
                        <div class="rankings-activity-item">
                            <a href="<?php echo esc_url($actProfileUrl); ?>" class="rankings-activity-item__avatar-link">
                                <?php if ($actAvatar !== '') : ?>
                                <img src="<?php echo esc_url($actAvatar); ?>" alt="<?php echo esc_attr((string) $act->author_name); ?>" loading="lazy" decoding="async" width="32" height="32" class="rankings-activity-item__avatar">
                                <?php else : ?>
                                <span class="rankings-activity-item__avatar rankings-activity-item__avatar--fallback"><?php echo esc_html($actInitial); ?></span>
                                <?php endif; ?>
                            </a>
                            <div class="rankings-activity-item__content">
                                <p class="rankings-activity-item__text">
                                    <a href="<?php echo esc_url($actProfileUrl); ?>" class="rankings-activity-item__author"><?php echo esc_html((string) $act->author_name); ?></a>
                                    <?php echo esc_html(vto('rankings.reviewed', 'avaliou')); ?>
                                    <a href="<?php echo esc_url($actMvUrl); ?>" class="rankings-activity-item__mv"><?php echo esc_html((string) $act->mv_title); ?></a>
                                </p>
                                <?php if ($actText !== '') : ?>
                                <p class="rankings-activity-item__quote"><?php echo esc_html($actText); ?></p>
                                <?php endif; ?>
                                <div class="rankings-activity-item__meta">
                                    <span class="rankings-activity-item__rating">
                                        <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                                        <?php echo esc_html(number_format((float) ($act->rating ?? 0), 1)); ?>
                                    </span>
                                    <time class="rankings-activity-item__time" datetime="<?php echo esc_attr((string) $act->created_at); ?>">
                                        <?php echo esc_html($ptbrAgo((string) $act->created_at)); ?>
                                    </time>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <!-- CTA para avaliar -->
                <div class="rankings-cta-card">
                    <div class="rankings-cta-card__icon" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="cta-grad" x1="4" y1="2" x2="20" y2="22" gradientUnits="userSpaceOnUse"><stop stop-color="#ffd166"/><stop offset="1" stop-color="#e08c0a"/></linearGradient></defs><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z" fill="url(#cta-grad)"/></svg>
                    </div>
                    <p class="rankings-cta-card__title"><?php echo esc_html($isEn ? 'Shape the rankings' : 'Molde o ranking'); ?></p>
                    <p class="rankings-cta-card__text">
                        <?php echo esc_html($isEn
                            ? 'Every review you write counts. The more you rate, the more influential you become in the community.'
                            : 'Cada avaliação sua conta. Quanto mais você avalia, mais influente você se torna na comunidade.'); ?>
                    </p>
                    <div class="rankings-cta-card__actions">
                        <a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="btn btn--primary btn--sm">
                            <?php echo esc_html($isEn ? 'Explore and review' : 'Explorar e avaliar'); ?>
                        </a>
                        <?php if (!$loggedIn) : ?>
                        <a href="<?php echo esc_url(wp_login_url(vinspe_url('/rankings'))); ?>" class="btn btn--outline btn--sm">
                            <?php echo esc_html(vto('nav.signin', 'Entrar')); ?>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

            </aside><!-- /.rankings-page__social -->

        </div><!-- /.rankings-page__layout -->
    </div><!-- /.container -->

</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

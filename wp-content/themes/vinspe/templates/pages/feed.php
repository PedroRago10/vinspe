<?php

declare(strict_types=1);

/**
 * Template da página /feed — activity stream social
 */

$jsData = wp_json_encode([
    'isLoggedIn'     => $isLoggedIn,
    'currentUserId'  => $currentUserId,
    'apiBase'        => rest_url('mvp/v1'),
    'myFeedTotal'    => $myFeedTotal,
    'communityTotal' => $communityTotal,
    'followingCount' => $followingCount,
]);

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';
?>
<script id="feed-data" type="application/json"><?php echo $jsData; ?></script>

<main id="main-content" class="site-main feed-page" tabindex="-1">

    <!-- ── Hero minimal ────────────────────────────────── -->
    <div class="feed-hero">
        <div class="feed-hero__bg" aria-hidden="true"></div>
        <div class="container feed-hero__inner">
            <div class="feed-hero__copy">
                <h1 class="feed-hero__title"><?php echo esc_html(vto('feed.title', 'Feed')); ?></h1>
                <p class="feed-hero__sub">
                    <?php if ($isLoggedIn && $followingCount > 0) : ?>
                    <?php echo esc_html(sprintf($isEn ? 'Activity from %d people you follow.' : 'Atividade de %d pessoas que você segue.', $followingCount)); ?>
                    <?php elseif ($isLoggedIn) : ?>
                    <?php echo esc_html(vto('feed.sub_start', 'Siga pessoas para ver a atividade delas aqui.')); ?>
                    <?php else : ?>
                    <?php echo esc_html(vto('feed.sub_community', 'Atividade recente da comunidade Vinspe.')); ?>
                    <?php endif; ?>
                </p>
            </div>

            <!-- Stats da comunidade -->
            <div class="feed-hero__stats" aria-label="<?php esc_attr_e('Estatísticas', 'vinspe'); ?>">
                <div class="feed-hero__stat">
                    <strong><?php echo esc_html(number_format($communityStats['reviews'])); ?></strong>
                    <span><?php echo esc_html(vto('feed.stat_reviews', 'avaliações')); ?></span>
                </div>
                <div class="feed-hero__stat">
                    <strong><?php echo esc_html(number_format($communityStats['videos'])); ?></strong>
                    <span><?php echo esc_html(vto('feed.stat_videos', 'videoclipes')); ?></span>
                </div>
                <div class="feed-hero__stat">
                    <strong><?php echo esc_html(number_format($communityStats['users'])); ?></strong>
                    <span><?php echo esc_html(vto('feed.stat_critics', 'críticos')); ?></span>
                </div>
                <div class="feed-hero__stat">
                    <strong><?php echo esc_html(number_format($communityStats['playlists'])); ?></strong>
                    <span><?php echo esc_html(vto('feed.stat_lists', 'listas')); ?></span>
                </div>
            </div>

            <!-- Tabs -->
            <div class="feed-tabs" role="tablist" aria-label="<?php esc_attr_e('Tipo de feed', 'vinspe'); ?>">
                <?php if ($isLoggedIn) : ?>
                <button type="button" class="feed-tab is-active" data-feed-tab="following" role="tab" aria-selected="true">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <?php echo esc_html(vto('feed.tab_following', 'Seguindo')); ?>
                    <?php if ($myFeedTotal > 0) : ?><span class="feed-tab__count"><?php echo esc_html(number_format($myFeedTotal)); ?></span><?php endif; ?>
                </button>
                <?php endif; ?>
                <button type="button" class="feed-tab<?php echo !$isLoggedIn ? ' is-active' : ''; ?>" data-feed-tab="community" role="tab" aria-selected="<?php echo !$isLoggedIn ? 'true' : 'false'; ?>">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    <?php echo esc_html(vto('feed.tab_community', 'Comunidade')); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- ── Layout principal ────────────────────────────── -->
    <div class="container feed-layout">

        <!-- Stream de atividades -->
        <div class="feed-stream">

            <!-- Panel: Seguindo -->
            <?php if ($isLoggedIn) : ?>
            <div class="feed-panel is-active" id="panel-following" role="tabpanel">
                <?php if ($followingCount === 0) : ?>
                <!-- Onboarding: não segue ninguém ainda -->
                <div class="feed-onboarding">
                    <div class="feed-onboarding__icon" aria-hidden="true">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                    </div>
                    <h2 class="feed-onboarding__title"><?php echo esc_html(vto('feed.empty_title', 'Seu feed está vazio')); ?></h2>
                    <p class="feed-onboarding__text">
                        <?php echo esc_html(vto('feed.empty_text', 'Siga críticos para ver as avaliações, listas e favoritos deles aqui em tempo real.')); ?>
                    </p>
                    <?php if (!empty($suggestedUsers)) : ?>
                    <div class="feed-onboarding__suggestions">
                        <p class="feed-onboarding__suggestions-label"><?php echo esc_html(vto('feed.start_following', 'Comece seguindo:')); ?></p>
                        <?php foreach (array_slice($suggestedUsers, 0, 3) as $su) :
                            $suInitial = mb_strtoupper(mb_substr($su->display_name, 0, 1));
                            $suAvatar  = (string)($su->avatar_url ?? '');
                            $suUrl     = vinspe_url('/perfil/' . $su->user_login);
                        ?>
                        <div class="feed-onboarding__suggestion-item" data-user-id="<?php echo esc_attr((string)$su->ID); ?>">
                            <a href="<?php echo esc_url($suUrl); ?>" class="feed-onboarding__suggestion-avatar-link">
                                <?php if ($suAvatar) : ?><img src="<?php echo esc_url($suAvatar); ?>" alt="" width="40" height="40" loading="lazy"><?php else : ?><span><?php echo esc_html($suInitial); ?></span><?php endif; ?>
                            </a>
                            <div class="feed-onboarding__suggestion-info">
                                <a href="<?php echo esc_url($suUrl); ?>"><?php echo esc_html($su->display_name); ?></a>
                                <span><?php echo esc_html(sprintf(_n('%d avaliação', '%d avaliações', (int)$su->review_count, 'vinspe'), (int)$su->review_count)); ?></span>
                            </div>
                            <button type="button" class="feed-follow-btn" data-follow-user="<?php echo esc_attr((string)$su->ID); ?>" aria-pressed="false">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                <?php echo esc_html(vto('action.follow', 'Seguir')); ?>
                            </button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(vinspe_url('/rankings')); ?>" class="btn btn--outline btn--sm">
                        <?php echo esc_html(vto('feed.view_critics', 'Ver críticos no ranking')); ?>
                    </a>
                </div>
                <?php elseif (empty($myFeedItems)) : ?>
                <div class="feed-empty">
                    <div class="feed-empty__icon">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    </div>
                    <p class="feed-empty__title"><?php echo esc_html(vto('feed.nothing_yet', 'Nada por aqui ainda')); ?></p>
                    <p class="feed-empty__text"><?php echo esc_html(vto('feed.nothing_text', 'Quando as pessoas que você segue avaliarem ou criarem listas, aparecerá aqui.')); ?></p>
                </div>
                <?php else : ?>
                <div class="feed-stream__list" id="feed-following-list"
                     data-feed-type="following"
                     data-total="<?php echo esc_attr((string)$myFeedTotal); ?>"
                     data-loaded="<?php echo esc_attr((string)count($myFeedItems)); ?>"
                     aria-live="polite">
                    <?php foreach ($myFeedItems as $item) :
                        include get_template_directory() . '/templates/partials/feed-activity-card.php';
                    endforeach; ?>
                </div>
                <?php if ($myFeedTotal > count($myFeedItems)) : ?>
                <div class="feed-load-trigger" id="feed-following-sentinel" aria-hidden="true"></div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Panel: Comunidade -->
            <div class="feed-panel<?php echo !$isLoggedIn ? ' is-active' : ''; ?>" id="panel-community" role="tabpanel">
                <?php if (empty($communityItems)) : ?>
                <div class="feed-empty">
                    <p class="feed-empty__title"><?php echo esc_html(vto('feed.silent', 'A comunidade ainda está em silêncio')); ?></p>
                    <a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="btn btn--primary btn--sm"><?php echo esc_html(vto('feed.be_first', 'Ser o primeiro a avaliar')); ?></a>
                </div>
                <?php else : ?>
                <div class="feed-stream__list" id="feed-community-list"
                     data-feed-type="community"
                     data-total="<?php echo esc_attr((string)$communityTotal); ?>"
                     data-loaded="<?php echo esc_attr((string)count($communityItems)); ?>"
                     aria-live="polite">
                    <?php foreach ($communityItems as $item) :
                        include get_template_directory() . '/templates/partials/feed-activity-card.php';
                    endforeach; ?>
                </div>
                <?php if ($communityTotal > count($communityItems)) : ?>
                <div class="feed-load-trigger" id="feed-community-sentinel" aria-hidden="true"></div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

        </div><!-- /.feed-stream -->

        <!-- Sidebar -->
        <aside class="feed-sidebar">

            <!-- Sugestões de quem seguir -->
            <?php if (!empty($suggestedUsers)) : ?>
            <section class="feed-sidebar-card" aria-labelledby="suggestions-heading">
                <header class="feed-sidebar-card__header">
                    <h2 id="suggestions-heading" class="feed-sidebar-card__title">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                        <?php echo esc_html(vto('feed.who_to_follow', 'Quem seguir')); ?>
                    </h2>
                </header>
                <ul class="feed-suggest-list">
                    <?php foreach ($suggestedUsers as $su) :
                        $suInitial    = mb_strtoupper(mb_substr($su->display_name, 0, 1));
                        $suAvatar     = (string)($su->avatar_url ?? '');
                        $suProfileUrl = vinspe_url('/perfil/' . $su->user_login);
                        $isFollowing  = in_array((int)$su->ID, $alreadyFollowing, true);
                    ?>
                    <li class="feed-suggest-item" data-user-id="<?php echo esc_attr((string)$su->ID); ?>">
                        <a href="<?php echo esc_url($suProfileUrl); ?>" class="feed-suggest-item__avatar-link" tabindex="-1" aria-hidden="true">
                            <?php if ($suAvatar) : ?>
                            <img src="<?php echo esc_url($suAvatar); ?>" alt="" width="38" height="38" class="feed-suggest-item__avatar" loading="lazy">
                            <?php else : ?>
                            <span class="feed-suggest-item__avatar feed-suggest-item__avatar--fallback"><?php echo esc_html($suInitial); ?></span>
                            <?php endif; ?>
                        </a>
                        <div class="feed-suggest-item__info">
                            <a href="<?php echo esc_url($suProfileUrl); ?>" class="feed-suggest-item__name"><?php echo esc_html($su->display_name); ?></a>
                            <span class="feed-suggest-item__meta">
                                <?php echo esc_html(sprintf(_n('%d avaliação', '%d avaliações', (int)$su->review_count, 'vinspe'), (int)$su->review_count)); ?>
                            </span>
                        </div>
                        <?php if ($isLoggedIn) : ?>
                        <button type="button"
                            class="feed-follow-btn<?php echo $isFollowing ? ' is-following' : ''; ?>"
                            data-follow-user="<?php echo esc_attr((string)$su->ID); ?>"
                            aria-label="<?php echo esc_attr($isEn ? sprintf('Unfollow %s', $su->display_name) : sprintf('Deixar de seguir %s', $su->display_name)); ?>"
                            aria-pressed="<?php echo $isFollowing ? 'true' : 'false'; ?>">
                            <?php if ($isFollowing) : ?>
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            <?php echo esc_html(vto('action.following', 'Seguindo')); ?>
                            <?php else : ?>
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            <?php echo esc_html(vto('action.follow', 'Seguir')); ?>
                            <?php endif; ?>
                        </button>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <!-- Em alta esta semana -->
            <?php if (!empty($trendingMvs)) : ?>
            <section class="feed-sidebar-card" aria-labelledby="trending-heading">
                <header class="feed-sidebar-card__header">
                    <h2 id="trending-heading" class="feed-sidebar-card__title">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        <?php echo esc_html(vto('feed.trending', 'Em alta')); ?>
                    </h2>
                </header>
                <ol class="feed-trending-list">
                    <?php foreach ($trendingMvs as $i => $mv) :
                        $mvUrl   = vinspe_url('/videoclipe/' . $mv->slug);
                        $mvThumb = $mv->thumb_large ?: $mv->thumb_original ?: '';
                    ?>
                    <li class="feed-trending-item">
                        <span class="feed-trending-item__pos" aria-hidden="true"><?php echo esc_html((string)($i+1)); ?></span>
                        <a class="feed-trending-item__thumb" href="<?php echo esc_url($mvUrl); ?>" tabindex="-1" aria-hidden="true">
                            <?php if ($mvThumb) : ?><img src="<?php echo esc_url($mvThumb); ?>" alt="" loading="lazy" decoding="async" width="56" height="32"><?php else : ?><div style="width:56px;height:32px;background:#111;border-radius:4px;"></div><?php endif; ?>
                        </a>
                        <div class="feed-trending-item__info">
                            <a class="feed-trending-item__title" href="<?php echo esc_url($mvUrl); ?>"><?php echo esc_html($mv->title ?? ''); ?></a>
                            <span class="feed-trending-item__meta">
                                <?php if (!empty($mv->artist_name)) : ?><?php echo esc_html($mv->artist_name); ?><?php endif; ?>
                            </span>
                        </div>
                        <?php if ($mv->avg_rating > 0) : ?>
                        <div class="feed-trending-item__score">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                            <?php echo esc_html(number_format((float)$mv->avg_rating, 1)); ?>
                        </div>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ol>
                <a href="<?php echo esc_url(vinspe_url('/rankings')); ?>" class="feed-sidebar-card__footer-link">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                </a>
            </section>
            <?php endif; ?>

            <!-- CTA login se não autenticado -->
            <?php if (!$isLoggedIn) : ?>
            <div class="feed-sidebar-card feed-sidebar-cta">
                <div class="feed-sidebar-cta__icon" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <p class="feed-sidebar-cta__text"><?php echo esc_html(vto('feed.cta_text', 'Entre para ver o feed das pessoas que você segue e deixar avaliações.')); ?></p>
                <a href="<?php echo esc_url(wp_login_url(vinspe_url('/feed'))); ?>" class="btn btn--primary btn--sm" style="width:100%;justify-content:center;"><?php echo esc_html(vto('nav.signin', 'Entrar')); ?></a>
            </div>
            <?php endif; ?>

        </aside><!-- /.feed-sidebar -->

    </div><!-- /.feed-layout -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

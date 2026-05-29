<?php
declare(strict_types=1);
if (!isset($profileUser)) { wp_die(esc_html__('Perfil não encontrado.', 'vinspe'), 404); }

$jsData = wp_json_encode([
    'profileUserId' => $profileUserId,
    'currentUserId' => $currentUserId,
    'isOwnProfile'  => $isOwnProfile,
    'isFollowing'   => $isFollowing,
    'isLoggedIn'    => $currentUserId > 0,
    'apiBase'       => rest_url('mvp/v1'),
    'nonce'         => wp_create_nonce('wp_rest'),
    'commentCount'  => $commentCount,
]);

// Banner: url customizado, senão gradiente baseado no ID
$bannerStyle = $bannerUrl !== ''
    ? 'background-image: linear-gradient(to bottom, rgba(8,7,9,0) 40%, #080709 100%), url(' . esc_url($bannerUrl) . '); background-size: cover; background-position: center;'
    : 'background: linear-gradient(135deg, rgba(188,31,46,0.35), rgba(39,100,184,0.2), rgba(8,7,9,0.9));';

$tierColors = [
    'Novato'       => ['#6b7280', '#374151'],
    'Novice'       => ['#6b7280', '#374151'],
    'Contribuidor' => ['#059669', '#065f46'],
    'Contributor'  => ['#059669', '#065f46'],
    'Colaborador'  => ['#2563eb', '#1e3a8a'],
    'Collaborator' => ['#2563eb', '#1e3a8a'],
    'Especialista' => ['#bc1f2e', '#7f1d1d'],
    'Expert'       => ['#bc1f2e', '#7f1d1d'],
];
$tc = $tierColors[$tierLabel] ?? $tierColors['Novato'];
$isEn = vinspe_lang() === 'en';

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<script id="perfil-data" type="application/json"><?php echo $jsData; ?></script>
<main id="main-content" class="site-main perfil-page" tabindex="-1">

<!-- ══════════════════════════════════════════════
     HERO
════════════════════════════════════════════════ -->
<div class="perfil-hero">

    <!-- Banner -->
    <div class="perfil-hero__banner" style="<?php echo esc_attr($bannerStyle); ?>" aria-hidden="true">
        <?php if ($isOwnProfile) : ?>
        <button type="button" class="perfil-banner-edit" data-perfil-banner-edit aria-label="Alterar capa">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            Alterar capa
        </button>
        <?php endif; ?>
    </div>

    <div class="container perfil-hero__inner">

        <!-- Avatar -->
        <div class="perfil-hero__avatar-wrap">
            <?php if ($avatarUrl !== '') : ?>
            <img src="<?php echo esc_url($avatarUrl); ?>" alt="<?php echo esc_attr($displayName); ?>" width="100" height="100" class="perfil-hero__avatar" loading="eager">
            <?php else : ?>
            <div class="perfil-hero__avatar perfil-hero__avatar--fallback" aria-hidden="true"><?php echo esc_html($initial); ?></div>
            <?php endif; ?>
            <?php if ($isOwnProfile) : ?>
            <button type="button" class="perfil-avatar-edit" data-perfil-avatar-edit aria-label="Alterar foto">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            </button>
            <?php endif; ?>
        </div>

        <div class="perfil-hero__info">
            <div class="perfil-hero__name-row">
                <h1 class="perfil-hero__name"><?php echo esc_html($displayName); ?></h1>
                <!-- Tier badge -->
                <span class="perfil-tier-badge" style="background:<?php echo esc_attr($tc[1]); ?>; color:<?php echo esc_attr($tc[0]); ?>; border-color:<?php echo esc_attr($tc[0]); ?>30;">
                    <?php echo esc_html($tierLabel); ?>
                </span>
            </div>
            <p class="perfil-hero__login">@<?php echo esc_html($userLogin); ?></p>
            <?php if ($bio !== '') : ?>
            <p class="perfil-hero__bio"><?php echo esc_html($bio); ?></p>
            <?php endif; ?>

            <!-- Links sociais -->
            <?php $hasSocial = array_filter($socialLinks); if (!empty($hasSocial)) : ?>
            <div class="perfil-hero__social">
                <?php if ($socialLinks['website']) : ?><a href="<?php echo esc_url($socialLinks['website']); ?>" class="perfil-social-link" target="_blank" rel="noopener noreferrer" aria-label="Site"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg></a><?php endif; ?>
                <?php if ($socialLinks['instagram']) : ?><a href="https://instagram.com/<?php echo esc_attr(ltrim($socialLinks['instagram'],'@')); ?>" class="perfil-social-link" target="_blank" rel="noopener noreferrer" aria-label="Instagram"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg></a><?php endif; ?>
                <?php if ($socialLinks['youtube']) : ?><a href="<?php echo esc_url($socialLinks['youtube']); ?>" class="perfil-social-link" target="_blank" rel="noopener noreferrer" aria-label="YouTube"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.95-1.96C18.88 4 12 4 12 4s-6.88 0-8.59.46A2.78 2.78 0 0 0 1.46 6.42 29 29 0 0 0 1 12a29 29 0 0 0 .46 5.58A2.78 2.78 0 0 0 3.41 19.6C5.12 20 12 20 12 20s6.88 0 8.59-.46a2.78 2.78 0 0 0 1.95-1.95A29 29 0 0 0 23 12a29 29 0 0 0-.46-5.58z"/><polygon points="9.75 15.02 15.5 12 9.75 8.98 9.75 15.02"/></svg></a><?php endif; ?>
                <?php if ($socialLinks['twitter']) : ?><a href="https://x.com/<?php echo esc_attr(ltrim($socialLinks['twitter'],'@')); ?>" class="perfil-social-link" target="_blank" rel="noopener noreferrer" aria-label="X / Twitter"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.737-8.835L1.254 2.25H8.08l4.253 5.622zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></a><?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Stats sociais -->
            <div class="perfil-hero__stats">
                <div class="perfil-stat">
                    <strong><?php echo esc_html(number_format($reviewCount)); ?></strong>
                    <span><?php echo esc_html($isEn ? 'reviews' : 'avaliações'); ?></span>
                </div>
                <div class="perfil-stat">
                    <strong><?php echo esc_html(number_format($listCount)); ?></strong>
                    <span><?php echo esc_html($isEn ? 'lists' : 'listas'); ?></span>
                </div>
                <div class="perfil-stat">
                    <strong><?php echo esc_html(number_format($favoriteCount)); ?></strong>
                    <span><?php echo esc_html($isEn ? 'favorites' : 'favoritos'); ?></span>
                </div>
                <button type="button" class="perfil-stat perfil-stat--btn" data-go-tab="followers">
                    <strong><?php echo esc_html(number_format($followerCount)); ?></strong>
                    <span><?php echo esc_html($isEn ? 'followers' : 'seguidores'); ?></span>
                </button>
                <button type="button" class="perfil-stat perfil-stat--btn" data-go-tab="following">
                    <strong><?php echo esc_html(number_format($followingCount)); ?></strong>
                    <span><?php echo esc_html($isEn ? 'following' : 'seguindo'); ?></span>
                </button>
                <?php if ($avgRating !== null) : ?>
                <div class="perfil-stat">
                    <strong class="perfil-stat__rating">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                        <?php echo esc_html(number_format($avgRating, 1)); ?>
                    </strong>
                    <span><?php echo esc_html($isEn ? 'avg.' : 'média'); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Ações -->
        <div class="perfil-hero__actions">
            <?php if ($isOwnProfile) : ?>
            <button type="button" class="btn btn--outline btn--sm" data-go-tab="settings">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <?php echo esc_html($isEn ? 'Settings' : 'Configurações'); ?>            </button>
            <?php elseif ($currentUserId > 0) : ?>
            <button type="button" id="profile-follow-btn"
                class="btn <?php echo $isFollowing ? 'btn--outline perfil-follow-btn--following' : 'btn--primary'; ?> btn--sm"
                data-profile-follow="<?php echo esc_attr((string)$profileUserId); ?>"
                aria-pressed="<?php echo $isFollowing ? 'true' : 'false'; ?>">
                <?php if ($isFollowing) : ?>
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                <span><?php echo esc_html($isEn ? 'Following' : 'Seguindo'); ?></span>
                <?php else : ?>
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                <span>Seguir</span>
                <?php endif; ?>
            </button>
            <?php else : ?>
            <a class="btn btn--primary btn--sm" href="<?php echo esc_url(wp_login_url(vinspe_url('/perfil/'.$userLogin))); ?>"><?php echo esc_html($isEn ? 'Sign in to follow' : 'Entrar para seguir'); ?></a>
            <?php endif; ?>
        </div>

    </div><!-- /.perfil-hero__inner -->
</div><!-- /.perfil-hero -->

<!-- ══════════════════════════════════════════════
     BODY: TABS + PANELS
════════════════════════════════════════════════ -->
<div class="container perfil-body">

    <!-- Tabs -->
    <nav class="perfil-tabs" data-perfil-tabs role="tablist" aria-label="Seções do perfil">
        <button type="button" class="perfil-tab is-active" data-tab="reviews" role="tab" aria-selected="true">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
            <?php echo esc_html($isEn ? 'Reviews' : 'Avaliações'); ?><?php if ($reviewCount > 0) : ?><span class="perfil-tab__count"><?php echo esc_html((string)$reviewCount); ?></span><?php endif; ?>
        </button>
        <button type="button" class="perfil-tab" data-tab="lists" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            <?php echo esc_html($isEn ? 'Lists' : 'Listas'); ?><?php if ($listCount > 0) : ?><span class="perfil-tab__count"><?php echo esc_html((string)$listCount); ?></span><?php endif; ?>
        </button>
        <button type="button" class="perfil-tab" data-tab="favorites" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
            <?php echo esc_html($isEn ? 'Favorites' : 'Favoritos'); ?><?php if ($favoriteCount > 0) : ?><span class="perfil-tab__count"><?php echo esc_html((string)$favoriteCount); ?></span><?php endif; ?>
        </button>
        <button type="button" class="perfil-tab" data-tab="activity" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            <?php echo esc_html($isEn ? 'Activity' : 'Atividade'); ?>
        </button>
        <button type="button" class="perfil-tab" data-tab="followers" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <?php echo esc_html($isEn ? 'Followers' : 'Seguidores'); ?><?php if ($followerCount > 0) : ?><span class="perfil-tab__count"><?php echo esc_html((string)$followerCount); ?></span><?php endif; ?>
        </button>
        <button type="button" class="perfil-tab" data-tab="following" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
            <?php echo esc_html($isEn ? 'Following' : 'Seguindo'); ?><?php if ($followingCount > 0) : ?><span class="perfil-tab__count"><?php echo esc_html((string)$followingCount); ?></span><?php endif; ?>
        </button>
        <?php if ($isOwnProfile) : ?>
        <button type="button" class="perfil-tab" data-tab="contributions" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            <?php echo esc_html($isEn ? 'Contributions' : 'Contribuições'); ?>
        </button>
        <button type="button" class="perfil-tab" data-tab="settings" role="tab" aria-selected="false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            <?php echo esc_html($isEn ? 'Settings' : 'Configurações'); ?>
        </button>
        <?php endif; ?>
    </nav>

    <!-- ── PANEL: Avaliações ────────────────────────── -->
    <section class="perfil-tab-panel is-active" id="panel-reviews">
        <?php if (empty($recentReviews)) : ?>
        <div class="perfil-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
            <p><?php echo esc_html($isEn ? 'No reviews yet.' : 'Nenhuma avaliação ainda.'); ?></p>
            <?php if ($isOwnProfile) : ?><a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="btn btn--primary btn--sm" data-spa-link><?php echo esc_html($isEn ? 'Explore music videos' : 'Explorar videoclipes'); ?></a><?php endif; ?>
        </div>
        <?php else : ?>
        <?php if (!empty($ratingDist)) :
            $maxN = (int) max(array_column($ratingDist, 'n'));
            $distByScore = [];
            foreach ($ratingDist as $d) $distByScore[(int)$d->score] = (int)$d->n;
            $totalReviews = array_sum($distByScore);
        ?>
        <div class="perfil-reviews-header">
            <div class="perfil-reviews-header__meta">
                <?php if ($avgRating !== null) : ?>
                <span class="perfil-reviews-header__avg">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                    <?php echo esc_html(number_format($avgRating, 1)); ?>
                </span>
                <?php endif; ?>
                <span class="perfil-reviews-header__count"><?php echo esc_html(number_format($reviewCount)); ?> <?php echo esc_html($isEn ? 'reviews' : 'avaliações'); ?></span>
                <?php if ($topGenre) : ?>
                <span class="perfil-reviews-header__genre"><?php echo esc_html($topGenre->name); ?></span>
                <?php endif; ?>
            </div>
            <div class="perfil-rating-chart" aria-label="Distribuição de notas" role="img">
                <?php for ($s = 1; $s <= 10; $s++) :
                    $n = $distByScore[$s] ?? 0;
                    $h = $maxN > 0 ? round(($n / $maxN) * 100) : 0;
                    $isActiveBar = $avgRating !== null && (int) round($avgRating) === $s;
                ?>
                <div class="perfil-rating-bar <?php echo $isActiveBar ? 'is-active' : ''; ?>" title="<?php echo $isEn ? "Score $s: $n reviews" : "Nota $s: $n avaliações"; ?>">
                    <div class="perfil-rating-bar__fill" style="height:<?php echo max(4, $h); ?>%"></div>
                    <span class="perfil-rating-bar__label"><?php echo $s; ?></span>
                </div>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>
        <div class="perfil-reviews-grid">
        <?php foreach ($recentReviews as $review) :
            $mvUrl = vinspe_url('/videoclipe/' . ($review->mv_slug ?? ''));
            $thumb = $review->thumb_large ?: $review->thumb_original ?: '';
            $grads = ['linear-gradient(135deg,#36070e,#bc1f2e)','linear-gradient(135deg,#090a16,#263a7e)','linear-gradient(135deg,#071711,#178a55)'];
            $grad  = $grads[(int)$review->id % 3];
        ?>
        <article class="perfil-review-card">
            <a class="perfil-review-card__thumb" href="<?php echo esc_url($mvUrl); ?>">
                <?php if ($thumb) : ?><img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async" width="320" height="180"><?php else : ?><div class="perfil-review-card__thumb-fallback" style="background:<?php echo esc_attr($grad); ?>"></div><?php endif; ?>
                <div class="perfil-review-card__thumb-overlay"></div>
                <div class="perfil-review-card__score"><svg width="10" height="10" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg><?php echo esc_html(number_format((float)$review->rating, 1)); ?></div>
            </a>
            <div class="perfil-review-card__body">
                <a class="perfil-review-card__title" href="<?php echo esc_url($mvUrl); ?>"><?php echo esc_html($review->mv_title ?? ''); ?></a>
                <?php if (!empty($review->artist_name)) : ?><span class="perfil-review-card__artist"><?php echo esc_html($review->artist_name); ?></span><?php endif; ?>
                <?php if (!empty($review->review_text)) : ?><p class="perfil-review-card__text"><?php echo esc_html(wp_trim_words($review->review_text, 18, '…')); ?></p><?php endif; ?>
                <time class="perfil-review-card__time" datetime="<?php echo esc_attr($review->created_at ?? ''); ?>"><?php echo esc_html($ptbrAgo((string)($review->created_at ?? ''))); ?></time>
            </div>
        </article>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── PANEL: Listas ───────────────────────────── -->
    <section class="perfil-tab-panel" id="panel-lists">
        <?php if (empty($publicLists)) : ?>
        <div class="perfil-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
            <p><?php echo esc_html($isEn ? 'No public lists yet.' : 'Nenhuma lista pública ainda.'); ?></p>
            <?php if ($isOwnProfile) : ?><a href="<?php echo esc_url(vinspe_url('/listas')); ?>" class="btn btn--primary btn--sm" data-spa-link><?php echo esc_html($isEn ? 'Create list' : 'Criar lista'); ?></a><?php endif; ?>
        </div>
        <?php else : ?>
        <div class="listas-grid"><?php foreach ($publicLists as $list) : include get_template_directory() . '/templates/partials/list-card.php'; endforeach; ?></div>
        <?php endif; ?>
    </section>

    <!-- ── PANEL: Favoritos ────────────────────────── -->
    <section class="perfil-tab-panel" id="panel-favorites">
        <?php if (empty($favorites)) : ?>
        <div class="perfil-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
            <p><?php echo esc_html($isEn ? 'No favorites yet.' : 'Nenhum favorito ainda.'); ?></p>
            <?php if ($isOwnProfile) : ?><a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" class="btn btn--primary btn--sm" data-spa-link><?php echo esc_html($isEn ? 'Explore music videos' : 'Explorar videoclipes'); ?></a><?php endif; ?>
        </div>
        <?php else : ?>
        <div class="perfil-reviews-grid">
        <?php foreach ($favorites as $mv) :
            $mvUrl = vinspe_url('/videoclipe/' . ($mv->mv_slug ?? ''));
            $thumb = $mv->thumb_large ?: $mv->thumb_original ?: '';
            $grads = ['linear-gradient(135deg,#36070e,#bc1f2e)','linear-gradient(135deg,#090a16,#263a7e)','linear-gradient(135deg,#071711,#178a55)'];
            $grad  = $grads[(int)$mv->id % 3];
        ?>
        <article class="perfil-review-card">
            <a class="perfil-review-card__thumb" href="<?php echo esc_url($mvUrl); ?>">
                <?php if ($thumb) : ?><img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async" width="320" height="180"><?php else : ?><div class="perfil-review-card__thumb-fallback" style="background:<?php echo esc_attr($grad); ?>"></div><?php endif; ?>
                <div class="perfil-review-card__thumb-overlay"></div>
                <?php if ($mv->avg_rating) : ?><div class="perfil-review-card__score"><svg width="10" height="10" viewBox="0 0 24 24" fill="#f6b73c" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg><?php echo esc_html(number_format((float)$mv->avg_rating, 1)); ?></div><?php endif; ?>
            </a>
            <div class="perfil-review-card__body">
                <a class="perfil-review-card__title" href="<?php echo esc_url($mvUrl); ?>"><?php echo esc_html($mv->mv_title ?? ''); ?></a>
                <?php if (!empty($mv->artist_name)) : ?><span class="perfil-review-card__artist"><?php echo esc_html($mv->artist_name); ?></span><?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── PANEL: Atividade ────────────────────────── -->
    <section class="perfil-tab-panel" id="panel-activity">
        <?php if (empty($activityItems)) : ?>
        <div class="perfil-empty"><p><?php echo esc_html($isEn ? 'No recent activity.' : 'Nenhuma atividade recente.'); ?></p></div>
        <?php else : ?>
        <div class="perfil-activity-feed">
        <?php foreach ($activityItems as $act) :
            $actLabels = $isEn
                ? ['review_published'=>'reviewed','playlist_add'=>'added to list','favorited'=>'liked','followed_user'=>'started following']
                : ['review_published'=>'avaliou','playlist_add'=>'adicionou à lista','favorited'=>'favoritou','followed_user'=>'começou a seguir'];
            $label = $actLabels[$act->action_type] ?? $act->action_type;
            $objUrl = '#'; $objName = '';
            if ($act->object_type === 'music_video' && !empty($act->mv_slug)) { $objUrl = vinspe_url('/videoclipe/'.$act->mv_slug); $objName = (string)($act->mv_title ?? ''); }
            elseif ($act->object_type === 'playlist' && !empty($act->playlist_slug)) { $objUrl = vinspe_url('/lista/'.$act->playlist_slug); $objName = (string)($act->playlist_title ?? ''); }
            elseif ($act->object_type === 'user' && !empty($act->target_slug)) { $objUrl = vinspe_url('/perfil/'.$act->target_slug); $objName = (string)($act->target_name ?? ''); }
            $iconColors = ['review_published'=>'#f6b73c','favorited'=>'#fb7185','playlist_add'=>'#a78bfa','followed_user'=>'#34d399'];
            $ic = $iconColors[$act->action_type] ?? 'rgba(245,240,235,0.5)';
        ?>
        <div class="perfil-activity-item">
            <div class="perfil-activity-item__icon" style="color:<?php echo esc_attr($ic); ?>; background:<?php echo esc_attr($ic); ?>18;">
                <?php if ($act->action_type === 'review_published') : ?><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                <?php elseif ($act->action_type === 'favorited') : ?><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
                <?php elseif ($act->action_type === 'playlist_add') : ?><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                <?php else : ?><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg><?php endif; ?>
            </div>
            <div class="perfil-activity-item__content">
                <p class="perfil-activity-item__text">
                    <strong><?php echo esc_html($displayName); ?></strong> <?php echo esc_html($label); ?>
                    <?php if ($objName !== '') : ?><a href="<?php echo esc_url($objUrl); ?>" class="perfil-activity-item__obj"><?php echo esc_html($objName); ?></a><?php endif; ?>
                </p>
                <time class="perfil-activity-item__time" datetime="<?php echo esc_attr($act->created_at ?? ''); ?>"><?php echo esc_html($ptbrAgo((string)($act->created_at ?? ''))); ?></time>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── PANEL: Seguidores ───────────────────────── -->
    <section class="perfil-tab-panel" id="panel-followers">
        <?php if (empty($followersSample)) : ?>
        <div class="perfil-empty"><p><?php echo esc_html($isEn ? 'No followers yet.' : 'Nenhum seguidor ainda.'); ?></p></div>
        <?php else : ?>
        <div class="perfil-users-grid">
        <?php foreach ($followersSample as $f) :
            $fInit = mb_strtoupper(mb_substr($f->display_name, 0, 1));
            $fUrl  = vinspe_url('/perfil/' . $f->user_login);
            $isMe  = $currentUserId === (int)$f->ID;
        ?>
        <a href="<?php echo esc_url($fUrl); ?>" class="perfil-user-card">
            <?php if ($f->avatar_url) : ?><img src="<?php echo esc_url($f->avatar_url); ?>" alt="<?php echo esc_attr($f->display_name); ?>" width="56" height="56" class="perfil-user-card__avatar" loading="lazy"><?php else : ?><div class="perfil-user-card__avatar perfil-user-card__avatar--fallback"><?php echo esc_html($fInit); ?></div><?php endif; ?>
            <span class="perfil-user-card__name"><?php echo esc_html($f->display_name); ?></span>
            <span class="perfil-user-card__login">@<?php echo esc_html($f->user_login); ?></span>
            <?php if ((int)$f->review_count > 0) : ?><span class="perfil-user-card__meta"><?php echo esc_html((string)$f->review_count); ?> <?php echo esc_html($isEn ? 'reviews' : 'avaliações'); ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── PANEL: Seguindo ─────────────────────────── -->
    <section class="perfil-tab-panel" id="panel-following">
        <?php if (empty($followingList)) : ?>
        <div class="perfil-empty">
            <p><?php echo esc_html($isEn ? 'Not following anyone yet.' : 'Não está seguindo ninguém ainda.'); ?></p>
            <?php if ($isOwnProfile) : ?><a href="<?php echo esc_url(vinspe_url('/feed')); ?>" class="btn btn--primary btn--sm" data-spa-link><?php echo esc_html($isEn ? 'Discover users' : 'Descobrir usuários'); ?></a><?php endif; ?>
        </div>
        <?php else : ?>
        <div class="perfil-users-grid">
        <?php foreach ($followingList as $f) :
            $fInit = mb_strtoupper(mb_substr($f->display_name, 0, 1));
            $fUrl  = vinspe_url('/perfil/' . $f->user_login);
        ?>
        <a href="<?php echo esc_url($fUrl); ?>" class="perfil-user-card">
            <?php if ($f->avatar_url) : ?><img src="<?php echo esc_url($f->avatar_url); ?>" alt="<?php echo esc_attr($f->display_name); ?>" width="56" height="56" class="perfil-user-card__avatar" loading="lazy"><?php else : ?><div class="perfil-user-card__avatar perfil-user-card__avatar--fallback"><?php echo esc_html($fInit); ?></div><?php endif; ?>
            <span class="perfil-user-card__name"><?php echo esc_html($f->display_name); ?></span>
            <span class="perfil-user-card__login">@<?php echo esc_html($f->user_login); ?></span>
            <?php if ((int)$f->review_count > 0) : ?><span class="perfil-user-card__meta"><?php echo esc_html((string)$f->review_count); ?> <?php echo esc_html($isEn ? 'reviews' : 'avaliações'); ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($isOwnProfile) : ?>
    <!-- ── PANEL: Contribuições (só próprio perfil) ── -->
    <section class="perfil-tab-panel" id="panel-contributions">
        <?php if (empty($myContributions)) : ?>
        <div class="perfil-empty">
            <p><?php echo esc_html($isEn ? 'No contributions yet.' : 'Nenhuma contribuição ainda.'); ?></p>
            <a href="<?php echo esc_url(vinspe_url('/contribuir')); ?>" class="btn btn--primary btn--sm" data-spa-link><?php echo esc_html($isEn ? 'Submit a music video' : 'Contribuir com um videoclipe'); ?></a>
        </div>
        <?php else : ?>
        <div class="perfil-contributions">
            <!-- Resumo de reputação -->
            <div class="perfil-rep-card">
                <div class="perfil-rep-card__score">
                    <span class="perfil-rep-card__pts"><?php echo esc_html((string)$reputationScore); ?><small>pts</small></span>
                    <span class="perfil-rep-card__tier" style="color:<?php echo esc_attr($tc[0]); ?>"><?php echo esc_html($tierLabel); ?></span>
                </div>
                <div class="perfil-rep-card__stats">
                    <div><strong><?php echo esc_html((string)$totalApproved); ?></strong><span>Aprovadas</span></div>
                    <div><strong><?php echo esc_html((string)$totalPending); ?></strong><span>Pendentes</span></div>
                    <div><strong><?php echo esc_html((string)$totalRejected); ?></strong><span>Rejeitadas</span></div>
                </div>
            </div>
            <ul class="perfil-contrib-list">
            <?php foreach ($myContributions as $c) :
                $stLabels = ['pending'=>'Pendente','approved'=>'Aprovada','rejected'=>'Rejeitada'];
                $tpLabels = ['music_video'=>'Videoclipe','artist'=>'Artista','director'=>'Diretor','company'=>'Produtora'];
                $stLabel  = $stLabels[$c->status] ?? $c->status;
                $tpLabel  = $tpLabels[$c->object_type] ?? $c->object_type;
            ?>
            <li class="perfil-contrib-item perfil-contrib-item--<?php echo esc_attr($c->status); ?>">
                <span class="perfil-contrib-item__type"><?php echo esc_html($tpLabel); ?></span>
                <span class="perfil-contrib-item__status"><?php echo esc_html($stLabel); ?></span>
                <time class="perfil-contrib-item__date"><?php echo esc_html(date('d/m/Y', strtotime($c->created_at))); ?></time>
                <?php if ($c->status === 'rejected' && $c->rejection_reason) : ?>
                <p class="perfil-contrib-item__reason"><?php echo esc_html($c->rejection_reason); ?></p>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── PANEL: Configurações (só próprio perfil) ── -->
    <section class="perfil-tab-panel" id="panel-settings">
        <form class="perfil-settings-form" id="perfil-settings-form" novalidate>
            <?php wp_nonce_field('wp_rest'); ?>

            <div class="perfil-settings-section">
                <h3 class="perfil-settings-section__title"><?php echo esc_html($isEn ? 'Personal information' : 'Informações pessoais'); ?></h3>
                <div class="perfil-settings-grid">
                    <div class="form-field">
                        <label for="settings-display-name"><?php echo esc_html($isEn ? 'Display name' : 'Nome de exibição'); ?></label>
                        <input type="text" id="settings-display-name" name="display_name" value="<?php echo esc_attr($displayName); ?>" maxlength="60" autocomplete="off">
                    </div>
                    <div class="form-field form-field--full">
                        <label for="settings-bio">Bio <span class="form-field__hint">(máx. 200 caracteres)</span></label>
                        <textarea id="settings-bio" name="bio" rows="3" maxlength="200" placeholder="Conte um pouco sobre seu gosto musical e cinematográfico…"><?php echo esc_textarea($bio); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="perfil-settings-section">
                <h3 class="perfil-settings-section__title"><?php echo esc_html($isEn ? 'Social links' : 'Links sociais'); ?></h3>
                <div class="perfil-settings-grid">
                    <div class="form-field">
                        <label for="settings-instagram">Instagram</label>
                        <div class="perfil-settings-input-wrap">
                            <span class="perfil-settings-input-prefix">@</span>
                            <input type="text" id="settings-instagram" name="social_instagram" value="<?php echo esc_attr(ltrim($socialLinks['instagram'] ?? '','@')); ?>" placeholder="usuario" autocomplete="off">
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="settings-youtube">YouTube</label>
                        <input type="url" id="settings-youtube" name="social_youtube" value="<?php echo esc_attr($socialLinks['youtube'] ?? ''); ?>" placeholder="https://youtube.com/@canal" autocomplete="off">
                    </div>
                    <div class="form-field">
                        <label for="settings-twitter">X / Twitter</label>
                        <div class="perfil-settings-input-wrap">
                            <span class="perfil-settings-input-prefix">@</span>
                            <input type="text" id="settings-twitter" name="social_twitter" value="<?php echo esc_attr(ltrim($socialLinks['twitter'] ?? '','@')); ?>" placeholder="usuario" autocomplete="off">
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="settings-website">Site</label>
                        <input type="url" id="settings-website" name="social_website" value="<?php echo esc_attr($socialLinks['website'] ?? ''); ?>" placeholder="https://…" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="perfil-settings-section">
                <h3 class="perfil-settings-section__title">Conta</h3>
                <div class="perfil-settings-grid">
                    <div class="form-field">
                        <label>E-mail</label>
                        <input type="email" value="<?php echo esc_attr($profileUser->user_email); ?>" disabled class="is-disabled" aria-disabled="true">
                        <span class="form-field__hint">Para alterar o e-mail, acesse as configurações do WordPress.</span>
                    </div>
                    <div class="form-field">
                        <label>Nome de usuário</label>
                        <input type="text" value="@<?php echo esc_attr($userLogin); ?>" disabled class="is-disabled" aria-disabled="true">
                    </div>
                </div>
            </div>

            <div class="perfil-settings-footer">
                <button type="submit" class="btn btn--primary" id="settings-save-btn"><?php echo esc_html($isEn ? 'Save changes' : 'Salvar alterações'); ?></button>
                <div class="perfil-settings-feedback" id="settings-feedback" hidden></div>
            </div>
        </form>

        <!-- ── Alterar senha ── -->
        <form class="perfil-settings-form" id="perfil-password-form" novalidate style="border-top: 1px solid rgba(255,255,255,0.07); padding-top: var(--space-8);">
            <?php wp_nonce_field('wp_rest'); ?>
            <div class="perfil-settings-section">
                <h3 class="perfil-settings-section__title"><?php echo esc_html($isEn ? 'Change password' : 'Alterar senha'); ?></h3>
                <div class="perfil-settings-grid">
                    <div class="form-field form-field--full">
                        <label for="pwd-current"><?php echo esc_html($isEn ? 'Current password' : 'Senha atual'); ?> <span class="form-field__required">*</span></label>
                        <div class="perfil-pwd-wrap">
                            <input type="password" id="pwd-current" name="current_password" autocomplete="current-password" placeholder="Sua senha atual">
                            <button type="button" class="perfil-pwd-toggle" data-pwd-toggle="pwd-current" aria-label="Mostrar/ocultar senha">
                                <svg class="eye-icon eye-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="pwd-new"><?php echo esc_html($isEn ? 'New password' : 'Nova senha'); ?> <span class="form-field__required">*</span></label>
                        <div class="perfil-pwd-wrap">
                            <input type="password" id="pwd-new" name="new_password" autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                            <button type="button" class="perfil-pwd-toggle" data-pwd-toggle="pwd-new" aria-label="Mostrar/ocultar senha">
                                <svg class="eye-icon eye-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                        <div class="perfil-pwd-strength" id="pwd-strength" hidden>
                            <div class="perfil-pwd-strength__bar"><span id="pwd-strength-bar"></span></div>
                            <span id="pwd-strength-label"></span>
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="pwd-confirm">Confirmar nova senha <span class="form-field__required">*</span></label>
                        <div class="perfil-pwd-wrap">
                            <input type="password" id="pwd-confirm" name="confirm_password" autocomplete="new-password" placeholder="Repita a nova senha">
                            <button type="button" class="perfil-pwd-toggle" data-pwd-toggle="pwd-confirm" aria-label="Mostrar/ocultar senha">
                                <svg class="eye-icon eye-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="perfil-settings-footer">
                <button type="submit" class="btn btn--outline" id="password-save-btn"><?php echo esc_html($isEn ? 'Change password' : 'Alterar senha'); ?></button>
                <div class="perfil-settings-feedback" id="password-feedback" hidden></div>
            </div>
        </form>

    </section>
    <?php endif; ?>

</div><!-- /.container -->

<!-- ══════════════════════════════════════════════
     SEÇÃO DE RECADOS — sempre visível no perfil
════════════════════════════════════════════════ -->
<section class="perfil-recados" id="perfil-recados" aria-labelledby="recados-heading">
    <div class="container">
        <!-- Header -->
        <div class="perfil-recados__header">
            <h2 id="recados-heading" class="perfil-recados__title">
                <span class="perfil-recados__title-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </span>
                <?php echo esc_html($isEn ? 'Messages' : 'Recados'); ?>                <?php if ($commentCount > 0) : ?>
                <span class="perfil-recados__count"><?php echo esc_html(number_format($commentCount)); ?></span>
                <?php endif; ?>
            </h2>
        </div>

        <!-- Form inline no topo (estilo Steam) — só aparece para visitantes logados -->
        <?php if (!$isOwnProfile && $currentUserId > 0) : ?>
        <div class="perfil-recados__compose">
            <div class="perfil-recados__compose-avatar" aria-hidden="true">
                <?php
                $meAvatar = (string) get_user_meta($currentUserId, 'vinspe_avatar_url', true);
                $meUser   = wp_get_current_user();
                $meInit   = mb_strtoupper(mb_substr($meUser->display_name, 0, 1));
                ?>
                <?php if ($meAvatar) : ?>
                <img src="<?php echo esc_url($meAvatar); ?>" alt="" width="40" height="40" class="perfil-recados__compose-img">
                <?php else : ?>
                <div class="perfil-recados__compose-fallback"><?php echo esc_html($meInit); ?></div>
                <?php endif; ?>
            </div>
            <form id="recado-form" class="perfil-recados__compose-form" novalidate>
                <div class="perfil-recados__compose-input-wrap">
                    <input
                        type="text"
                        id="recado-content"
                        name="content"
                        maxlength="280"
                        placeholder="<?php echo esc_attr(sprintf($isEn ? 'Leave a message for %s…' : 'Deixe um recado para %s…', $displayName)); ?>"
                        class="perfil-recados__compose-input"
                        autocomplete="off"
                    >
                    <span class="perfil-recados__char-count" id="recado-char-count"></span>
                </div>
                <span class="perfil-recados__compose-divider" aria-hidden="true"></span>
                <button type="submit" class="btn btn--primary btn--sm" id="recado-submit-btn"><?php echo esc_html($isEn ? 'Send' : 'Enviar'); ?></button>
            </form>
        </div>
        <div class="perfil-recados__feedback" id="recado-feedback" hidden></div>
        <?php elseif ($currentUserId === 0) : ?>
        <div class="perfil-recados__compose perfil-recados__compose--guest">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="rgba(245,240,235,0.3)" stroke-width="1.5" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span><?php echo esc_html($isEn ? 'Sign in to leave a message.' : 'Faça login para deixar um recado.'); ?></span>
            <a href="<?php echo esc_url(wp_login_url(vinspe_url('/perfil/'.$userLogin))); ?>" class="btn btn--outline btn--sm"><?php echo esc_html($isEn ? 'Sign in' : 'Entrar'); ?></a>
        </div>
        <?php endif; ?>

        <!-- Lista de recados -->
        <div class="perfil-recados__list" id="recados-list">
            <?php if (empty($profileComments)) : ?>
            <div class="perfil-recados__empty" id="recados-empty">
                <div class="perfil-recados__empty-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </div>
                <div>
                    <strong><?php echo esc_html($isEn ? 'No messages yet' : 'Nenhum recado ainda'); ?></strong>
                    <p><?php echo $isOwnProfile
                        ? esc_html($isEn ? 'Your visitors can leave messages here.' : 'Seus visitantes podem deixar recados aqui.')
                        : esc_html(sprintf($isEn ? 'Be the first to leave a message for %s.' : 'Seja o primeiro a deixar um recado para %s.', $displayName)); ?></p>
                </div>
            </div>
            <?php else : ?>
            <?php foreach ($profileComments as $c) :
                $cInitial = mb_strtoupper(mb_substr($c->author_name, 0, 1));
                $cUrl     = home_url('/perfil/' . $c->author_slug);
                $cDate    = $ptbrAgo((string)($c->created_at ?? ''));
                $canDel   = ($currentUserId > 0) && ($currentUserId === (int)$c->author_id || $currentUserId === $profileUserId);
            ?>
            <div class="perfil-recado" data-recado-id="<?php echo esc_attr((string)$c->id); ?>">
                <a href="<?php echo esc_url($cUrl); ?>" class="perfil-recado__avatar-link">
                    <?php if ($c->author_avatar_url) : ?>
                    <img src="<?php echo esc_url($c->author_avatar_url); ?>" alt="<?php echo esc_attr($c->author_name); ?>" width="44" height="44" class="perfil-recado__avatar" loading="lazy">
                    <?php else : ?>
                    <div class="perfil-recado__avatar perfil-recado__avatar--fallback"><?php echo esc_html($cInitial); ?></div>
                    <?php endif; ?>
                </a>
                <div class="perfil-recado__body">
                    <div class="perfil-recado__meta">
                        <a href="<?php echo esc_url($cUrl); ?>" class="perfil-recado__author"><?php echo esc_html($c->author_name); ?></a>
                        <span class="perfil-recado__meta-sep" aria-hidden="true">·</span>
                        <time class="perfil-recado__time" datetime="<?php echo esc_attr($c->created_at ?? ''); ?>"><?php echo esc_html($cDate); ?></time>
                        <?php if ($canDel) : ?>
                        <button type="button" class="perfil-recado__delete" data-delete-recado="<?php echo esc_attr((string)$c->id); ?>" aria-label="<?php echo esc_attr($isEn ? 'Delete message' : 'Deletar recado'); ?>">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                        </button>
                        <?php endif; ?>
                    </div>
                    <div class="perfil-recado__bubble">
                        <p class="perfil-recado__content"><?php echo esc_html($c->content); ?></p>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if ($commentCount > 20) : ?>
            <button type="button" class="perfil-recados__load-more btn btn--outline btn--sm" id="recados-load-more" data-page="2">
                <?php echo esc_html($isEn ? 'Load more messages' : 'Ver mais recados'); ?>
            </button>
            <?php endif; ?>
            <?php endif; ?>
        </div>

    </div>
</section>

        </div>
    </div>
</section>

</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>

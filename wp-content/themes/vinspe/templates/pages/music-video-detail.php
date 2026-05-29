<?php
/**
 * Page template: Music Video detail — Vinspe social design.
 * Dribbble/Letterboxd quality — cinematic hero, stats bar, community strip, reviews, sidebar.
 */

if (!isset($mv)) {
    wp_die(esc_html__('Videoclipe não encontrado.', 'vinspe'), 404);
}

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';

/* ── Data ── */
$mvId         = (int) ($mv->id ?? 0);
$title        = (string) ($mv->title ?? $mv->title_pt_br ?? '');
$slug         = (string) ($mv->slug ?? '');
$avgRating    = isset($mv->avg_rating)   ? (float) $mv->avg_rating   : null;
$ratingCount  = (int) ($mv->rating_count ?? 0);
$releaseYear  = isset($mv->release_year) ? (int) $mv->release_year   : null;
$duration     = isset($mv->duration_sec) ? (int) $mv->duration_sec   : null;
$description  = (string) ($mv->description_pt_br ?? $mv->description ?? '');
$thumbLarge   = (string) ($mv->thumb_large  ?? $mv->thumb_original ?? '');
$thumbWebp    = (string) ($mv->thumb_webp   ?? '');
$thumbBanner  = (string) ($mv->thumb_banner ?? $thumbLarge);
$artistName   = (string) ($mv->artist_name  ?? '');
$directorName = (string) ($mv->director_name ?? '');
$artistSlug   = (string) ($mv->artist_slug ?? '');
$directorSlug = (string) ($mv->director_slug ?? '');
$likeCount    = (int) ($mv->like_count ?? 0);
$favCount     = (int) ($mv->favorite_count ?? 0);
$reviewCount  = (int) ($mv->review_count ?? $ratingCount);
$isFavorite   = in_array($mvId, $userFavoriteIds ?? [], true);
$isLiked      = !empty(($userLikedObjects ?? [])['music_video:' . $mvId]);

/* Sub-ratings — 4 canonical categories */
$subRatings = [
    'photography' => [
        'label' => $isEn ? 'Photography'    : __('Fotografia',   'vinspe'),
        'tip'   => $isEn ? 'Visual quality' : __('Visuais do clipe', 'vinspe'),
        'value' => isset($mv->avg_photography) ? (float) $mv->avg_photography : null,
    ],
    'creativity'  => [
        'label' => $isEn ? 'Creativity'     : __('Criatividade',  'vinspe'),
        'tip'   => $isEn ? 'Script and artistic creativity' : __('Roteiro e criatividade artística', 'vinspe'),
        'value' => isset($mv->avg_creativity)  ? (float) $mv->avg_creativity  : null,
    ],
    'music'       => [
        'label' => $isEn ? 'Music match'    : __('Match musical', 'vinspe'),
        'tip'   => $isEn ? 'Clip relates to lyrics/melody' : __('O clipe tem relação com a letra/melodia', 'vinspe'),
        'value' => isset($mv->avg_music)       ? (float) $mv->avg_music       : null,
    ],
    'editing'     => [
        'label' => $isEn ? 'Editing'        : __('Edicao', 'vinspe'),
        'tip'   => $isEn ? 'Rhythm, cuts and editing' : __('Ritmo, cortes e montagem', 'vinspe'),
        'value' => isset($mv->avg_editing)     ? (float) $mv->avg_editing     : null,
    ],
];
$hasSubRatings = array_filter($subRatings, static fn($s) => $s['value'] !== null);

/* Embeds */
$primaryEmbed = null;
$otherEmbeds  = [];
if (!empty($embeds)) {
    foreach ($embeds as $embed) {
        if ($embed->is_primary && $embed->status === 'active') {
            $primaryEmbed = $embed;
        } elseif ($embed->status === 'active') {
            $otherEmbeds[] = $embed;
        }
    }
}

/* Build embed URL */
$embedUrl = '';
if ($primaryEmbed) {
    $extId = rawurlencode((string) $primaryEmbed->external_id);
    if ($primaryEmbed->provider === 'youtube') {
        $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $extId . '?rel=0&modestbranding=1';
    } elseif ($primaryEmbed->provider === 'vimeo') {
        $embedUrl = 'https://player.vimeo.com/video/' . $extId . '?title=0&byline=0&portrait=0';
    }
}

/* Duration helper */
$durationStr = '';
if ($duration) {
    $m = intdiv($duration, 60);
    $s = $duration % 60;
    $durationStr = $m . 'min' . ($s > 0 ? ' ' . $s . 's' : '');
}

/* Live page data only; no mocked fallback content. */
$rankPosition = (int) ($mv->rank_position ?? 0);
$rankTrend    = (string) ($mv->rank_trend ?? '');
$communityAvatars = array_values(array_filter(array_map(
    static fn ($review) => (string) ($review->author_avatar_url ?? ''),
    $reviews ?? [],
)));
$communityExtra = max(0, $ratingCount - count($communityAvatars));
$inLists = $inLists ?? [];
$relatedVideos = $relatedVideos ?? [];

/* Review sub-rating labels (4 canonical) */
$subRatingLabels = [
    'photography' => $isEn ? 'Photo'         : __('Foto',          'vinspe'),
    'creativity'  => $isEn ? 'Creativity'    : __('Criatividade',  'vinspe'),
    'music'       => $isEn ? 'Music match'   : __('Match musical', 'vinspe'),
    'editing'     => $isEn ? 'Editing'       : __('Edicao',        'vinspe'),
];
?>

<main id="main-content" class="site-main mv-page" tabindex="-1">

    <!-- ═══════════════════════════════════════════════════════════
         HERO — backdrop + player + info (estilo WakuWaku)
    ═══════════════════════════════════════════════════════════════ -->
    <section class="mv-hero" aria-labelledby="mv-hero-title">

        <!-- Backdrop blur da thumbnail -->
        <div class="mv-hero__backdrop" aria-hidden="true">
            <?php if ($thumbBanner !== '') : ?>
                <img src="<?php echo esc_url($thumbBanner); ?>" alt="" loading="eager" decoding="async">
            <?php endif; ?>
            <div class="mv-hero__backdrop-overlay"></div>
        </div>

        <div class="container mv-hero__inner">

            <!-- Player / Thumbnail -->
            <div class="mv-hero__player-wrap">
                <?php if ($embedUrl !== '') : ?>
                    <div class="mv-hero__player mv-hero__player--facade" data-embed-src="<?php echo esc_url($embedUrl); ?>" data-embed-title="<?php echo esc_attr($title); ?>">
                        <?php if ($thumbLarge !== '') : ?>
                            <img class="mv-hero__player-thumb" src="<?php echo esc_url($thumbLarge); ?>" alt="<?php echo esc_attr($title); ?>" loading="eager" decoding="async">
                        <?php endif; ?>
                        <div class="mv-hero__player-overlay" aria-hidden="true"></div>
                        <button class="mv-hero__play-btn" type="button" aria-label="<?php echo esc_attr(vto('mv.rate_this', 'Reproduzir videoclipe')); ?>">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                        </button>
                        <iframe class="mv-hero__iframe" src="" title="<?php echo esc_attr($title); ?>" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                    </div>
                <?php elseif ($thumbLarge !== '') : ?>
                    <div class="mv-hero__player">
                        <img class="mv-hero__player-thumb" src="<?php echo esc_url($thumbLarge); ?>" alt="<?php echo esc_attr($title); ?>" loading="eager" decoding="async">
                        <div class="mv-hero__player-overlay" aria-hidden="true"></div>
                    </div>
                <?php else : ?>
                    <div class="mv-hero__player mv-hero__player--empty" aria-hidden="true">
                        <span class="mv-hero__player-placeholder"></span>
                    </div>
                <?php endif; ?>

                <!-- Rating abaixo do player -->
                <?php if ($avgRating !== null) : ?>
                    <div class="mv-hero__rating-block">
                        <?php
                        $rating = $avgRating; $size = 'md'; $showNum = false;
                        include get_template_directory() . '/templates/partials/rating-stars.php';
                        ?>
                        <span class="mv-hero__rating-value"><?php echo esc_html(number_format($avgRating, 1)); ?></span>
                        <span class="mv-hero__rating-count">
                            <?php echo esc_html(sprintf($isEn
                            ? ($ratingCount === 1 ? '%d review' : '%d reviews')
                            : ($ratingCount === 1 ? '%d avaliação' : '%d avaliações'),
                            $ratingCount)); ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Info -->
            <div class="mv-hero__info">

                <!-- Breadcrumb -->
                <nav class="mv-breadcrumb" aria-label="<?php echo esc_attr($isEn ? 'Location' : 'Localização'); ?>">
                    <a href="<?php echo esc_url(vinspe_url('/videoclipes')); ?>" data-spa-link><?php echo esc_html($isEn ? 'Music Videos' : 'Videoclipes'); ?></a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page"><?php echo esc_html($title); ?></span>
                </nav>

                <h1 id="mv-hero-title" class="mv-hero__title"><?php echo esc_html($title); ?></h1>

                <!-- Meta chips -->
                <div class="mv-hero__meta">
                    <?php if ($artistName !== '') :
                        $artistUrl = $artistSlug !== '' ? home_url('/artista/' . $artistSlug) : null;
                    ?>
                        <?php if ($artistUrl) : ?>
                        <a class="mv-hero__meta-chip mv-hero__meta-chip--artist mv-hero__meta-chip--link" href="<?php echo esc_url($artistUrl); ?>">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                            <?php echo esc_html($artistName); ?>
                        </a>
                        <?php else : ?>
                        <span class="mv-hero__meta-chip mv-hero__meta-chip--artist">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                            <?php echo esc_html($artistName); ?>
                        </span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($releaseYear !== null) : ?>
                        <span class="mv-hero__meta-chip">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <?php echo esc_html((string) $releaseYear); ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($durationStr !== '') : ?>
                        <span class="mv-hero__meta-chip">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <?php echo esc_html($durationStr); ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($directorName !== '') :
                        $directorUrl = $directorSlug !== '' ? home_url('/diretor/' . $directorSlug) : null;
                    ?>
                        <?php /* Diretor removido dos meta chips — aparece na Ficha Técnica expansível abaixo */ ?>
                    <?php endif; ?>
                </div>

                <!-- Ficha técnica expansível -->
                <?php
                $hasTechnicalInfo = $directorName !== '' || $releaseYear !== null || $durationStr !== '';
                if ($hasTechnicalInfo) :
                ?>
                <details class="mv-hero__ficha" id="mv-ficha-tecnica">
                    <summary class="mv-hero__ficha-toggle">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 9h6M9 12h6M9 15h4"/></svg>
                        <?php echo esc_html($isEn ? 'Technical sheet' : 'Ficha técnica'); ?>
                        <svg class="mv-hero__ficha-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </summary>
                    <div class="mv-hero__ficha-body">
                        <?php if ($directorName !== '') :
                            $directorUrl = $directorSlug !== '' ? home_url('/diretor/' . $directorSlug) : null;
                        ?>
                        <div class="mv-hero__ficha-row">
                            <span class="mv-hero__ficha-label"><?php echo esc_html($isEn ? 'Direction' : 'Direção'); ?></span>
                            <?php if ($directorUrl) : ?>
                                <a class="mv-hero__ficha-value mv-hero__ficha-value--link" href="<?php echo esc_url($directorUrl); ?>"><?php echo esc_html($directorName); ?></a>
                            <?php else : ?>
                                <span class="mv-hero__ficha-value"><?php echo esc_html($directorName); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($releaseYear !== null) : ?>
                        <div class="mv-hero__ficha-row">
                            <span class="mv-hero__ficha-label"><?php echo esc_html($isEn ? 'Year' : 'Ano'); ?></span>
                            <span class="mv-hero__ficha-value"><?php echo esc_html((string) $releaseYear); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($durationStr !== '') : ?>
                        <div class="mv-hero__ficha-row">
                            <span class="mv-hero__ficha-label"><?php echo esc_html($isEn ? 'Duration' : 'Duração'); ?></span>
                            <span class="mv-hero__ficha-value"><?php echo esc_html($durationStr); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </details>
                <?php endif; ?>

                <!-- Action buttons -->
                <div class="mv-hero__actions" role="group" aria-label="<?php echo esc_attr($isEn ? 'Actions' : 'Ações'); ?>">
                    <a class="btn btn--primary mv-hero__btn-review<?php echo !empty($userReview) ? ' is-reviewed' : ''; ?>" href="#review-composer" data-review-cta>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="<?php echo !empty($userReview) ? 'currentColor' : 'none'; ?>" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                        <?php echo esc_html(!empty($userReview) ? ($isEn ? 'Reviewed' : __('Avaliado', 'vinspe')) : ($isEn ? 'Rate' : __('Avaliar', 'vinspe'))); ?>
                    </a>
                    <?php
                    $music_video_id = $mvId;
                    $is_favorite = $isFavorite;
                    include get_template_directory() . '/templates/partials/favorite-button.php';
                    include get_template_directory() . '/templates/partials/add-to-list-button.php';
                    ?>
                </div>

                <!-- Descrição -->
                <?php if ($description !== '') : ?>
                    <p class="mv-hero__description"><?php echo esc_html(wp_trim_words($description, 40)); ?></p>
                <?php endif; ?>

                <!-- Sub-ratings visuais -->
                <?php if (!empty($hasSubRatings)) : ?>
                    <div class="mv-hero__subratings" aria-label="<?php echo esc_attr($isEn ? 'Sub-scores' : 'Subnotas'); ?>">
                        <?php foreach ($subRatings as $key => $sub) :
                            if ($sub['value'] === null) continue;
                            $pct = ($sub['value'] / 10) * 100;
                        ?>
                            <div class="mv-subnote">
                                <span class="mv-subnote__label"><?php echo esc_html($sub['label']); ?></span>
                                <div class="mv-subnote__bar" role="progressbar" aria-valuenow="<?php echo esc_attr(number_format($sub['value'], 1)); ?>" aria-valuemin="0" aria-valuemax="10" aria-label="<?php echo esc_attr($sub['label'] . ': ' . number_format($sub['value'], 1)); ?>">
                                    <span class="mv-subnote__fill" style="width: <?php echo esc_attr(number_format($pct, 1)); ?>%"></span>
                                </div>
                                <span class="mv-subnote__value"><?php echo esc_html(number_format($sub['value'], 1)); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

            </div><!-- /.mv-hero__info -->
        </div><!-- /.container -->
    </section>

    <!-- ═══════════════════════════════════════════════════════════
         STATS BAR — números sociais rápidos
    ═══════════════════════════════════════════════════════════════ -->
    <div class="mv-stats-bar">
        <div class="container mv-stats-bar__inner">
            <div class="mv-stat">
                <span class="mv-stat__value"><?php echo esc_html(number_format($avgRating ?? 0, 1)); ?></span>
                <span class="mv-stat__label"><?php echo esc_html($isEn ? 'Overall avg.' : 'Média geral'); ?></span>
            </div>
            <div class="mv-stat-sep" aria-hidden="true"></div>
            <div class="mv-stat">
                <span class="mv-stat__value"><?php echo esc_html(number_format($ratingCount)); ?></span>
                <span class="mv-stat__label"><?php echo esc_html($isEn ? 'Reviews' : 'Avaliações'); ?></span>
            </div>
            <div class="mv-stat-sep" aria-hidden="true"></div>
            <?php if ($rankPosition > 0) : ?>
                <div class="mv-stat">
                    <span class="mv-stat__value">#<?php echo esc_html((string) $rankPosition); ?></span>
                    <span class="mv-stat__label">
                        <?php echo esc_html($isEn ? 'Ranking' : 'Ranking'); ?>
                        <?php if ($rankTrend === 'up') : ?>
                            <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="mv-stat__trend mv-stat__trend--up" aria-label="<?php echo esc_attr($isEn ? 'Rising' : 'Subindo'); ?>"><path d="M18 15l-6-6-6 6"/></svg>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="mv-stat-sep" aria-hidden="true"></div>
            <?php endif; ?>
            <div class="mv-stat">
                <span class="mv-stat__value" data-favorite-count="<?php echo esc_attr((string) $mvId); ?>"><?php echo esc_html(number_format($favCount)); ?></span>
                <span class="mv-stat__label"><?php echo esc_html($isEn ? 'Favorites' : 'Favoritos'); ?></span>
            </div>
            <div class="mv-stat-sep" aria-hidden="true"></div>
            <div class="mv-stat">
                <span class="mv-stat__value" data-like-count="music_video:<?php echo esc_attr((string) $mvId); ?>"><?php echo esc_html(number_format($likeCount)); ?></span>
                <span class="mv-stat__label"><?php echo esc_html($isEn ? 'Likes' : 'Curtidas'); ?></span>
            </div>

            <!-- Avatares da comunidade -->
            <?php if (!empty($communityAvatars) || $ratingCount > 0) : ?>
            <div class="mv-community-strip" aria-label="<?php esc_attr_e('Avaliado pela comunidade', 'vinspe'); ?>">
                <div class="mv-community-strip__avatars">
                    <?php foreach (array_slice($communityAvatars, 0, 5) as $avatarUrl) : ?>
                        <img src="<?php echo esc_url($avatarUrl); ?>" alt="" loading="lazy" decoding="async" width="28" height="28">
                    <?php endforeach; ?>
                </div>
                <?php if ($communityExtra > 0) : ?>
                    <span class="mv-community-strip__extra">+<?php echo esc_html(number_format($communityExtra)); ?></span>
                <?php endif; ?>
                <span class="mv-community-strip__text"><?php echo esc_html($isEn ? 'reviewed' : 'avaliaram'); ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="container mv-body">

        <!-- Main column -->
        <div class="mv-main">

            <!-- ── Review composer ── -->
            <?php if (is_user_logged_in()) :
                $userReview = $userReview ?? null;
                include get_template_directory() . '/templates/partials/review-composer.php';
            else : ?>
                <div class="mv-login-prompt">
                    <p><?php echo esc_html($isEn ? 'Sign in to rate this music video.' : 'Faça login para avaliar este videoclipe.'); ?></p>
                    <a class="btn btn--primary" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>"><?php echo esc_html(vto('nav.signin', 'Entrar')); ?></a>
                </div>
            <?php endif; ?>

            <!-- ── Reviews list ── -->
            <?php
            // Helper de data pt-BR — definido aqui para estar disponível no closure abaixo
            $ptbrDate = static function (string $datetimeStr): string {
                if ($datetimeStr === '') return '';
                $ts = strtotime($datetimeStr);
                if ($ts === false) return '';
                $months = [
                    1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr',
                    5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago',
                    9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez',
                ];
                $day  = (int) gmdate('j', $ts);
                $mon  = $months[(int) gmdate('n', $ts)];
                $year = gmdate('Y', $ts);
                $h    = gmdate('H', $ts);
                $m    = gmdate('i', $ts);
                return "{$day} de {$mon} de {$year} às {$h}h{$m}";
            };
            ?>
            <section class="mv-reviews" aria-labelledby="reviews-heading">
                <div class="mv-reviews__header">
                    <h2 id="reviews-heading" class="mv-reviews__title">
                        <?php echo esc_html($isEn ? 'Reviews' : 'Avaliações'); ?>
                        <?php if ($ratingCount > 0) : ?>
                            <span class="mv-reviews__count"><?php echo esc_html((string) $ratingCount); ?></span>
                        <?php endif; ?>
                    </h2>
                    <?php if ($avgRating !== null) : ?>
                        <div class="mv-reviews__avg">
                            <span class="mv-reviews__avg-value"><?php echo esc_html(number_format($avgRating, 1)); ?></span>
                            <span class="mv-reviews__avg-label"><?php echo esc_html($isEn ? 'avg.' : 'média'); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="mv-reviews__list" id="reviews-list" aria-live="polite" aria-busy="false">
                    <?php if (!empty($reviews)) :
                        foreach ($reviews as $review) :
                            $reviewId    = (int) ($review->id ?? 0);
                            $reviewRating = isset($review->rating) ? (float) $review->rating : null;
                            $reviewText  = (string) ($review->review_text ?? '');
                            $reviewDate  = (string) ($review->created_at ?? '');
                            $reviewLikes = (int) ($review->like_count ?? 0);
                            $authorName  = (string) ($review->author_name ?? __('Usuário', 'vinspe'));
                            $authorSlug  = (string) ($review->author_slug ?? '');
                            $authorAvatar = (string) ($review->author_avatar_url ?? '');
                            $reviewSubs  = (array) ($review->sub_ratings ?? []);
                            $dateFormatted = $ptbrDate($reviewDate);
                    ?>
                        <article class="mv-review-card" id="review-<?php echo esc_attr((string) $reviewId); ?>" aria-label="<?php echo esc_attr(sprintf(__('Review de %s', 'vinspe'), $authorName)); ?>">

                            <header class="mv-review-card__header">
                                <a class="mv-review-card__author" href="<?php echo esc_url(home_url('/perfil/' . $authorSlug)); ?>" data-spa-link>
                                    <?php if ($authorAvatar !== '') : ?>
                                        <img class="mv-review-card__avatar" src="<?php echo esc_url($authorAvatar); ?>" alt="<?php echo esc_attr($authorName); ?>" loading="lazy" decoding="async" width="40" height="40">
                                    <?php else : ?>
                                        <span class="mv-review-card__avatar mv-review-card__avatar--fallback"><?php echo esc_html(mb_strtoupper(mb_substr($authorName, 0, 1))); ?></span>
                                    <?php endif; ?>
                                    <div class="mv-review-card__author-info">
                                        <strong><?php echo esc_html($authorName); ?></strong>
                                        <?php if ($dateFormatted !== '') : ?>
                                            <time datetime="<?php echo esc_attr($reviewDate); ?>"><?php echo esc_html($dateFormatted); ?></time>
                                        <?php endif; ?>
                                    </div>
                                </a>

                                <?php if ($reviewRating !== null) : ?>
                                    <div class="mv-review-card__rating">
                                        <span class="mv-review-card__rating-value"><?php echo esc_html(number_format($reviewRating, 1)); ?></span>
                                        <?php
                                        $rating = $reviewRating; $size = 'sm'; $showNum = false;
                                        include get_template_directory() . '/templates/partials/rating-stars.php';
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </header>

                            <?php if ($reviewText !== '') : ?>
                                <div class="mv-review-card__body">
                                    <p class="mv-review-card__text"><?php echo esc_html($reviewText); ?></p>
                                </div>
                            <?php endif; ?>

                            <!-- Sub-ratings da review -->
                            <?php if (!empty($reviewSubs)) : ?>
                                <div class="mv-review-card__subs">
                                    <?php
                                    $subLabels = [
                                'photography' => $isEn ? 'Photo'  : __('Foto', 'vinspe'),
                                'music'       => $isEn ? 'Music'  : __('Música', 'vinspe'),
                                'editing'     => $isEn ? 'Edit.'  : __('Edição', 'vinspe'),
                                'creativity'  => $isEn ? 'Creat.' : __('Cria.', 'vinspe'),
                            ];
                                    foreach ($reviewSubs as $k => $v) :
                                        if (!isset($subLabels[$k])) continue;
                                    ?>
                                        <span class="mv-review-card__sub">
                                            <span class="mv-review-card__sub-label"><?php echo esc_html($subLabels[$k]); ?></span>
                                            <span class="mv-review-card__sub-value"><?php echo esc_html(number_format((float) $v, 1)); ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <footer class="mv-review-card__footer">
                                <?php $reviewLiked = !empty(($userLikedObjects ?? [])['review:' . $reviewId]); ?>
                                <button type="button" class="mv-review-card__like btn-like<?php echo $reviewLiked ? ' is-active' : ''; ?>" data-object-type="review" data-object-id="<?php echo esc_attr((string) $reviewId); ?>" aria-pressed="<?php echo $reviewLiked ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr(sprintf(__('Curtir review de %s', 'vinspe'), $authorName)); ?>">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                    <span aria-live="polite" aria-atomic="true"><?php echo $reviewLikes > 0 ? esc_html((string) $reviewLikes) : ''; ?></span>
                                </button>
                                <button type="button" class="mv-review-card__reply-toggle" data-review-reply-toggle="<?php echo esc_attr((string) $reviewId); ?>" data-parent-id="" data-parent-author="<?php echo esc_attr($authorName); ?>">
                                    <?php echo esc_html($isEn ? 'Reply' : 'Responder'); ?>
                                </button>
                            </footer>

                            <div class="mv-review-thread" data-review-thread="<?php echo esc_attr((string) $reviewId); ?>">
                                <?php
                                $thread = $reviewComments[$reviewId] ?? ['roots' => [], 'replies' => []];
                                $renderCommentThread = function (array $comments, array $replies, int $depth = 0) use (&$renderCommentThread, $reviewId, $userLikedObjects, $ptbrDate, $isEn): void {
                                    foreach ($comments as $comment) :
                                        $commentId         = (int) ($comment->id ?? 0);
                                        $commentAuthor     = (string) ($comment->author_name ?? __('Usuario', 'vinspe'));
                                        $commentAvatar     = (string) ($comment->author_avatar_url ?? '');
                                        $commentTs         = (string) ($comment->created_at ?? '');
                                        $commentDate       = $ptbrDate($commentTs);
                                        $commentText       = (string) ($comment->comment_text ?? '');
                                        $parentAuthor      = (string) ($comment->parent_author_name ?? '');
                                        $commentLikes      = (int) ($comment->like_count ?? 0);
                                        $commentLiked      = !empty(($userLikedObjects ?? [])['comment:' . $commentId]);
                                        $commentOwnedByMe  = is_user_logged_in() && get_current_user_id() === (int) ($comment->user_id ?? -1);
                                        $className         = 'mv-review-comment' . ($depth > 0 ? ' mv-review-comment--reply' : '');
                                ?>
                                        <article class="<?php echo esc_attr($className); ?>" data-comment-id="<?php echo esc_attr((string) $commentId); ?>">
                                            <?php if ($commentAvatar !== '') : ?>
                                                <img src="<?php echo esc_url($commentAvatar); ?>" alt="<?php echo esc_attr($commentAuthor); ?>" loading="lazy" decoding="async" width="28" height="28">
                                            <?php else : ?>
                                                <span class="mv-review-comment__avatar"><?php echo esc_html(mb_strtoupper(mb_substr($commentAuthor, 0, 1))); ?></span>
                                            <?php endif; ?>
                                            <div class="mv-review-comment__content">
                                                <header>
                                                    <strong><?php echo esc_html($commentAuthor); ?></strong>
                                                    <?php if ($commentDate !== '') : ?><time><?php echo esc_html($commentDate); ?></time><?php endif; ?>
                                                </header>
                                                <p>
                                                    <?php if ($parentAuthor !== '' && $depth > 0) : ?>
                                                        <span class="mv-review-comment__mention">@<?php echo esc_html($parentAuthor); ?></span>
                                                    <?php endif; ?>
                                                    <?php echo esc_html($commentText); ?>
                                                </p>
                                                <div class="mv-review-comment__actions">
                                                    <button
                                                        type="button"
                                                        class="mv-review-comment__like<?php echo $commentLiked ? ' is-active' : ''; ?>"
                                                        data-object-type="comment"
                                                        data-object-id="<?php echo esc_attr((string) $commentId); ?>"
                                                        aria-pressed="<?php echo $commentLiked ? 'true' : 'false'; ?>"
                                                        aria-label="<?php echo esc_attr(sprintf(__('Curtir resposta de %s', 'vinspe'), $commentAuthor)); ?>"
                                                    >
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="<?php echo $commentLiked ? 'currentColor' : 'none'; ?>" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                                        <span aria-live="polite" aria-atomic="true"><?php echo $commentLikes > 0 ? esc_html((string) $commentLikes) : ''; ?></span>
                                                    </button>
                                                    <button type="button" class="mv-review-comment__reply" data-review-reply-toggle="<?php echo esc_attr((string) $reviewId); ?>" data-parent-id="<?php echo esc_attr((string) $commentId); ?>" data-parent-author="<?php echo esc_attr($commentAuthor); ?>">
                                                        <?php echo esc_html($isEn ? 'Reply' : 'Responder'); ?>
                                                    </button>
                                                    <?php if ($commentOwnedByMe) : ?>
                                                        <button type="button" class="mv-review-comment__edit" data-comment-edit="<?php echo esc_attr((string) $commentId); ?>" aria-label="<?php echo esc_attr($isEn ? 'Edit reply' : 'Editar resposta'); ?>">
                                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                                            <?php echo esc_html($isEn ? 'Edit' : 'Editar'); ?>
                                                        </button>
                                                        <button type="button" class="mv-review-comment__delete" data-comment-delete="<?php echo esc_attr((string) $commentId); ?>" aria-label="<?php echo esc_attr($isEn ? 'Delete reply' : 'Deletar resposta'); ?>">
                                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                                                            <?php echo esc_html($isEn ? 'Delete' : 'Deletar'); ?>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                                <!-- inline edit form -->
                                                <?php if ($commentOwnedByMe) : ?>
                                                <form class="mv-review-comment__edit-form" data-comment-edit-form="<?php echo esc_attr((string) $commentId); ?>" hidden>
                                                    <textarea name="comment_text" rows="2" maxlength="1200"><?php echo esc_textarea($commentText); ?></textarea>
                                                    <div class="mv-review-comment__edit-actions">
                                                        <button type="submit"><?php echo esc_html($isEn ? 'Save' : 'Salvar'); ?></button>
                                                        <button type="button" data-comment-edit-cancel="<?php echo esc_attr((string) $commentId); ?>"><?php echo esc_html($isEn ? 'Cancel' : 'Cancelar'); ?></button>
                                                    </div>
                                                </form>
                                                <?php endif; ?>
                                                <!-- children always present so JS can always find where to insert replies -->
                                                <div class="mv-review-comment__children"><?php if (!empty($replies[$commentId])) : $renderCommentThread($replies[$commentId], $replies, $depth + 1); endif; ?></div>
                                            </div>
                                        </article>
                                <?php
                                    endforeach;
                                };
                                $renderCommentThread($thread['roots'], $thread['replies']);
                                ?>
                            </div>

                            <?php if (is_user_logged_in()) : ?>
                                <form class="mv-review-reply-form" data-review-reply-form data-review-id="<?php echo esc_attr((string) $reviewId); ?>" hidden>
                                    <input type="hidden" name="parent_id" value="">
                                    <textarea name="comment_text" rows="2" maxlength="1200" placeholder="<?php echo esc_attr($isEn ? 'Reply to this review...' : 'Responder essa avaliacao...'); ?>"></textarea>
                                    <button type="submit"><?php echo esc_html($isEn ? 'Submit reply' : 'Enviar resposta'); ?></button>
                                </form>
                            <?php endif; ?>

                        </article>
                    <?php endforeach;
                    else : ?>
                        <div class="mv-reviews__empty">
                            <p><?php echo esc_html($isEn ? 'Be the first to review this music video.' : 'Seja o primeiro a avaliar este videoclipe.'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

        </div><!-- /.mv-main -->

        <!-- Sidebar -->
        <aside class="mv-sidebar" aria-label="<?php esc_attr_e('Informações adicionais', 'vinspe'); ?>">

            <!-- Ficha técnica -->
            <div class="mv-sidebar__card">
                <div class="mv-sidebar__topline">
                    <h3 class="mv-sidebar__heading"><?php echo esc_html($isEn ? 'Technical sheet' : 'Ficha técnica'); ?></h3>
                    <?php if ($avgRating !== null) : ?>
                        <span class="mv-sidebar__score"><?php echo esc_html(number_format($avgRating, 1)); ?></span>
                    <?php endif; ?>
                </div>
                <dl class="mv-sidebar__dl mv-sidebar__dl--elevated">
                    <?php if ($artistName !== '') : ?>
                        <div class="mv-sidebar__fact">
                            <dt><?php echo esc_html($isEn ? 'Artist' : 'Artista'); ?></dt>
                            <dd>
                                <?php if ($artistSlug !== '') : ?>
                                <a href="<?php echo esc_url(home_url('/artista/' . $artistSlug)); ?>" class="mv-sidebar__fact-link">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                                    <?php echo esc_html($artistName); ?>
                                </a>
                                <?php else : ?>
                                <?php echo esc_html($artistName); ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($directorName !== '') : ?>
                        <div class="mv-sidebar__fact">
                            <dt><?php echo esc_html($isEn ? 'Direction' : 'Direção'); ?></dt>
                            <dd>
                                <?php if ($directorSlug !== '') : ?>
                                <a href="<?php echo esc_url(home_url('/diretor/' . $directorSlug)); ?>" class="mv-sidebar__fact-link">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="1"/><path d="M20.2 20.2c2.04-2.03.02-7.36-4.5-11.9C11.17 3.76 5.84 1.74 3.8 3.8c-2.04 2.04-.02 7.37 4.5 11.9 4.52 4.52 9.85 6.54 11.9 4.5z"/></svg>
                                    <?php echo esc_html($directorName); ?>
                                </a>
                                <?php else : ?>
                                <?php echo esc_html($directorName); ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($releaseYear !== null) : ?>
                        <div class="mv-sidebar__fact">
                            <dt><?php echo esc_html($isEn ? 'Year' : 'Ano'); ?></dt>
                            <dd><?php echo esc_html((string) $releaseYear); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($durationStr !== '') : ?>
                        <div class="mv-sidebar__fact">
                            <dt><?php echo esc_html($isEn ? 'Duration' : 'Duração'); ?></dt>
                            <dd><?php echo esc_html($durationStr); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($avgRating !== null) : ?>
                        <div class="mv-sidebar__fact mv-sidebar__fact--rating">
                            <dt><?php echo esc_html($isEn ? 'Average' : 'Média'); ?></dt>
                            <dd class="mv-sidebar__rating"><?php echo esc_html(number_format($avgRating, 1)); ?> <span><?php echo esc_html($isEn
                                ? sprintf('/ %d review%s', $ratingCount, $ratingCount !== 1 ? 's' : '')
                                : sprintf(_n('/ %d avaliação', '/ %d avaliações', $ratingCount, 'vinspe'), $ratingCount)); ?></span></dd>
                        </div>
                    <?php endif; ?>
                </dl>
            </div>

            <!-- Outros embeds -->
            <?php if (!empty($otherEmbeds)) : ?>
                <div class="mv-sidebar__card">
                    <h3 class="mv-sidebar__heading"><?php echo esc_html($isEn ? 'Other videos' : 'Outros vídeos'); ?></h3>
                    <ul class="mv-sidebar__embeds" role="list">
                        <?php foreach ($otherEmbeds as $embed) :
                            $eType = ucfirst((string) $embed->embed_type);
                            $eUrl  = $embed->provider === 'youtube'
                                ? 'https://www.youtube.com/watch?v=' . rawurlencode((string) $embed->external_id)
                                : 'https://vimeo.com/' . rawurlencode((string) $embed->external_id);
                        ?>
                            <li>
                                <a class="mv-sidebar__embed-link" href="<?php echo esc_url($eUrl); ?>" target="_blank" rel="noopener noreferrer">
                                    <span class="mv-sidebar__embed-type"><?php echo esc_html($eType); ?></span>
                                    <span class="mv-sidebar__embed-provider"><?php echo esc_html(strtoupper((string) $embed->provider)); ?></span>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/></svg>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Ad slot -->
            <?php
            $position = 'sidebar';
            $creative = null;
            include get_template_directory() . '/templates/partials/ad-slot.php';
            ?>

            <!-- Listas que contêm este clipe -->
            <?php if (!empty($inLists)) : ?>
                <div class="mv-sidebar__card">
                    <h3 class="mv-sidebar__heading"><?php echo esc_html($isEn ? 'Appears in lists' : 'Aparece nas listas'); ?></h3>
                    <ul class="mv-sidebar__lists" role="list">
                        <?php foreach ($inLists as $l) : ?>
                            <li class="mv-sidebar__list-item">
                                <a href="<?php echo esc_url(home_url('/listas/' . (int) ($l->id ?? 0))); ?>" class="mv-sidebar__list-link" data-spa-link>
                                    <span class="mv-sidebar__list-icon" aria-hidden="true">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
                                    </span>
                                    <span class="mv-sidebar__list-info">
                                        <strong><?php echo esc_html((string)($l->title ?? '')); ?></strong>
                                        <small><?php echo esc_html((string)($l->creator ?? '')); ?></small>
                                    </span>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <a class="mv-sidebar__see-all" href="<?php echo esc_url(home_url('/listas')); ?>" data-spa-link><?php esc_html_e('Ver todas as listas', 'vinspe'); ?> →</a>
                </div>
            <?php endif; ?>

        </aside><!-- /.mv-sidebar -->

    </div><!-- /.mv-body -->

    <!-- ═══════════════════════════════════════════════════════════
         VÍDEOS RELACIONADOS — do mesmo artista
    ═══════════════════════════════════════════════════════════════ -->
    <?php if (!empty($relatedVideos)) : ?>
        <section class="mv-related" aria-labelledby="related-heading">
            <div class="container">
                <div class="mv-related__header">
                    <div>
                        <p class="mv-related__eyebrow"><?php echo esc_html($artistName); ?></p>
                        <h2 id="related-heading" class="mv-related__title"><?php esc_html_e('Mais do artista', 'vinspe'); ?></h2>
                    </div>
                    <?php if ($artistName !== '') : ?>
                        <a class="btn btn--outline btn--sm" href="<?php echo esc_url(home_url('/videoclipes?artist=' . urlencode($artistName))); ?>" data-spa-link><?php esc_html_e('Ver discografia', 'vinspe'); ?></a>
                    <?php endif; ?>
                </div>
                <div class="mv-related__grid">
                    <?php foreach ($relatedVideos as $rel) :
                        $relSlug  = (string) ($rel->slug ?? '');
                        if ($relSlug === '') {
                            continue;
                        }
                        $relUrl   = home_url('/videoclipe/' . $relSlug);
                        $relThumb = (string) ($rel->thumb_large ?? '');
                        $relRating = isset($rel->avg_rating) ? (float) $rel->avg_rating : null;
                    ?>
                        <a class="mv-related-card" href="<?php echo esc_url($relUrl); ?>" data-spa-link>
                            <div class="mv-related-card__thumb">
                                <?php if ($relThumb !== '') : ?>
                                    <img src="<?php echo esc_url($relThumb); ?>" alt="<?php echo esc_attr((string)($rel->title ?? '')); ?>" loading="lazy" decoding="async" width="320" height="180">
                                <?php endif; ?>
                                <div class="mv-related-card__overlay" aria-hidden="true"></div>
                                <?php if ($relRating !== null) : ?>
                                    <span class="mv-related-card__rating">★ <?php echo esc_html(number_format($relRating, 1)); ?></span>
                                <?php endif; ?>
                                <span class="mv-related-card__play" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                                </span>
                            </div>
                            <div class="mv-related-card__body">
                                <strong class="mv-related-card__title"><?php echo esc_html((string)($rel->title ?? '')); ?></strong>
                                <span class="mv-related-card__artist"><?php echo esc_html((string)($rel->artist_name ?? '')); ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

</main>

<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();
?>


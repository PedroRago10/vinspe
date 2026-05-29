<?php

declare(strict_types=1);

if (!isset($mv)) {
    return;
}

$id = (int) ($mv->id ?? $mv->ID ?? 0);
$slug = (string) ($mv->slug ?? $mv->post_name ?? '');
$title = (string) ($mv->title ?? $mv->post_title ?? $mv->title_pt_br ?? (vinspe_lang() === 'en' ? 'Untitled music video' : __('Videoclipe sem titulo', 'vinspe')));
$artist = (string) ($mv->artist_name ?? $mv->artist ?? '');
$year = isset($mv->release_year) ? (int) $mv->release_year : null;
$rating = isset($mv->avg_rating) ? (float) $mv->avg_rating : null;
$ratingCount = (int) ($mv->rating_count ?? 0);
$thumb = (string) ($mv->thumb_large ?? $mv->thumbnail_url ?? $mv->thumb_original ?? '');
$webp = (string) ($mv->thumb_webp ?? '');
$url = $slug !== '' ? home_url('/videoclipe/' . $slug) : '#';
$badge = (string) ($mv->_badge ?? '');

$fallbackGradients = [
    'linear-gradient(135deg, #36070e 0%, #bc1f2e 48%, #11090b 100%)',
    'linear-gradient(135deg, #090a16 0%, #263a7e 48%, #08080a 100%)',
    'linear-gradient(135deg, #071711 0%, #178a55 45%, #08080a 100%)',
    'linear-gradient(135deg, #1b1206 0%, #d46b1f 48%, #090807 100%)',
];
$fallbackBg = (string) ($mv->_gradient ?? $fallbackGradients[$id % count($fallbackGradients)]);
?>
<article class="video-card" data-video-card data-mv-id="<?php echo esc_attr((string) $id); ?>">
    <a
        class="video-card__media"
        href="<?php echo esc_url($url); ?>"
        data-spa-link
        tabindex="-1"
        aria-hidden="true"
        style="<?php echo $thumb === '' ? 'background: ' . esc_attr($fallbackBg) . ';' : ''; ?>"
    >
        <?php if ($thumb !== '') : ?>
            <picture>
                <?php if ($webp !== '') : ?>
                    <source srcset="<?php echo esc_url($webp); ?>" type="image/webp">
                <?php endif; ?>
                <img class="video-card__image" src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" decoding="async" width="640" height="360">
            </picture>
        <?php else : ?>
            <div class="video-card__placeholder" aria-hidden="true">
                <span class="video-card__placeholder-beam video-card__placeholder-beam--one"></span>
                <span class="video-card__placeholder-beam video-card__placeholder-beam--two"></span>
                <span class="video-card__placeholder-frame"></span>
            </div>
        <?php endif; ?>

        <span class="video-card__overlay" aria-hidden="true"></span>

        <?php if ($badge !== '') : ?>
            <span class="video-card__context-badge" aria-hidden="true"><?php echo esc_html($badge); ?></span>
        <?php endif; ?>

        <?php if ($rating !== null) : ?>
            <span class="video-card__rating-badge" aria-hidden="true">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"></path>
                </svg>
                <?php echo esc_html(number_format($rating, 1)); ?>
            </span>
        <?php endif; ?>

        <span class="video-card__play" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                <path d="M8 5v14l11-7z"></path>
            </svg>
        </span>
    </a>

    <div class="video-card__body">
        <div class="video-card__meta">
            <?php if ($artist !== '') : ?>
                <span class="video-card__artist"><?php echo esc_html($artist); ?></span>
            <?php endif; ?>
            <?php if ($year !== null) : ?>
                <span class="video-card__year"><?php echo esc_html((string) $year); ?></span>
            <?php endif; ?>
        </div>

        <h3 class="video-card__title">
            <a href="<?php echo esc_url($url); ?>" data-spa-link><?php echo esc_html($title); ?></a>
        </h3>

        <div class="video-card__footer">
            <span class="video-card__review-count">
                <?php
                $isEn = vinspe_lang() === 'en';
                echo esc_html($isEn
                    ? sprintf('%d review%s', $ratingCount, $ratingCount !== 1 ? 's' : '')
                    : sprintf(_n('%d review', '%d reviews', max(1, $ratingCount), 'vinspe'), $ratingCount));
                ?>
            </span>
            <div class="video-card__actions" aria-label="<?php echo esc_attr($isEn ? 'Quick actions' : 'Acoes rapidas'); ?>">
                <?php $music_video_id = $id; $is_favorite = in_array($id, $userFavoriteIds ?? [], true); include __DIR__ . '/favorite-button.php'; ?>
                <?php $object_type = 'music_video'; $object_id = $id; $like_count = (int) ($mv->like_count ?? 0); $is_liked = !empty(($userLikedObjects ?? [])['music_video:' . $id]); include __DIR__ . '/like-button.php'; ?>
                <?php include __DIR__ . '/add-to-list-button.php'; ?>
            </div>
        </div>
    </div>
</article>

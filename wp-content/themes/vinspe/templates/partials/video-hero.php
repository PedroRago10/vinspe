<?php

declare(strict_types=1);

if (!isset($mv)) {
    return;
}

$title = (string) ($mv->title ?? $mv->title_pt_br ?? __('Videoclipe', 'vinspe'));
$description = (string) ($mv->description ?? $mv->description_pt_br ?? '');
$year = isset($mv->release_year) ? (int) $mv->release_year : null;
?>
<section class="video-hero" aria-labelledby="video-hero-title">
    <div class="video-hero__player">
        <?php if (!empty($primaryEmbedUrl)) : ?>
            <iframe class="embed-responsive__iframe" src="<?php echo esc_url((string) $primaryEmbedUrl); ?>" title="<?php echo esc_attr($title); ?>" loading="lazy" allowfullscreen></iframe>
        <?php else : ?>
            <img src="<?php echo esc_url((string) ($mv->thumb_large ?? get_template_directory_uri() . '/assets/src/images/vinspe-logotipo.jpg')); ?>" alt="<?php echo esc_attr($title); ?>" loading="eager" decoding="async" />
        <?php endif; ?>
    </div>
    <div class="video-hero__content">
        <p class="section__eyebrow"><?php esc_html_e('Videoclipe', 'vinspe'); ?></p>
        <h1 id="video-hero-title" class="video-hero__title"><?php echo esc_html($title); ?></h1>
        <p class="video-hero__meta">
            <?php echo esc_html($year ? (string) $year : __('Ano não informado', 'vinspe')); ?>
        </p>
        <?php if ($description !== '') : ?>
            <p><?php echo esc_html(wp_trim_words($description, 32)); ?></p>
        <?php endif; ?>
        <div class="video-hero__actions">
            <a class="btn btn--primary" href="#review-composer"><?php esc_html_e('Avaliar', 'vinspe'); ?></a>
            <?php $music_video_id = (int) ($mv->id ?? 0); $is_favorite = in_array($music_video_id, $userFavoriteIds ?? [], true); include __DIR__ . '/favorite-button.php'; ?>
            <?php include __DIR__ . '/add-to-list-button.php'; ?>
        </div>
    </div>
</section>

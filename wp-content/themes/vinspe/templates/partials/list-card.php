<?php

declare(strict_types=1);

if (!isset($list)) {
    return;
}

$id = (int) ($list->id ?? 0);
$title = (string) ($list->title ?? __('Lista sem título', 'vinspe'));
$description = (string) ($list->description ?? '');
$count = (int) ($list->item_count ?? 0);
$creator = (string) ($list->creator_name ?? $list->author_name ?? '');
$creatorAvatar = (string) ($list->creator_avatar_url ?? '');
$url = home_url('/listas/' . $id);
$thumbs = !empty($list->cover_thumbs) && is_array($list->cover_thumbs) ? array_slice($list->cover_thumbs, 0, 4) : [];
$sampleItems = (array) ($list->sample_titles ?? []);
if (empty($sampleItems)) {
    $sampleFallbacks = [
        ['Bad Romance', 'Single Ladies', 'Toxic'],
        ['Thriller', 'Formation', 'HUMBLE.'],
        ['Sledgehammer', 'Take On Me', 'Bad Romance'],
        ['HUMBLE.', 'Thriller', 'Formation'],
    ];
    $sampleItems = $sampleFallbacks[$id % count($sampleFallbacks)];
}
$coverColors = [
    ['#36070e', '#bc1f2e'],
    ['#090a16', '#263a7e'],
    ['#071711', '#178a55'],
    ['#1b1206', '#d46b1f'],
];
$colors = $coverColors[$id % count($coverColors)];
$creatorInitial = $creator !== '' ? mb_strtoupper(mb_substr($creator, 0, 1)) : '?';
?>
<article class="list-card list-card--v2" data-list-id="<?php echo esc_attr((string) $id); ?>">
    <a class="list-card__cover" href="<?php echo esc_url($url); ?>" data-spa-link tabindex="-1" aria-hidden="true">
        <div class="list-card__cover-grid">
            <?php for ($i = 0; $i < 4; $i++) : ?>
                <?php if (!empty($thumbs[$i])) : ?>
                    <span class="list-card__cover-cell">
                        <img src="<?php echo esc_url((string) $thumbs[$i]); ?>" alt="" loading="lazy" decoding="async" width="180" height="100">
                    </span>
                <?php else : ?>
                    <span
                        class="list-card__cover-cell list-card__cover-cell--empty"
                        style="background: linear-gradient(135deg, <?php echo esc_attr($colors[0]); ?>, <?php echo esc_attr($colors[1]); ?>);"
                    ></span>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <span class="list-card__cover-overlay" aria-hidden="true"></span>
        <span class="list-card__badge" aria-hidden="true">curadoria</span>
        <span class="list-card__count-badge" aria-hidden="true">
            <?php echo esc_html(sprintf(_n('%d clipe', '%d clipes', max(1, $count), 'vinspe'), $count)); ?>
        </span>
    </a>

    <div class="list-card__body">
        <h3 class="list-card__title">
            <a href="<?php echo esc_url($url); ?>" data-spa-link><?php echo esc_html($title); ?></a>
        </h3>

        <?php if ($description !== '') : ?>
            <p class="list-card__description"><?php echo esc_html(wp_trim_words($description, 16)); ?></p>
        <?php endif; ?>

        <?php if (!empty($sampleItems)) : ?>
            <p class="list-card__sample"><?php echo esc_html(implode(' · ', array_slice($sampleItems, 0, 3))); ?></p>
        <?php endif; ?>

        <div class="list-card__footer">
            <?php if ($creator !== '') : ?>
                <div class="list-card__creator-row">
                    <?php if ($creatorAvatar !== '') : ?>
                        <span class="list-card__creator-avatar">
                            <img src="<?php echo esc_url($creatorAvatar); ?>" alt="<?php echo esc_attr($creator); ?>" loading="lazy" decoding="async" width="28" height="28">
                        </span>
                    <?php else : ?>
                        <span class="list-card__creator-avatar list-card__creator-avatar--fallback"><?php echo esc_html($creatorInitial); ?></span>
                    <?php endif; ?>
                    <span class="list-card__creator-name"><?php echo esc_html($creator); ?></span>
                </div>
            <?php endif; ?>
            <a class="list-card__cta" href="<?php echo esc_url($url); ?>" data-spa-link>
                <?php esc_html_e('Abrir lista', 'vinspe'); ?>
                <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
            </a>
        </div>
    </div>
</article>

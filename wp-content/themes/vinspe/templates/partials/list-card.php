<?php

declare(strict_types=1);

if (!isset($list)) {
    return;
}

$id            = (int) ($list->id ?? 0);
$title         = (string) ($list->title ?? __('Lista sem título', 'vinspe'));
$description   = (string) ($list->description ?? '');
$count         = (int) ($list->item_count ?? 0);
$likeCount     = (int) ($list->like_count ?? 0);
$creator       = (string) ($list->creator_name ?? $list->author_name ?? '');
$creatorSlug   = (string) ($list->author_slug ?? '');
$creatorUserId = (int) ($list->user_id ?? 0);
$creatorAvatar = (string) ($list->creator_avatar_url ?? $list->author_avatar_url ?? '');
$listSlug      = (string) ($list->slug ?? '');
$url           = $listSlug !== '' ? home_url('/lista/' . $listSlug) : home_url('/lista/' . $id);
$profileUrl    = $creatorSlug !== '' ? home_url('/perfil/' . $creatorSlug) : '#';

$currentUserId = is_user_logged_in() ? get_current_user_id() : 0;
$isOwner       = $currentUserId > 0 && $currentUserId === $creatorUserId;

$thumbs = $coverMap[$id] ?? $list->cover_thumbs ?? [];
$coverColors = [
    ['#36070e', '#bc1f2e'],
    ['#090a16', '#263a7e'],
    ['#071711', '#178a55'],
    ['#1b1206', '#d46b1f'],
];
$colors         = $coverColors[$id % count($coverColors)];
$creatorInitial = $creator !== '' ? mb_strtoupper(mb_substr($creator, 0, 1)) : '?';

// Sample item titles (videoclipes na lista, se disponível)
$sampleTitles = (array) ($list->sample_titles ?? []);
?>
<article class="list-card" data-list-id="<?php echo esc_attr((string) $id); ?>">
    <a class="list-card__cover" href="<?php echo esc_url($url); ?>" tabindex="-1" aria-hidden="true">
        <div class="list-card__cover-grid">
            <?php for ($i = 0; $i < 4; $i++) : ?>
                <?php if (!empty($thumbs[$i])) : ?>
                    <span class="list-card__cover-cell">
                        <img src="<?php echo esc_url((string) $thumbs[$i]); ?>" alt="" loading="lazy" decoding="async" width="180" height="100">
                    </span>
                <?php else : ?>
                    <span class="list-card__cover-cell list-card__cover-cell--empty" style="background:linear-gradient(135deg,<?php echo esc_attr($colors[0]); ?>,<?php echo esc_attr($colors[1]); ?>);"></span>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <span class="list-card__cover-overlay" aria-hidden="true"></span>
        <span class="list-card__badge" aria-hidden="true"><?php echo esc_html(vinspe_lang() === 'en' ? 'curation' : 'curadoria'); ?></span>
        <span class="list-card__count-badge" aria-hidden="true">
            <?php echo esc_html(vinspe_lang() === 'en'
                ? sprintf('%d clip%s', $count, $count !== 1 ? 's' : '')
                : sprintf(_n('%d clipe', '%d clipes', $count, 'vinspe'), $count)); ?>
        </span>
    </a>

    <div class="list-card__body">
        <h3 class="list-card__title">
            <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a>
        </h3>

        <?php if ($description !== '') : ?>
        <p class="list-card__description"><?php echo esc_html(wp_trim_words($description, 14)); ?></p>
        <?php endif; ?>

        <!-- Autor + ações sociais -->
        <div class="list-card__footer">
            <div class="list-card__creator-row">
                <a href="<?php echo esc_url($profileUrl); ?>" class="list-card__creator-link" aria-label="<?php echo esc_attr($creator); ?>">
                    <?php if ($creatorAvatar !== '') : ?>
                    <img src="<?php echo esc_url($creatorAvatar); ?>" alt="<?php echo esc_attr($creator); ?>" loading="lazy" decoding="async" width="26" height="26" class="list-card__creator-avatar-img">
                    <?php else : ?>
                    <span class="list-card__creator-avatar--fallback" aria-hidden="true"><?php echo esc_html($creatorInitial); ?></span>
                    <?php endif; ?>
                    <span class="list-card__creator-name"><?php echo esc_html($creator); ?></span>
                </a>
            </div>

            <div class="list-card__social">
                <!-- Like da lista -->
                <button type="button"
                    class="list-card__like-btn"
                    data-list-like="<?php echo esc_attr((string) $id); ?>"
                    aria-label="<?php echo esc_attr(vinspe_lang() === 'en' ? 'Like this list' : 'Curtir esta lista'); ?>">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
                    <?php if ($likeCount > 0) : ?><span class="list-card__like-count"><?php echo esc_html((string) $likeCount); ?></span><?php endif; ?>
                </button>

                <a class="list-card__cta" href="<?php echo esc_url($url); ?>">
                    <?php echo esc_html(vinspe_lang() === 'en' ? 'Open' : 'Abrir'); ?>
                    <svg aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                </a>
            </div>
        </div>
    </div>
</article>

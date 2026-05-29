<?php

declare(strict_types=1);

/**
 * Feed activity card — um evento de atividade no stream.
 * Esperado: $item (stdClass com campos enriquecidos do page-feed.php)
 * Esperado no escopo: $ptbrAgo, $actionLabels
 */

if (!isset($item)) return;

$actorName    = (string)($item->actor_name ?? 'Alguém');
$actorSlug    = (string)($item->actor_slug ?? '');
$actorAvatar  = (string)($item->actor_avatar_url ?? '');
$actorInitial = mb_strtoupper(mb_substr($actorName, 0, 1));
$actorUrl     = $actorSlug ? home_url('/perfil/' . $actorSlug) : '#';
$actionType   = (string)($item->action_type ?? '');
$createdAt    = (string)($item->created_at ?? '');
$timeAgo      = isset($ptbrAgo) ? $ptbrAgo($createdAt) : '';
$actionLabel  = isset($actionLabels[$actionType]) ? $actionLabels[$actionType] : $actionType;

// Dados do objeto dependendo do tipo
$mvTitle      = (string)($item->mv_title ?? '');
$mvSlug       = (string)($item->mv_slug ?? '');
$mvThumb      = (string)($item->mv_thumb ?? '');
$mvUrl        = $mvSlug ? home_url('/videoclipe/' . $mvSlug) : '#';
$mvRating     = isset($item->review_rating) && $item->review_rating !== null ? (float)$item->review_rating : null;
$reviewText   = (string)($item->review_text ?? '');

$playlistTitle = (string)($item->playlist_title ?? '');
$playlistSlug  = (string)($item->playlist_slug ?? '');
$playlistUrl   = $playlistSlug ? home_url('/lista/' . $playlistSlug) : '#';

$followedName   = (string)($item->followed_name ?? '');
$followedSlug   = (string)($item->followed_slug ?? '');
$followedAvatar = (string)($item->followed_avatar ?? '');
$followedUrl    = $followedSlug ? home_url('/perfil/' . $followedSlug) : '#';
$followedInitial = mb_strtoupper(mb_substr($followedName, 0, 1));

// Cores e ícones por tipo
$typeConfig = [
    'review_published' => [
        'color' => '#f6b73c',
        'bg'    => 'rgba(246,183,60,0.12)',
        'icon'  => '<path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z" fill="currentColor"/>',
        'fill'  => true,
    ],
    'favorited' => [
        'color' => '#fb7185',
        'bg'    => 'rgba(251,113,133,0.12)',
        'icon'  => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" fill="currentColor" stroke="none"/>',
        'fill'  => true,
    ],
    'playlist_add' => [
        'color' => '#a78bfa',
        'bg'    => 'rgba(167,139,250,0.12)',
        'icon'  => '<line x1="8" y1="6" x2="21" y2="6" stroke="currentColor" stroke-width="2"/><line x1="8" y1="12" x2="21" y2="12" stroke="currentColor" stroke-width="2"/><line x1="8" y1="18" x2="21" y2="18" stroke="currentColor" stroke-width="2"/><line x1="3" y1="6" x2="3.01" y2="6" stroke="currentColor" stroke-width="2"/><line x1="3" y1="12" x2="3.01" y2="12" stroke="currentColor" stroke-width="2"/><line x1="3" y1="18" x2="3.01" y2="18" stroke="currentColor" stroke-width="2"/>',
        'fill'  => false,
    ],
    'followed_user' => [
        'color' => '#34d399',
        'bg'    => 'rgba(52,211,153,0.12)',
        'icon'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" stroke="currentColor" stroke-width="2"/><circle cx="9" cy="7" r="4" stroke="currentColor" stroke-width="2"/><line x1="19" y1="8" x2="19" y2="14" stroke="currentColor" stroke-width="2"/><line x1="22" y1="11" x2="16" y2="11" stroke="currentColor" stroke-width="2"/>',
        'fill'  => false,
    ],
];

$cfg   = $typeConfig[$actionType] ?? ['color' => 'rgba(245,240,235,0.4)', 'bg' => 'rgba(255,255,255,0.05)', 'icon' => '<circle cx="12" cy="12" r="4" fill="currentColor"/>', 'fill' => true];
$color = $cfg['color'];
$bgColor = $cfg['bg'];
$iconSvg = $cfg['icon'];
?>
<article class="feed-card feed-card--<?php echo esc_attr($actionType ?: 'default'); ?>" style="--feed-card-color:<?php echo esc_attr($color); ?>">

    <!-- Linha colorida lateral -->
    <div class="feed-card__accent" aria-hidden="true"></div>

    <!-- Avatar do ator -->
    <div class="feed-card__actor-area">
        <a href="<?php echo esc_url($actorUrl); ?>" class="feed-card__avatar-link" tabindex="-1" aria-hidden="true">
            <?php if ($actorAvatar) : ?>
            <img src="<?php echo esc_url($actorAvatar); ?>" alt="" width="40" height="40" class="feed-card__avatar" loading="lazy">
            <?php else : ?>
            <span class="feed-card__avatar feed-card__avatar--fallback"><?php echo esc_html($actorInitial); ?></span>
            <?php endif; ?>
            <!-- Ícone de ação sobreposto -->
            <span class="feed-card__type-icon" style="background:<?php echo esc_attr($bgColor); ?>;color:<?php echo esc_attr($color); ?>;" aria-hidden="true">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true"><?php echo $iconSvg; ?></svg>
            </span>
        </a>
    </div>

    <!-- Conteúdo principal -->
    <div class="feed-card__body">
        <!-- Texto da ação -->
        <p class="feed-card__text">
            <a href="<?php echo esc_url($actorUrl); ?>" class="feed-card__actor-name"><?php echo esc_html($actorName); ?></a>
            <span class="feed-card__action-label"><?php echo esc_html($actionLabel); ?></span>
            <?php if ($actionType === 'followed_user' && $followedName !== '') : ?>
            <a href="<?php echo esc_url($followedUrl); ?>" class="feed-card__object-link"><?php echo esc_html($followedName); ?></a>
            <?php elseif ($mvTitle !== '') : ?>
            <a href="<?php echo esc_url($mvUrl); ?>" class="feed-card__object-link"><?php echo esc_html($mvTitle); ?></a>
            <?php if ($actionType === 'playlist_add' && $playlistTitle !== '') : ?>
            <span class="feed-card__action-label"><?php echo esc_html(vinspe_lang() === 'en' ? 'to list' : 'na lista'); ?></span>
            <a href="<?php echo esc_url($playlistUrl); ?>" class="feed-card__object-link feed-card__object-link--secondary"><?php echo esc_html($playlistTitle); ?></a>
            <?php endif; ?>
            <?php endif; ?>
        </p>

        <!-- Review expandida -->
        <?php if ($actionType === 'review_published') : ?>
        <div class="feed-card__review">
            <?php if ($mvThumb) : ?>
            <a class="feed-card__mv-thumb" href="<?php echo esc_url($mvUrl); ?>" tabindex="-1" aria-hidden="true">
                <img src="<?php echo esc_url($mvThumb); ?>" alt="" loading="lazy" decoding="async" width="120" height="68">
                <div class="feed-card__mv-thumb-overlay"></div>
                <span class="feed-card__mv-thumb-play" aria-hidden="true">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                </span>
            </a>
            <?php endif; ?>
            <div class="feed-card__review-content">
                <?php if ($mvRating !== null) : ?>
                <div class="feed-card__rating">
                    <div class="feed-card__rating-bar">
                        <div class="feed-card__rating-fill" style="width:<?php echo esc_attr(number_format($mvRating * 10, 1)); ?>%" aria-hidden="true"></div>
                    </div>
                    <strong><?php echo esc_html(number_format($mvRating, 1)); ?></strong>
                </div>
                <?php endif; ?>
                <?php if ($reviewText !== '') : ?>
                <blockquote class="feed-card__review-text">"<?php echo esc_html(wp_trim_words($reviewText, 22, '…')); ?>"</blockquote>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Follow: mostra avatar do seguido -->
        <?php if ($actionType === 'followed_user' && $followedName !== '') : ?>
        <div class="feed-card__follow-preview">
            <a href="<?php echo esc_url($followedUrl); ?>" class="feed-card__follow-preview-inner">
                <?php if ($followedAvatar) : ?>
                <img src="<?php echo esc_url($followedAvatar); ?>" alt="" width="32" height="32" class="feed-card__follow-avatar" loading="lazy">
                <?php else : ?>
                <span class="feed-card__follow-avatar feed-card__follow-avatar--fallback"><?php echo esc_html($followedInitial); ?></span>
                <?php endif; ?>
                <span><?php echo esc_html($followedName); ?></span>
            </a>
        </div>
        <?php endif; ?>

        <!-- Timestamp -->
        <?php if ($timeAgo !== '') : ?>
        <time class="feed-card__time" datetime="<?php echo esc_attr($createdAt); ?>"><?php echo esc_html($timeAgo); ?></time>
        <?php endif; ?>
    </div>

</article>

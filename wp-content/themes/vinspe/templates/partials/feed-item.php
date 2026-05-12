<?php

declare(strict_types=1);

if (!isset($item)) {
    return;
}

$actor = (string) ($item->actor_name ?? __('Alguém', 'vinspe'));
$action = (string) ($item->action_label ?? $item->action_type ?? '');
$object = (string) ($item->object_title ?? '');
$objectUrl = (string) ($item->object_url ?? '#');
$timeRaw = (string) ($item->created_at ?? '');
$rating = isset($item->rating) ? (float) $item->rating : null;
$actorUrl = (string) ($item->actor_url ?? '#');
$actionType = (string) ($item->action_type ?? 'default');
$actorAvatarUrl = (string) ($item->actor_avatar_url ?? '');

$timeDisplay = '';
if ($timeRaw !== '') {
    $timestamp = strtotime($timeRaw);
    if ($timestamp !== false) {
        $diff = max(0, time() - $timestamp);
        if ($diff < 60) {
            $timeDisplay = __('agora', 'vinspe');
        } elseif ($diff < 3600) {
            $minutes = (int) floor($diff / 60);
            $timeDisplay = sprintf(_n('%dm atrás', '%dm atrás', $minutes, 'vinspe'), $minutes);
        } elseif ($diff < 86400) {
            $hours = (int) floor($diff / 3600);
            $timeDisplay = sprintf(_n('%dh atrás', '%dh atrás', $hours, 'vinspe'), $hours);
        } else {
            $days = (int) floor($diff / 86400);
            $timeDisplay = sprintf(_n('%dd atrás', '%dd atrás', $days, 'vinspe'), $days);
        }
    }
}

$icons = [
    'review' => 'M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z',
    'favorite' => 'M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z',
    'list' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
    'comment' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
    'default' => 'M13 2 3 14h9l-1 8 10-12h-9l1-8z',
];
$iconPath = $icons[$actionType] ?? $icons['default'];
?>
<article class="feed-item" data-feed-item>
    <span class="feed-item__icon" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="<?php echo esc_attr($iconPath); ?>"></path>
        </svg>
    </span>
    <div class="feed-item__avatar">
        <?php $user_id = (int) ($item->actor_id ?? 0); ?>
        <?php if ($actorAvatarUrl !== '') : ?>
            <span class="user-avatar" style="width: 32px; height: 32px;">
                <img class="user-avatar__image" src="<?php echo esc_url($actorAvatarUrl); ?>" alt="" loading="lazy" decoding="async">
            </span>
        <?php elseif ($user_id > 0) : ?>
            <?php $size = 32; include __DIR__ . '/user-avatar.php'; ?>
        <?php else : ?>
            <span class="user-avatar user-avatar--fallback"><?php echo esc_html(substr($actor, 0, 1)); ?></span>
        <?php endif; ?>
    </div>
    <div class="feed-item__content">
        <p class="feed-item__text">
            <a class="feed-item__actor" href="<?php echo esc_url($actorUrl); ?>" data-spa-link><?php echo esc_html($actor); ?></a>
            <span class="feed-item__action"><?php echo esc_html($action); ?></span>
            <?php if ($object !== '') : ?>
                <a class="feed-item__object" href="<?php echo esc_url($objectUrl); ?>" data-spa-link><?php echo esc_html($object); ?></a>
            <?php endif; ?>
        </p>
        <div class="feed-item__meta">
            <?php if ($rating !== null) : ?>
                <span class="feed-item__rating" aria-label="<?php echo esc_attr(sprintf(__('Nota %s', 'vinspe'), number_format($rating, 1))); ?>">
                    <?php echo esc_html(number_format($rating, 1)); ?>
                </span>
            <?php endif; ?>
            <?php if ($timeDisplay !== '') : ?>
                <time class="feed-item__time" datetime="<?php echo esc_attr($timeRaw); ?>"><?php echo esc_html($timeDisplay); ?></time>
            <?php endif; ?>
        </div>
    </div>
</article>

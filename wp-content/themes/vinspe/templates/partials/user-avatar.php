<?php

declare(strict_types=1);

$user_id = (int) ($user_id ?? get_current_user_id());
$size = (int) ($size ?? 44);
$user = $user_id > 0 ? get_userdata($user_id) : null;
$avatar_url = $user_id > 0 ? (string) get_user_meta($user_id, 'vinspe_avatar_url', true) : '';
$initial = $user ? mb_strtoupper(mb_substr($user->display_name ?: $user->user_login, 0, 1)) : '?';
?>
<span class="user-avatar" style="width: <?php echo esc_attr((string) $size); ?>px; height: <?php echo esc_attr((string) $size); ?>px;">
    <?php if ($avatar_url !== '') : ?>
        <img class="user-avatar__image" src="<?php echo esc_url($avatar_url); ?>" alt="" loading="lazy" decoding="async">
    <?php elseif ($user_id > 0) : ?>
        <?php echo get_avatar($user_id, $size, '', '', ['class' => 'user-avatar__image']); ?>
    <?php else : ?>
        <span aria-hidden="true"><?php echo esc_html($initial); ?></span>
    <?php endif; ?>
</span>

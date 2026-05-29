<?php

declare(strict_types=1);

$user_id = (int) ($user_id ?? $profile_user_id ?? 0);
$is_following = (bool) ($is_following ?? false);
?>
<button class="btn btn--outline btn-follow" type="button" data-user-id="<?php echo esc_attr((string) $user_id); ?>" aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>">
    <?php echo esc_html($is_following
        ? (vinspe_lang() === 'en' ? 'Following' : __('Seguindo', 'vinspe'))
        : (vinspe_lang() === 'en' ? 'Follow'    : __('Seguir', 'vinspe'))); ?>
</button>

<?php

declare(strict_types=1);

$stats = $stats ?? [
    __('Reviews', 'vinspe') => $review_count ?? 0,
    __('Seguidores', 'vinspe') => $follower_count ?? 0,
    __('Seguindo', 'vinspe') => $following_count ?? 0,
];
?>
<dl class="user-stats">
    <?php foreach ($stats as $label => $value) : ?>
        <div class="user-stats__item">
            <dt class="user-stats__label"><?php echo esc_html((string) $label); ?></dt>
            <dd class="user-stats__value"><?php echo esc_html(number_format_i18n((int) $value)); ?></dd>
        </div>
    <?php endforeach; ?>
</dl>

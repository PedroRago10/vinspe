<?php

declare(strict_types=1);

$value = $value ?? $rating ?? null;
$count = (int) ($count ?? $rating_count ?? 0);
$label = $value !== null ? number_format((float) $value, 1) : '—';
?>
<span class="rating-badge" aria-label="<?php echo esc_attr(sprintf(__('Nota média %s com %d reviews', 'vinspe'), $label, $count)); ?>">
    <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
        <path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"></path>
    </svg>
    <span><?php echo esc_html($label); ?></span>
    <?php if ($count > 0) : ?>
        <span class="rating-badge__count"><?php echo esc_html((string) $count); ?></span>
    <?php endif; ?>
</span>

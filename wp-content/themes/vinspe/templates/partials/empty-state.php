<?php

declare(strict_types=1);

$title = (string) ($title ?? __('Nada por aqui ainda', 'vinspe'));
$message = (string) ($message ?? __('Quando houver conteudo disponivel, ele aparecera neste espaco.', 'vinspe'));
$cta_url = (string) ($cta_url ?? '');
$cta_label = (string) ($cta_label ?? '');
$icon = (string) ($icon ?? 'film');

$icons = [
    'film' => 'M7 4v16M17 4v16M3 8h4m10 0h4M3 16h4m10 0h4M4 20h16a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1z',
    'star' => 'M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z',
    'list' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
    'users' => 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM23 21v-2a4 4 0 0 0-3-3.87',
];
$iconPath = $icons[$icon] ?? $icons['film'];
?>
<div class="empty-state" role="status">
    <span class="empty-state__icon" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="<?php echo esc_attr($iconPath); ?>"></path>
        </svg>
    </span>
    <div class="empty-state__text">
        <p class="empty-state__title"><?php echo esc_html($title); ?></p>
        <?php if ($message !== '') : ?>
            <p class="empty-state__message"><?php echo esc_html($message); ?></p>
        <?php endif; ?>
    </div>
    <?php if ($cta_url !== '' && $cta_label !== '') : ?>
        <a class="btn btn--primary btn--sm" href="<?php echo esc_url($cta_url); ?>" data-spa-link><?php echo esc_html($cta_label); ?></a>
    <?php endif; ?>
</div>

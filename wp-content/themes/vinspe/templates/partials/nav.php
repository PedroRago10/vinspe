<?php

declare(strict_types=1);

$mobile_items = [
    ['label' => __('Inicio', 'vinspe'), 'url' => home_url('/'), 'icon' => 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3V10.5z'],
    ['label' => __('Explorar', 'vinspe'), 'url' => home_url('/videoclipes'), 'icon' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm3.8 6.2-2 5.6-5.6 2 2-5.6 5.6-2z'],
    ['label' => __('Rankings', 'vinspe'), 'url' => home_url('/rankings'), 'icon' => 'M18 20V10M12 20V4M6 20v-6'],
    ['label' => __('Feed', 'vinspe'), 'url' => home_url('/feed'), 'icon' => 'M4 5h16M4 12h12M4 19h8'],
    ['label' => __('Perfil', 'vinspe'), 'url' => is_user_logged_in() ? home_url('/perfil/' . wp_get_current_user()->user_login) : wp_login_url(), 'icon' => 'M20 21a8 8 0 0 0-16 0M12 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10z'],
];
?>
<nav class="mobile-bottom-nav" aria-label="<?php esc_attr_e('Navegacao mobile', 'vinspe'); ?>">
    <?php foreach ($mobile_items as $item) : ?>
        <a class="mobile-bottom-nav__link" href="<?php echo esc_url($item['url']); ?>" data-spa-link>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="<?php echo esc_attr($item['icon']); ?>"></path>
            </svg>
            <span><?php echo esc_html($item['label']); ?></span>
        </a>
    <?php endforeach; ?>
</nav>

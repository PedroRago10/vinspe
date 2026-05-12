<?php

declare(strict_types=1);
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <title>Vinspe - Videoclipes</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <!-- PWA -->
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Vinspe">
    <meta name="theme-color" content="#070608" media="(prefers-color-scheme: dark)">
    <meta name="theme-color" content="#16121f" media="(prefers-color-scheme: light)">
    <link rel="apple-touch-icon" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon-32x32.png'); ?>">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon.ico'); ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon-32x32.png'); ?>">
    <link rel="shortcut icon" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon.ico'); ?>">

    <?php
    $vinspe_user_theme = '';
    if (is_user_logged_in()) {
        $stored = (string) get_user_meta(get_current_user_id(), 'vinspe_theme', true);
        if (in_array($stored, ['dark', 'light'], true)) {
            $vinspe_user_theme = $stored;
        }
    }
    ?>
    <script>
    (function(){
        var t = <?php echo wp_json_encode($vinspe_user_theme); ?> || localStorage.getItem('vinspe_theme');
        if (!t) { t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
        document.documentElement.setAttribute('data-theme', t);
    })();
    </script>
    <?php wp_head(); ?>
</head>
<body <?php body_class('has-mobile-nav'); ?>>
<?php wp_body_open(); ?>

<?php

declare(strict_types=1);

// i18n helpers may not be loaded when header.php is called standalone — guard
if (!function_exists('vinspe_lang')) {
    function vinspe_lang(): string { return 'pt'; }
    function vinspe_alternate_url(): string { return home_url('/'); }
}
$_vinspe_lang    = vinspe_lang();
$_vinspe_alt_url = vinspe_alternate_url();
$_vinspe_cur_url = home_url((string) ($_SERVER['REQUEST_URI'] ?? '/'));
?>
<!doctype html>
<html <?php language_attributes(); ?> lang="<?php echo esc_attr($_vinspe_lang === 'en' ? 'en' : 'pt-BR'); ?>">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <title><?php echo esc_html($_vinspe_lang === 'en' ? 'Vinspe - Music Videos' : 'Vinspe - Videoclipes'); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <!-- Hreflang -->
    <link rel="alternate" hreflang="pt-BR" href="<?php echo esc_url($_vinspe_lang === 'en' ? $_vinspe_alt_url : $_vinspe_cur_url); ?>">
    <link rel="alternate" hreflang="en" href="<?php echo esc_url($_vinspe_lang === 'en' ? $_vinspe_cur_url : $_vinspe_alt_url); ?>">
    <link rel="alternate" hreflang="x-default" href="<?php echo esc_url($GLOBALS['wp_rewrite'] ? home_url('/') : home_url('/')); ?>">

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
        if (!t) { t = 'dark'; }
        document.documentElement.setAttribute('data-theme', t);
    })();
    </script>
    <?php wp_head(); ?>
</head>
<body <?php body_class('has-mobile-nav'); ?>>
<?php wp_body_open(); ?>

<?php

declare(strict_types=1);
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <title>Vinspe - Videoclipes</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/x-icon" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon.ico'); ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon-32x32.png'); ?>">
    <link rel="shortcut icon" href="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/favicon.ico'); ?>">
    <?php
    // Lê preferência salva no perfil do usuário logado
    $vinspe_user_theme = '';
    if (is_user_logged_in()) {
        $stored = (string) get_user_meta(get_current_user_id(), 'vinspe_theme', true);
        if (in_array($stored, ['dark', 'light'], true)) {
            $vinspe_user_theme = $stored;
        }
    }
    ?>
    <?php /* Script inline: aplica o tema ANTES do CSS para evitar flash (FOUC) */ ?>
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

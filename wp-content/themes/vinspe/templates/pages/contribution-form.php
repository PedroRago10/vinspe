<?php

declare(strict_types=1);

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main" tabindex="-1">
    <div class="container content-page">
        <header class="listing-header">
            <p class="section__eyebrow"><?php esc_html_e('UGC', 'vinspe'); ?></p>
            <h1><?php esc_html_e('Contribuir', 'vinspe'); ?></h1>
            <p><?php esc_html_e('Envie correções ou novos dados para revisão da moderação.', 'vinspe'); ?></p>
        </header>

        <?php if (is_user_logged_in()) : ?>
            <form class="contribution-form" method="post" data-contribution-form>
                <?php wp_nonce_field('wp_rest'); ?>
                <label>
                    <span><?php esc_html_e('Tipo', 'vinspe'); ?></span>
                    <select name="object_type">
                        <option value="music_video"><?php esc_html_e('Videoclipe', 'vinspe'); ?></option>
                        <option value="artist"><?php esc_html_e('Artista', 'vinspe'); ?></option>
                        <option value="director"><?php esc_html_e('Diretor', 'vinspe'); ?></option>
                        <option value="studio"><?php esc_html_e('Produtora', 'vinspe'); ?></option>
                    </select>
                </label>
                <label>
                    <span><?php esc_html_e('Dados propostos em JSON', 'vinspe'); ?></span>
                    <textarea name="payload" rows="10" placeholder='{"title_pt_br":"..."}'></textarea>
                </label>
                <button class="btn btn--primary" type="submit"><?php esc_html_e('Enviar contribuição', 'vinspe'); ?></button>
            </form>
        <?php else : ?>
            <?php $title = __('Entre para contribuir', 'vinspe'); $message = __('Você precisa estar logado para enviar contribuições.', 'vinspe'); include get_template_directory() . '/templates/partials/empty-state.php'; ?>
        <?php endif; ?>
    </div>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();

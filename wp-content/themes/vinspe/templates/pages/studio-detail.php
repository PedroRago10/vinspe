<?php

declare(strict_types=1);

$entity = $studio ?? $entity ?? null;
$videos = $videos ?? $musicVideos ?? [];

if ($entity === null) {
    wp_die(esc_html__('Produtora não encontrada.', 'vinspe'), 404);
}

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main" tabindex="-1">
    <div class="container content-page">
        <header class="entity-header">
            <p class="section__eyebrow"><?php esc_html_e('Produtora', 'vinspe'); ?></p>
            <h1><?php echo esc_html((string) ($entity->name ?? $entity->post_title ?? '')); ?></h1>
        </header>
        <section class="grid grid--videos">
            <?php foreach ($videos as $mv) : include get_template_directory() . '/templates/partials/video-card.php'; endforeach; ?>
        </section>
    </div>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();

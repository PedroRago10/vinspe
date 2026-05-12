<?php

declare(strict_types=1);

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main" tabindex="-1">
    <div class="container content-page">
        <?php if (have_posts()) : ?>
            <?php while (have_posts()) : the_post(); ?>
                <article <?php post_class('content-page'); ?>>
                    <h1><?php the_title(); ?></h1>
                    <div><?php the_content(); ?></div>
                </article>
            <?php endwhile; ?>
        <?php else : ?>
            <?php $title = __('Vinspe', 'vinspe'); $message = __('Configure a página inicial ou acesse a experiência pelos templates do tema.', 'vinspe'); include get_template_directory() . '/templates/partials/empty-state.php'; ?>
        <?php endif; ?>
    </div>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();

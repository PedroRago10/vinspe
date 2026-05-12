<?php

declare(strict_types=1);

$feed = $feed ?? [];

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main" tabindex="-1">
    <div class="container">
        <header class="feed-header">
            <p class="section__eyebrow"><?php esc_html_e('Comunidade', 'vinspe'); ?></p>
            <h1><?php esc_html_e('Feed', 'vinspe'); ?></h1>
            <p><?php esc_html_e('Reviews, favoritos e listas das pessoas que você acompanha.', 'vinspe'); ?></p>
        </header>

        <section class="feed-list" aria-live="polite">
            <?php if (!empty($feed)) : ?>
                <?php foreach ($feed as $item) : include get_template_directory() . '/templates/partials/feed-item.php'; endforeach; ?>
            <?php else : ?>
                <?php $title = __('Seu feed está quieto', 'vinspe'); $message = __('Siga pessoas para descobrir novos videoclipes.', 'vinspe'); include get_template_directory() . '/templates/partials/empty-state.php'; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();

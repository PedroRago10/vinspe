<?php

declare(strict_types=1);

$list = $list ?? null;

if ($list === null) {
    wp_die(esc_html__('Lista não encontrada.', 'vinspe'), 404);
}

$title = (string) ($list->title ?? __('Lista', 'vinspe'));
$description = (string) ($list->description ?? '');
$items = $items ?? $videos ?? [];
$canEdit = (bool) ($canEdit ?? false);

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main" tabindex="-1">
    <div class="container list-detail">
        <header class="listing-header">
            <p class="section__eyebrow"><?php esc_html_e('Lista', 'vinspe'); ?></p>
            <h1><?php echo esc_html($title); ?></h1>
            <?php if ($description !== '') : ?><p><?php echo wp_kses_post($description); ?></p><?php endif; ?>
            <?php if ($canEdit) : ?><button class="btn btn--outline" type="button"><?php esc_html_e('Editar lista', 'vinspe'); ?></button><?php endif; ?>
        </header>

        <?php if (!empty($items)) : ?>
            <div class="grid grid--videos">
                <?php foreach ($items as $mv) : include get_template_directory() . '/templates/partials/video-card.php'; endforeach; ?>
            </div>
        <?php else : ?>
            <?php $title = __('Lista vazia', 'vinspe'); $message = __('Adicione videoclipes para começar sua curadoria.', 'vinspe'); include get_template_directory() . '/templates/partials/empty-state.php'; ?>
        <?php endif; ?>
    </div>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();

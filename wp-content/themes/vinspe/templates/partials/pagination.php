<?php

declare(strict_types=1);

$links = $links ?? '';
?>
<?php if ($links !== '') : ?>
    <nav class="pagination" aria-label="<?php esc_attr_e('Paginação', 'vinspe'); ?>">
        <?php echo wp_kses_post($links); ?>
    </nav>
<?php endif; ?>

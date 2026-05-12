<?php

declare(strict_types=1);

$label = (string) ($label ?? $name ?? '');
$url = (string) ($url ?? '#');
?>
<?php if ($label !== '') : ?>
    <a class="entity-pill" href="<?php echo esc_url($url); ?>" data-spa-link><?php echo esc_html($label); ?></a>
<?php endif; ?>

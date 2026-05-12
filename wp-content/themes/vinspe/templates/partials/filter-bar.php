<?php

declare(strict_types=1);
?>
<form class="filter-bar" method="get" action="<?php echo esc_url($action ?? home_url('/videoclipes')); ?>">
    <label>
        <span><?php esc_html_e('Buscar', 'vinspe'); ?></span>
        <input type="search" name="q" value="<?php echo esc_attr((string) ($_GET['q'] ?? '')); ?>" placeholder="<?php esc_attr_e('Videoclipe, artista...', 'vinspe'); ?>" />
    </label>
    <label>
        <span><?php esc_html_e('Ano', 'vinspe'); ?></span>
        <input type="number" name="year" min="1900" max="<?php echo esc_attr((string) ((int) date('Y') + 1)); ?>" value="<?php echo esc_attr((string) ($_GET['year'] ?? '')); ?>" />
    </label>
    <button class="btn btn--primary" type="submit"><?php esc_html_e('Filtrar', 'vinspe'); ?></button>
</form>

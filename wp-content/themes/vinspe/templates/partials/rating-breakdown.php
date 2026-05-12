<?php

declare(strict_types=1);

$rows = $rows ?? [
    'Direção' => $mv->avg_direction ?? null,
    'Fotografia' => $mv->avg_photography ?? null,
    'Música' => $mv->avg_music ?? null,
    'Edição' => $mv->avg_editing ?? null,
    'Criatividade' => $mv->avg_creativity ?? null,
];
?>
<div class="rating-breakdown" aria-label="<?php esc_attr_e('Notas por dimensão', 'vinspe'); ?>">
    <?php foreach ($rows as $label => $score) : ?>
        <?php $score_float = $score !== null ? max(0, min(10, (float) $score)) : 0; ?>
        <div class="rating-breakdown__row">
            <span><?php echo esc_html((string) $label); ?></span>
            <strong><?php echo esc_html($score !== null ? number_format($score_float, 1) : '—'); ?></strong>
            <span class="rating-breakdown__bar" aria-hidden="true">
                <span class="rating-breakdown__fill" style="width: <?php echo esc_attr((string) ($score_float * 10)); ?>%"></span>
            </span>
        </div>
    <?php endforeach; ?>
</div>

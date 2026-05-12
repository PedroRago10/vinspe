<?php

declare(strict_types=1);

$contributions = $contributions ?? [];
?>
<div class="wrap">
    <h1><?php esc_html_e('Fila de moderação', 'vinspe'); ?></h1>
    <div class="admin-panel">
        <?php if (!empty($contributions)) : ?>
            <table class="widefat striped admin-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('ID', 'vinspe'); ?></th>
                        <th><?php esc_html_e('Tipo', 'vinspe'); ?></th>
                        <th><?php esc_html_e('Usuário', 'vinspe'); ?></th>
                        <th><?php esc_html_e('Status', 'vinspe'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contributions as $item) : ?>
                        <tr>
                            <td><?php echo esc_html((string) ($item->id ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($item->object_type ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($item->user_id ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($item->status ?? 'pending')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else : ?>
            <p><?php esc_html_e('Nenhuma contribuição pendente.', 'vinspe'); ?></p>
        <?php endif; ?>
    </div>
</div>

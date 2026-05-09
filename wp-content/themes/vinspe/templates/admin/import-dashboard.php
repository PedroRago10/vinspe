<?php

declare(strict_types=1);

/**
 * Admin template: IMVDb Import Dashboard.
 *
 * Expected variables:
 *   @var object|null $lastJob   Last ImportJob DTO.
 *   @var array       $recentLogs Recent ImportLog entries.
 *
 * Requirement 2.7 — Display last import job status in admin panel.
 * Requirement 14.6 — ARIA labels.
 */

if (!current_user_can('manage_options')) {
    wp_die(esc_html__('Acesso negado.', 'vinspe'), 403);
}
?>
<div class="wrap vinspe-admin" id="import-dashboard">
    <h1 class="wp-heading-inline"><?php esc_html_e('Importação IMVDb', 'vinspe'); ?></h1>

    <!-- Status region (live for async updates) -->
    <div
        class="vinspe-admin__status-region"
        id="import-status-region"
        aria-live="polite"
        aria-atomic="false"
        aria-label="<?php esc_attr_e('Status da importação', 'vinspe'); ?>"
    >
        <?php if (!empty($lastJob)) : ?>
            <div class="vinspe-admin__card">
                <h2><?php esc_html_e('Último Job de Importação', 'vinspe'); ?></h2>
                <dl class="vinspe-admin__dl">
                    <dt><?php esc_html_e('Status', 'vinspe'); ?></dt>
                    <dd>
                        <span class="badge badge--<?php echo esc_attr((string) $lastJob->status); ?>">
                            <?php echo esc_html(ucfirst((string) $lastJob->status)); ?>
                        </span>
                    </dd>

                    <dt><?php esc_html_e('Início', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->started_at ?? '—')); ?></dd>

                    <dt><?php esc_html_e('Término', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->finished_at ?? '—')); ?></dd>

                    <dt><?php esc_html_e('Total processado', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->total_processed ?? 0)); ?></dd>

                    <dt><?php esc_html_e('Inseridos', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->total_inserted ?? 0)); ?></dd>

                    <dt><?php esc_html_e('Atualizados', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->total_updated ?? 0)); ?></dd>

                    <dt><?php esc_html_e('Ignorados', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->total_skipped ?? 0)); ?></dd>

                    <dt><?php esc_html_e('Erros', 'vinspe'); ?></dt>
                    <dd><?php echo esc_html((string) ($lastJob->total_errors ?? 0)); ?></dd>
                </dl>
            </div>
        <?php else : ?>
            <p><?php esc_html_e('Nenhuma importação realizada ainda.', 'vinspe'); ?></p>
        <?php endif; ?>
    </div>

    <!-- Manual import trigger -->
    <div class="vinspe-admin__card">
        <h2><?php esc_html_e('Iniciar Importação Manual', 'vinspe'); ?></h2>
        <form
            method="post"
            action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
            aria-label="<?php esc_attr_e('Formulário de importação manual', 'vinspe'); ?>"
        >
            <?php wp_nonce_field('vinspe_import_manual', 'vinspe_import_nonce'); ?>
            <input type="hidden" name="action" value="vinspe_import_manual" />

            <fieldset>
                <legend class="screen-reader-text"><?php esc_html_e('Opções de importação', 'vinspe'); ?></legend>

                <label for="import-query"><?php esc_html_e('Busca IMVDb (artista ou título)', 'vinspe'); ?></label>
                <input
                    type="text"
                    id="import-query"
                    name="import_query"
                    class="regular-text"
                    placeholder="<?php esc_attr_e('Ex: Beyoncé', 'vinspe'); ?>"
                    aria-required="true"
                    required
                />

                <label for="import-limit"><?php esc_html_e('Limite de resultados', 'vinspe'); ?></label>
                <input
                    type="number"
                    id="import-limit"
                    name="import_limit"
                    class="small-text"
                    min="1"
                    max="100"
                    value="20"
                    aria-label="<?php esc_attr_e('Número máximo de resultados a importar', 'vinspe'); ?>"
                />
            </fieldset>

            <p class="submit">
                <button
                    type="submit"
                    class="button button-primary"
                    aria-label="<?php esc_attr_e('Iniciar importação', 'vinspe'); ?>"
                >
                    <?php esc_html_e('Importar', 'vinspe'); ?>
                </button>
            </p>
        </form>
    </div>

    <!-- Recent logs -->
    <?php if (!empty($recentLogs)) : ?>
        <div class="vinspe-admin__card">
            <h2><?php esc_html_e('Log Recente', 'vinspe'); ?></h2>
            <table
                class="wp-list-table widefat fixed striped"
                aria-label="<?php esc_attr_e('Log de importação recente', 'vinspe'); ?>"
            >
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Timestamp', 'vinspe'); ?></th>
                        <th scope="col"><?php esc_html_e('IMVDb ID', 'vinspe'); ?></th>
                        <th scope="col"><?php esc_html_e('Ação', 'vinspe'); ?></th>
                        <th scope="col"><?php esc_html_e('Detalhe', 'vinspe'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentLogs as $log) : ?>
                        <tr>
                            <td><?php echo esc_html((string) ($log->created_at ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($log->imvdb_id ?? '')); ?></td>
                            <td>
                                <span class="badge badge--<?php echo esc_attr((string) ($log->action ?? '')); ?>">
                                    <?php echo esc_html((string) ($log->action ?? '')); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html((string) ($log->message ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</div><!-- /.wrap -->

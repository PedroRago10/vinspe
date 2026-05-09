<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Controllers;

use Vinspe\Modules\Importer\Models\ImportJob;
use Vinspe\Modules\Importer\Repositories\ImportJobRepository;
use Vinspe\Modules\Importer\Services\ImportJobService;

/**
 * Admin controller for the IMVDb importer.
 */
class ImportAdminController
{
    public const PAGE_SLUG = 'mvp-importer';
    public const NONCE_ACTION = 'mvp_start_import';
    public const AJAX_ACTION = 'mvp_start_import';

    private const SETTINGS_ACTION = 'mvp_save_imvdb_settings';
    private const SETTINGS_NONCE_ACTION = 'mvp_save_imvdb_settings';
    private const OPTION_API_KEY = 'mvp_imvdb_api_key';
    private const OPTION_APP_ID = 'mvp_imvdb_app_id';

    public function __construct(
        private readonly ImportJobRepository $jobRepo,
        private readonly ImportJobService $jobService,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_action('wp_ajax_' . self::AJAX_ACTION, [$this, 'handleManualImport']);
        add_action('admin_post_' . self::SETTINGS_ACTION, [$this, 'handleSaveSettings']);
    }

    public function addMenuPage(): void
    {
        add_management_page(
            page_title: __('Importador IMVDb', 'vinspe'),
            menu_title: __('Importador IMVDb', 'vinspe'),
            capability: 'manage_options',
            menu_slug: self::PAGE_SLUG,
            callback: [$this, 'renderDashboard'],
        );
    }

    public function renderDashboard(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acesso negado.', 'vinspe'), 403);
        }

        $lastJob = $this->jobRepo->findLastFinished();
        $nonce = wp_create_nonce(self::NONCE_ACTION);
        $ajaxUrl = admin_url('admin-ajax.php');
        $apiKey = (string) get_option(self::OPTION_API_KEY, '');
        $appId = (string) get_option(self::OPTION_APP_ID, '');
        $keyLabel = $apiKey !== '' ? sprintf('Configurada, final %s', substr($apiKey, -4)) : 'Nao configurada';

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Importador IMVDb', 'vinspe'); ?></h1>

            <?php if (isset($_GET['mvp_settings']) && $_GET['mvp_settings'] === '1') : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Configuracoes salvas.', 'vinspe'); ?></p>
                </div>
            <?php endif; ?>

            <h2><?php esc_html_e('Configuracao da API', 'vinspe'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:760px;">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::SETTINGS_ACTION); ?>" />
                <?php wp_nonce_field(self::SETTINGS_NONCE_ACTION); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="mvp-imvdb-api-key"><?php esc_html_e('Application Key', 'vinspe'); ?></label>
                            </th>
                            <td>
                                <input
                                    id="mvp-imvdb-api-key"
                                    name="api_key"
                                    type="password"
                                    class="regular-text"
                                    autocomplete="off"
                                    placeholder="<?php echo esc_attr($keyLabel); ?>"
                                />
                                <p class="description">
                                    <?php esc_html_e('Deixe em branco para manter a chave atual.', 'vinspe'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="mvp-imvdb-app-id"><?php esc_html_e('Application ID', 'vinspe'); ?></label>
                            </th>
                            <td>
                                <input
                                    id="mvp-imvdb-app-id"
                                    name="app_id"
                                    type="text"
                                    class="regular-text"
                                    value="<?php echo esc_attr($appId); ?>"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button(__('Salvar configuracao', 'vinspe')); ?>
            </form>

            <hr />

            <h2><?php esc_html_e('Status do ultimo job', 'vinspe'); ?></h2>

            <?php if ($lastJob === null) : ?>
                <p><?php esc_html_e('Nenhum job de importacao encontrado.', 'vinspe'); ?></p>
            <?php else : ?>
                <?php $this->renderJobStatusTable($lastJob); ?>
            <?php endif; ?>

            <hr />

            <h2><?php esc_html_e('Iniciar importacao manual', 'vinspe'); ?></h2>

            <table class="form-table" role="presentation" style="max-width:760px;">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="mvp-import-query"><?php esc_html_e('Busca', 'vinspe'); ?></label>
                        </th>
                        <td>
                            <input
                                id="mvp-import-query"
                                type="text"
                                class="regular-text"
                                placeholder="beyonce, thriller, radiohead..."
                            />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="mvp-import-max-pages"><?php esc_html_e('Paginas', 'vinspe'); ?></label>
                        </th>
                        <td>
                            <input
                                id="mvp-import-max-pages"
                                type="number"
                                min="1"
                                max="5"
                                value="1"
                                style="width:80px;"
                            />
                            <p class="description">
                                <?php esc_html_e('Cada pagina pode importar ate 50 videos. Use pouco enquanto valida.', 'vinspe'); ?>
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <button id="mvp-start-import-btn" class="button button-primary" type="button">
                <?php esc_html_e('Iniciar importacao', 'vinspe'); ?>
            </button>

            <span id="mvp-import-spinner" class="spinner" style="float:none;vertical-align:middle;display:none;"></span>
            <span id="mvp-import-message" style="margin-left:8px;"></span>

            <script>
            (function () {
                var btn = document.getElementById('mvp-start-import-btn');
                var spinner = document.getElementById('mvp-import-spinner');
                var msg = document.getElementById('mvp-import-message');
                var queryInput = document.getElementById('mvp-import-query');
                var maxPagesInput = document.getElementById('mvp-import-max-pages');

                btn.addEventListener('click', function () {
                    var query = queryInput.value.trim();
                    var maxPages = parseInt(maxPagesInput.value, 10) || 1;

                    if (!query) {
                        msg.style.color = 'red';
                        msg.textContent = '<?php echo esc_js(__('Informe uma busca.', 'vinspe')); ?>';
                        queryInput.focus();
                        return;
                    }

                    btn.disabled = true;
                    spinner.style.display = 'inline-block';
                    msg.textContent = '';

                    var data = new URLSearchParams();
                    data.append('action', '<?php echo esc_js(self::AJAX_ACTION); ?>');
                    data.append('_ajax_nonce', '<?php echo esc_js($nonce); ?>');
                    data.append('q', query);
                    data.append('max_pages', String(Math.max(1, Math.min(5, maxPages))));

                    fetch('<?php echo esc_url($ajaxUrl); ?>', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: data.toString()
                    })
                    .then(function (res) { return res.json(); })
                    .then(function (json) {
                        spinner.style.display = 'none';
                        btn.disabled = false;

                        if (json.success) {
                            msg.style.color = 'green';
                            msg.textContent = json.data.message;
                        } else {
                            msg.style.color = 'red';
                            msg.textContent = json.data && json.data.message
                                ? json.data.message
                                : '<?php echo esc_js(__('Erro desconhecido.', 'vinspe')); ?>';
                        }
                    })
                    .catch(function () {
                        spinner.style.display = 'none';
                        btn.disabled = false;
                        msg.style.color = 'red';
                        msg.textContent = '<?php echo esc_js(__('Falha na requisicao AJAX.', 'vinspe')); ?>';
                    });
                });
            }());
            </script>
        </div>
        <?php
    }

    public function handleSaveSettings(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permissao negada.', 'vinspe'), 403);
        }

        check_admin_referer(self::SETTINGS_NONCE_ACTION);

        $apiKey = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
        $appId = isset($_POST['app_id']) ? sanitize_text_field(wp_unslash($_POST['app_id'])) : '';

        if ($apiKey !== '') {
            update_option(self::OPTION_API_KEY, $apiKey, false);
        }

        if ($appId !== '') {
            update_option(self::OPTION_APP_ID, $appId, false);
        } else {
            delete_option(self::OPTION_APP_ID);
        }

        wp_safe_redirect(add_query_arg(
            [
                'page' => self::PAGE_SLUG,
                'mvp_settings' => '1',
            ],
            admin_url('tools.php'),
        ));
        exit;
    }

    public function handleManualImport(): void
    {
        check_ajax_referer(self::NONCE_ACTION);

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permissao negada.', 'vinspe')], 403);
        }

        if ((string) get_option(self::OPTION_API_KEY, '') === '') {
            wp_send_json_error(['message' => __('Configure a Application Key da IMVDb antes de importar.', 'vinspe')], 400);
        }

        $query = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        if ($query === '') {
            wp_send_json_error(['message' => __('Informe uma busca para importar.', 'vinspe')], 400);
        }

        $maxPages = isset($_POST['max_pages']) ? (int) $_POST['max_pages'] : 1;
        $maxPages = max(1, min(5, $maxPages));

        $jobId = $this->jobService->createJob(
            params: [
                'q' => $query,
                'max_pages' => $maxPages,
            ],
            userId: get_current_user_id(),
            jobType: 'manual',
        );

        if ($jobId === 0) {
            wp_send_json_error(['message' => __('Falha ao criar o job de importacao.', 'vinspe')], 500);
        }

        wp_schedule_single_event(time() + 1, 'mvp_process_import_jobs');

        wp_send_json_success([
            'job_id' => $jobId,
            'message' => sprintf(
                __('Job #%d criado. O processamento sera iniciado em instantes.', 'vinspe'),
                $jobId,
            ),
        ]);
    }

    private function renderJobStatusTable(ImportJob $job): void
    {
        $statusLabels = [
            'queued' => __('Na fila', 'vinspe'),
            'running' => __('Em execucao', 'vinspe'),
            'completed' => __('Concluido', 'vinspe'),
            'failed' => __('Falhou', 'vinspe'),
        ];

        $statusLabel = $statusLabels[$job->status] ?? $job->status;
        $statusClass = match ($job->status) {
            'completed' => 'notice-success',
            'failed' => 'notice-error',
            'running' => 'notice-warning',
            default => 'notice-info',
        };

        $startedAt = $job->startedAt !== null
            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($job->startedAt))
            : '-';
        $completedAt = $job->completedAt !== null
            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($job->completedAt))
            : '-';

        ?>
        <div class="notice <?php echo esc_attr($statusClass); ?>" style="padding:8px 12px;">
            <strong><?php esc_html_e('Status:', 'vinspe'); ?></strong>
            <?php echo esc_html($statusLabel); ?>
        </div>

        <table class="widefat striped" style="max-width:600px;margin-top:12px;">
            <tbody>
                <tr><th scope="row"><?php esc_html_e('ID do Job', 'vinspe'); ?></th><td><?php echo esc_html((string) $job->id); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Tipo', 'vinspe'); ?></th><td><?php echo esc_html($job->jobType); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Inicio', 'vinspe'); ?></th><td><?php echo esc_html($startedAt); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Termino', 'vinspe'); ?></th><td><?php echo esc_html($completedAt); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Total inserido', 'vinspe'); ?></th><td><?php echo esc_html((string) $job->totalInserted); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Total atualizado', 'vinspe'); ?></th><td><?php echo esc_html((string) $job->totalUpdated); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Total ignorado', 'vinspe'); ?></th><td><?php echo esc_html((string) $job->totalSkipped); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Total de erros', 'vinspe'); ?></th><td><?php echo esc_html((string) $job->totalErrors); ?></td></tr>
            </tbody>
        </table>
        <?php
    }
}

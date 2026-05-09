<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Controllers;

use Vinspe\Modules\Ads\Services\AdReportService;

/**
 * WordPress admin controller for the Ads module.
 *
 * Registers an "Anúncios" admin menu page under the Tools menu and renders
 * a dashboard table showing campaign performance metrics.
 *
 * Requirements:
 *   8.9  — Admin panel reports with total impressions, total clicks, CTR
 *           and delivery percentage.
 *   13.1 — Module has its own controller class.
 *   13.4 — Hooks are registered in bootstrap/controller classes.
 */
final class AdAdminController
{
    /** Capability required to access the ads admin page. */
    private const REQUIRED_CAPABILITY = 'manage_options';

    /** Menu slug used to identify the admin page. */
    private const MENU_SLUG = 'mvp-ads-dashboard';

    public function __construct(
        private readonly AdReportService $reportService,
    ) {}

    /**
     * Register the admin menu page.
     *
     * Must be called inside an `admin_menu` hook.
     *
     * Requirement 8.9 — Expose campaign reports in the admin panel.
     */
    public function register(): void
    {
        add_management_page(
            page_title: __('Anúncios — Dashboard', 'vinspe'),
            menu_title: __('Anúncios', 'vinspe'),
            capability: self::REQUIRED_CAPABILITY,
            menu_slug:  self::MENU_SLUG,
            callback:   [$this, 'renderDashboard'],
        );
    }

    /**
     * Render the campaign dashboard page.
     *
     * Outputs an HTML table listing all active campaigns with their
     * performance metrics: impressions, clicks, CTR and delivery %.
     *
     * Requirement 8.9 — Display total impressions, total clicks, CTR and
     *                    delivery percentage in the admin panel.
     */
    public function renderDashboard(): void
    {
        if (!current_user_can(self::REQUIRED_CAPABILITY)) {
            wp_die(
                esc_html__('Você não tem permissão para acessar esta página.', 'vinspe'),
                403,
            );
        }

        $reports = $this->reportService->getAllCampaignReports();

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Anúncios — Dashboard de Campanhas', 'vinspe'); ?></h1>

            <?php if (empty($reports)) : ?>
                <p><?php esc_html_e('Nenhuma campanha ativa encontrada.', 'vinspe'); ?></p>
            <?php else : ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('ID', 'vinspe'); ?></th>
                            <th scope="col"><?php esc_html_e('Campanha', 'vinspe'); ?></th>
                            <th scope="col"><?php esc_html_e('Anunciante', 'vinspe'); ?></th>
                            <th scope="col"><?php esc_html_e('Status', 'vinspe'); ?></th>
                            <th scope="col"><?php esc_html_e('Início', 'vinspe'); ?></th>
                            <th scope="col"><?php esc_html_e('Término', 'vinspe'); ?></th>
                            <th scope="col" style="text-align:right;"><?php esc_html_e('Impressões', 'vinspe'); ?></th>
                            <th scope="col" style="text-align:right;"><?php esc_html_e('Cliques', 'vinspe'); ?></th>
                            <th scope="col" style="text-align:right;"><?php esc_html_e('CTR (%)', 'vinspe'); ?></th>
                            <th scope="col" style="text-align:right;"><?php esc_html_e('Entrega (%)', 'vinspe'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reports as $report) : ?>
                            <?php $campaign = $report['campaign']; ?>
                            <tr>
                                <td><?php echo esc_html((string) ($campaign?->id ?? '—')); ?></td>
                                <td><?php echo esc_html($campaign?->title ?? '—'); ?></td>
                                <td><?php echo esc_html($campaign?->advertiser ?? '—'); ?></td>
                                <td><?php echo esc_html($campaign?->status ?? '—'); ?></td>
                                <td><?php echo esc_html($campaign?->startDate ?? '—'); ?></td>
                                <td><?php echo esc_html($campaign?->endDate ?? '—'); ?></td>
                                <td style="text-align:right;"><?php echo esc_html((string) $report['total_impressions']); ?></td>
                                <td style="text-align:right;"><?php echo esc_html((string) $report['total_clicks']); ?></td>
                                <td style="text-align:right;"><?php echo esc_html(number_format($report['ctr'], 2)); ?>%</td>
                                <td style="text-align:right;"><?php echo esc_html(number_format($report['delivery_pct'], 2)); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}

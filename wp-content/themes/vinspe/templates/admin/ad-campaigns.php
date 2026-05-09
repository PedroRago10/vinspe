<?php

declare(strict_types=1);

/**
 * Admin template: Ad Campaigns management.
 *
 * Expected variables:
 *   @var array $campaigns  Array of AdCampaignDTO.
 *
 * Requirement 8.1  — Manage ad campaigns in admin.
 * Requirement 8.9  — Show impressions, clicks, CTR, delivery %.
 * Requirement 14.6 — ARIA labels.
 */

if (!current_user_can('manage_options')) {
    wp_die(esc_html__('Acesso negado.', 'vinspe'), 403);
}
?>
<div class="wrap vinspe-admin" id="ad-campaigns">
    <h1 class="wp-heading-inline"><?php esc_html_e('Campanhas Publicitárias', 'vinspe'); ?></h1>

    <a
        href="<?php echo esc_url(admin_url('admin.php?page=vinspe-ad-campaigns&action=new')); ?>"
        class="page-title-action"
        aria-label="<?php esc_attr_e('Criar nova campanha', 'vinspe'); ?>"
    >
        <?php esc_html_e('Nova Campanha', 'vinspe'); ?>
    </a>

    <hr class="wp-header-end" />

    <!-- Notifications region -->
    <div
        id="ad-campaigns-notices"
        aria-live="polite"
        aria-atomic="true"
        class="vinspe-admin__notices"
    ></div>

    <?php if (!empty($campaigns)) : ?>
        <table
            class="wp-list-table widefat fixed striped"
            aria-label="<?php esc_attr_e('Lista de campanhas publicitárias', 'vinspe'); ?>"
        >
            <thead>
                <tr>
                    <th scope="col" class="column-title"><?php esc_html_e('Campanha', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Anunciante', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Período', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Status', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Impressões', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Cliques', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('CTR', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Entrega', 'vinspe'); ?></th>
                    <th scope="col"><?php esc_html_e('Ações', 'vinspe'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($campaigns as $campaign) :
                    $id          = (int) ($campaign->id ?? 0);
                    $title       = esc_html((string) ($campaign->title ?? ''));
                    $advertiser  = esc_html((string) ($campaign->advertiser ?? ''));
                    $startDate   = esc_html((string) ($campaign->start_date ?? ''));
                    $endDate     = esc_html((string) ($campaign->end_date ?? ''));
                    $status      = (string) ($campaign->status ?? 'active');
                    $impressions = (int) ($campaign->total_impressions ?? 0);
                    $clicks      = (int) ($campaign->total_clicks ?? 0);
                    $ctr         = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0;
                    $impLimit    = (int) ($campaign->impression_limit ?? 0);
                    $delivery    = $impLimit > 0 ? round(($impressions / $impLimit) * 100, 1) : '—';
                    $editUrl     = esc_url(admin_url('admin.php?page=vinspe-ad-campaigns&action=edit&id=' . $id));
                ?>
                    <tr>
                        <td class="column-title">
                            <strong>
                                <a href="<?php echo $editUrl; ?>" aria-label="<?php echo esc_attr(sprintf(__('Editar campanha: %s', 'vinspe'), $title)); ?>">
                                    <?php echo $title; ?>
                                </a>
                            </strong>
                        </td>
                        <td><?php echo $advertiser; ?></td>
                        <td>
                            <time datetime="<?php echo esc_attr($startDate); ?>"><?php echo $startDate; ?></time>
                            —
                            <time datetime="<?php echo esc_attr($endDate); ?>"><?php echo $endDate; ?></time>
                        </td>
                        <td>
                            <span class="badge badge--<?php echo esc_attr($status); ?>">
                                <?php echo esc_html(ucfirst($status)); ?>
                            </span>
                        </td>
                        <td><?php echo esc_html(number_format($impressions)); ?></td>
                        <td><?php echo esc_html(number_format($clicks)); ?></td>
                        <td><?php echo esc_html($ctr . '%'); ?></td>
                        <td>
                            <?php if (is_numeric($delivery)) : ?>
                                <span aria-label="<?php echo esc_attr(sprintf(__('%s%% entregue', 'vinspe'), $delivery)); ?>">
                                    <?php echo esc_html($delivery . '%'); ?>
                                </span>
                            <?php else : ?>
                                <?php echo esc_html((string) $delivery); ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo $editUrl; ?>" class="button button-small">
                                <?php esc_html_e('Editar', 'vinspe'); ?>
                            </a>
                            <form
                                method="post"
                                action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                style="display:inline"
                                aria-label="<?php echo esc_attr(sprintf(__('Excluir campanha %s', 'vinspe'), $title)); ?>"
                            >
                                <?php wp_nonce_field('vinspe_delete_campaign_' . $id, 'vinspe_nonce'); ?>
                                <input type="hidden" name="action" value="vinspe_delete_campaign" />
                                <input type="hidden" name="campaign_id" value="<?php echo esc_attr((string) $id); ?>" />
                                <button
                                    type="submit"
                                    class="button button-small button-link-delete"
                                    aria-label="<?php echo esc_attr(sprintf(__('Excluir campanha: %s', 'vinspe'), $title)); ?>"
                                    onclick="return confirm('<?php echo esc_js(__('Confirmar exclusão?', 'vinspe')); ?>')"
                                >
                                    <?php esc_html_e('Excluir', 'vinspe'); ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <p class="vinspe-admin__empty"><?php esc_html_e('Nenhuma campanha cadastrada ainda.', 'vinspe'); ?></p>
    <?php endif; ?>

</div><!-- /.wrap -->

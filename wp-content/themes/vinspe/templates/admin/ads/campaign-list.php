<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Access denied', 403);
$saved   = !empty($_GET['saved']);
$deleted = !empty($_GET['deleted']);
?>
<div class="wrap">
    <div class='camping-header'>
        <h1 class="wp-heading-inline">
            <span class="dashicons dashicons-megaphone" style="font-size:28px;margin-right:6px;"></span>
            Vinspe Ads — Campanhas
        </h1>
        <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-ads','action'=>'new'], admin_url('admin.php'))); ?>" class="page-title-action">+ Nova campanha</a>
    </div>
    <hr class="wp-header-end">

    <?php if ($saved) : ?><div class="notice notice-success is-dismissible"><p>Campanha salva com sucesso.</p></div><?php endif; ?>
    <?php if ($deleted) : ?><div class="notice notice-success is-dismissible"><p>Campanha excluída.</p></div><?php endif; ?>

    <?php if (empty($campaigns)) : ?>
        <div style="margin-top:40px;text-align:center;color:#888;">
            <p style="font-size:16px;">Nenhuma campanha cadastrada ainda.</p>
            <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-ads','action'=>'new'], admin_url('admin.php'))); ?>" class="button button-primary button-hero">Criar primeira campanha</a>
        </div>
    <?php else : ?>
    <table class="wp-list-table widefat fixed striped" style="margin-top:20px;">
        <thead>
            <tr>
                <th>Campanha</th>
                <th>Anunciante</th>
                <th>Período</th>
                <th>Status</th>
                <th style="text-align:right">Impressões</th>
                <th style="text-align:right">Cliques</th>
                <th style="text-align:right">CTR</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($campaigns as $c) :
                $editUrl   = add_query_arg(['page'=>'vinspe-ads','action'=>'edit','id'=>$c->id], admin_url('admin.php'));
                $creatUrl  = add_query_arg(['page'=>'vinspe-creatives','campaign'=>$c->id], admin_url('admin.php'));
                $statusBg  = ['active'=>'#00a32a','paused'=>'#dba617','ended'=>'#646970'][$c->status] ?? '#646970';
                // Count impressions/clicks from the campaign's creatives
                global $wpdb;
                $prefix = $wpdb->prefix;
                $imps  = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(impression_count),0) FROM {$prefix}mv_ad_creatives WHERE campaign_id=%d", $c->id));
                $clicks = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(click_count),0) FROM {$prefix}mv_ad_creatives WHERE campaign_id=%d", $c->id));
                $ctr = $imps > 0 ? round($clicks / $imps * 100, 2) : 0;
            ?>
            <tr>
                <td>
                    <strong><a href="<?php echo esc_url($editUrl); ?>"><?php echo esc_html($c->title); ?></a></strong>
                    <?php if ($c->notes) : ?><br><small style="color:#888;"><?php echo esc_html(wp_trim_words($c->notes, 10)); ?></small><?php endif; ?>
                    <div class="row-actions">
                        <span><a href="<?php echo esc_url($editUrl); ?>">Editar</a> | </span>
                        <span><a href="<?php echo esc_url($creatUrl); ?>">Ver peças</a> | </span>
                        <span><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                            <?php wp_nonce_field('vinspe_delete_campaign_'.$c->id); ?>
                            <input type="hidden" name="action" value="vinspe_delete_campaign">
                            <input type="hidden" name="id" value="<?php echo esc_attr($c->id); ?>">
                            <button type="submit" class="button-link-delete" onclick="return confirm('Excluir campanha e todas as peças?')">Excluir</button>
                        </form></span>
                    </div>
                </td>
                <td><?php echo esc_html($c->advertiser); ?></td>
                <td><?php echo esc_html($c->startDate); ?> → <?php echo esc_html($c->endDate); ?></td>
                <td><span style="background:<?php echo esc_attr($statusBg); ?>;color:#fff;padding:2px 8px;border-radius:3px;font-size:12px;"><?php echo esc_html(ucfirst($c->status)); ?></span></td>
                <td style="text-align:right"><?php echo esc_html(number_format($imps)); ?></td>
                <td style="text-align:right"><?php echo esc_html(number_format($clicks)); ?></td>
                <td style="text-align:right"><?php echo esc_html($ctr); ?>%</td>
                <td>
                    <a href="<?php echo esc_url($creatUrl); ?>" class="button button-small">Peças (<?php
                        $nc = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}mv_ad_creatives WHERE campaign_id=%d", $c->id));
                        echo $nc;
                    ?>)</a>
                    <a href="<?php echo esc_url($editUrl); ?>" class="button button-small">Editar</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

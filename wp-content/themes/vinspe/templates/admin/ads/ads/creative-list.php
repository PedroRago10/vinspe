<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Access denied', 403);
$campFilter = (int) ($_GET['campaign'] ?? 0);
$saved   = !empty($_GET['saved']);
$deleted = !empty($_GET['deleted']);
$newUrl  = add_query_arg(['page'=>'vinspe-creatives','action'=>'new','campaign'=>$campFilter], admin_url('admin.php'));
?>
<div class="wrap">
    <div class='camping-header'>
    <h1 class="wp-heading-inline">Peças Publicitárias</h1>
    <span>
    <a href="<?php echo esc_url($newUrl); ?>" class="page-title-action">+ Nova peça</a>
    <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-ads'], admin_url('admin.php'))); ?>" class="page-title-action">← Campanhas</a>
</span>
</div>
    <hr class="wp-header-end">

    <?php if ($saved) : ?><div class="notice notice-success is-dismissible"><p>Peça salva.</p></div><?php endif; ?>
    <?php if ($deleted) : ?><div class="notice notice-success is-dismissible"><p>Peça excluída.</p></div><?php endif; ?>

    <?php if ($campFilter && !empty($campaigns)) :
        $activeCamp = null;
        foreach ($campaigns as $cc) { if ($cc->id === $campFilter) { $activeCamp = $cc; break; } }
        if ($activeCamp) : ?>
        <div style="background:#f6f7f7;border:1px solid #ddd;padding:10px 16px;border-radius:4px;margin-bottom:16px;display:flex;align-items:center;gap:16px;">
            <strong><?php echo esc_html($activeCamp->title); ?></strong>
            <span style="color:#888;"><?php echo esc_html($activeCamp->advertiser); ?></span>
            <span><?php echo esc_html($activeCamp->startDate); ?> → <?php echo esc_html($activeCamp->endDate); ?></span>
            <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-ads','action'=>'edit','id'=>$campFilter], admin_url('admin.php'))); ?>" class="button button-small">Editar campanha</a>
        </div>
    <?php endif; endif; ?>

    <?php if (empty($creatives)) : ?>
        <div style="margin-top:40px;text-align:center;color:#888;">
            <p style="font-size:16px;">Nenhuma peça cadastrada<?php echo $campFilter ? ' para esta campanha' : ''; ?>.</p>
            <a href="<?php echo esc_url($newUrl); ?>" class="button button-primary button-hero">Criar primeira peça</a>
        </div>
    <?php else : ?>
    <table class="wp-list-table widefat fixed striped" style="margin-top:12px;">
        <thead>
            <tr>
                <th>Título / Tipo</th>
                <th>Campanha</th>
                <th>Posição</th>
                <th>Preview</th>
                <th style="text-align:right">Impressões</th>
                <th style="text-align:right">Limite</th>
                <th>Status</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $campaignMap = [];
            foreach ($campaigns as $cc) $campaignMap[$cc->id] = $cc->title;

            foreach ($creatives as $cr) :
                $editUrl = add_query_arg(['page'=>'vinspe-creatives','action'=>'edit','id'=>$cr->id], admin_url('admin.php'));
                $posLabels = [
                    'home_top'=>'Home topo','home_mid'=>'Home meio','sidebar'=>'Sidebar',
                    'feed_inline'=>'Feed inline','between_lists'=>'Entre listas',
                    'mobile_sticky'=>'Mobile sticky','header'=>'Header','footer'=>'Footer',
                    'pre_roll'=>'Pre-roll (vídeo)',
                ];
                $statusBg = ['active'=>'#00a32a','paused'=>'#dba617','exhausted'=>'#d63638'][$cr->status] ?? '#646970';
                $typeIcon = $cr->creativeType === 'video' ? '🎬' : ($cr->creativeType === 'html' ? '🖥️' : '🖼️');
            ?>
            <tr>
                <td>
                    <strong><a href="<?php echo esc_url($editUrl); ?>"><?php echo esc_html($cr->content ? (strlen($cr->content) > 40 ? substr($cr->content, 0, 40).'…' : $cr->content) : '(sem título)'); ?></a></strong>
                    <br><small><?php echo $typeIcon; ?> <?php echo esc_html(ucfirst($cr->creativeType)); ?></small>
                    <div class="row-actions">
                        <span><a href="<?php echo esc_url($editUrl); ?>">Editar</a> | </span>
                        <span><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                            <?php wp_nonce_field('vinspe_delete_creative_'.$cr->id); ?>
                            <input type="hidden" name="action" value="vinspe_delete_creative">
                            <input type="hidden" name="id" value="<?php echo esc_attr($cr->id); ?>">
                            <button type="submit" class="button-link-delete" onclick="return confirm('Excluir esta peça?')">Excluir</button>
                        </form></span>
                    </div>
                </td>
                <td><?php echo esc_html($campaignMap[$cr->campaignId] ?? '#'.$cr->campaignId); ?></td>
                <td><?php echo esc_html($posLabels[$cr->position->value] ?? $cr->position->value); ?></td>
                <td>
                    <?php if ($cr->creativeType === 'image' && $cr->content) : ?>
                        <img src="<?php echo esc_url($cr->content); ?>" alt="" style="max-width:80px;max-height:40px;border-radius:3px;">
                    <?php elseif ($cr->creativeType === 'video' && $cr->videoUrl) : ?>
                        <a href="<?php echo esc_url($cr->videoUrl); ?>" target="_blank" class="button button-small">▶ Ver vídeo</a>
                    <?php else : ?>
                        <span style="color:#888;">—</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right"><?php echo esc_html(number_format($cr->impressionCount)); ?></td>
                <td style="text-align:right"><?php echo $cr->impressionLimit !== null ? esc_html(number_format($cr->impressionLimit)) : '∞'; ?></td>
                <td><span style="background:<?php echo esc_attr($statusBg); ?>;color:#fff;padding:2px 8px;border-radius:3px;font-size:12px;"><?php echo esc_html(ucfirst($cr->status)); ?></span></td>
                <td><a href="<?php echo esc_url($editUrl); ?>" class="button button-small">Editar</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

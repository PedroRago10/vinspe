<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Access denied', 403);
$isEdit = $campaign !== null;
$title = $isEdit ? 'Editar Campanha' : 'Nova Campanha';
?>
<div class="wrap">
    <h1><?php echo esc_html($title); ?></h1>
    <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-ads'], admin_url('admin.php'))); ?>" class="page-title-action">← Voltar para campanhas</a>
    <hr class="wp-header-end">

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:700px;margin-top:20px;">
        <?php wp_nonce_field('vinspe_save_campaign'); ?>
        <input type="hidden" name="action" value="vinspe_save_campaign">
        <?php if ($isEdit) : ?>
        <input type="hidden" name="id" value="<?php echo esc_attr($campaign->id); ?>">
        <?php endif; ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="title">Título da campanha *</label></th>
                <td><input type="text" id="title" name="title" class="regular-text" value="<?php echo esc_attr($isEdit ? $campaign->title : ''); ?>" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="advertiser">Anunciante *</label></th>
                <td><input type="text" id="advertiser" name="advertiser" class="regular-text" value="<?php echo esc_attr($isEdit ? $campaign->advertiser : ''); ?>" required>
                <p class="description">Nome da empresa ou pessoa anunciante.</p></td>
            </tr>
            <tr>
                <th scope="row"><label for="start_date">Data de início *</label></th>
                <td><input type="date" id="start_date" name="start_date" class="regular-text" value="<?php echo esc_attr($isEdit ? $campaign->startDate : date('Y-m-d')); ?>" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="end_date">Data de término *</label></th>
                <td><input type="date" id="end_date" name="end_date" class="regular-text" value="<?php echo esc_attr($isEdit ? $campaign->endDate : date('Y-m-d', strtotime('+30 days'))); ?>" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="status">Status</label></th>
                <td>
                    <select id="status" name="status">
                        <?php foreach (['active'=>'Ativa','paused'=>'Pausada','ended'=>'Encerrada'] as $val => $lbl) : ?>
                        <option value="<?php echo esc_attr($val); ?>" <?php selected($isEdit ? $campaign->status : 'active', $val); ?>><?php echo esc_html($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="budget">Budget (R$)</label></th>
                <td><input type="number" id="budget" name="budget" class="small-text" min="0" step="0.01" value="<?php echo esc_attr($isEdit && $campaign->budget !== null ? $campaign->budget : ''); ?>">
                <p class="description">Opcional. Apenas para controle interno.</p></td>
            </tr>
            <tr>
                <th scope="row"><label for="notes">Notas internas</label></th>
                <td><textarea id="notes" name="notes" class="large-text" rows="3"><?php echo esc_textarea($isEdit ? ($campaign->notes ?? '') : ''); ?></textarea>
                <p class="description">Observações internas sobre a campanha (não aparecem para o usuário).</p></td>
            </tr>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary button-hero"><?php echo $isEdit ? 'Salvar alterações' : 'Criar campanha'; ?></button>
            <?php if ($isEdit) : ?>
            <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-creatives','action'=>'new','campaign'=>$campaign->id], admin_url('admin.php'))); ?>" class="button button-secondary" style="margin-left:8px;">+ Adicionar peça (creative)</a>
            <?php endif; ?>
        </p>
    </form>
</div>

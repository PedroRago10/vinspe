<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Access denied', 403);
use Vinspe\Modules\Ads\Models\AdPosition;

$isEdit    = $creative !== null;
$pageTitle = $isEdit ? 'Editar Peça' : 'Nova Peça';
$campId    = $isEdit ? $creative->campaignId : (int) ($_GET['campaign'] ?? 0);

$positions = [
    'home_top'      => 'Home — Topo',
    'home_mid'      => 'Home — Meio',
    'sidebar'       => 'Sidebar',
    'feed_inline'   => 'Feed — Inline',
    'between_lists' => 'Entre listas',
    'mobile_sticky' => 'Mobile sticky',
    'header'        => 'Header',
    'footer'        => 'Footer',
    'pre_roll'      => '🎬 Pre-roll (antes do vídeo)',
];

$currentPos  = $isEdit ? $creative->position->value : 'sidebar';
$currentType = $isEdit ? $creative->creativeType : 'image';
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>
    <a href="<?php echo esc_url(add_query_arg(['page'=>'vinspe-creatives','campaign'=>$campId], admin_url('admin.php'))); ?>" class="page-title-action">← Voltar para peças</a>
    <hr class="wp-header-end">

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:800px;margin-top:20px;" id="creative-form">
        <?php wp_nonce_field('vinspe_save_creative'); ?>
        <input type="hidden" name="action" value="vinspe_save_creative">
        <input type="hidden" name="campaign_id" value="<?php echo esc_attr($campId); ?>">
        <?php if ($isEdit) : ?>
        <input type="hidden" name="id" value="<?php echo esc_attr($creative->id); ?>">
        <?php endif; ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="creative_type">Tipo de peça *</label></th>
                <td>
                    <select id="creative_type" name="creative_type" onchange="vinspeAdTypeChange(this.value)">
                        <option value="image"  <?php selected($currentType, 'image'); ?>>🖼️ Imagem (banner)</option>
                        <option value="video"  <?php selected($currentType, 'video'); ?>>🎬 Vídeo (pre-roll)</option>
                        <option value="html"   <?php selected($currentType, 'html');  ?>>🖥️ HTML personalizado</option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="position">Posição *</label></th>
                <td>
                    <select id="position" name="position" onchange="vinspePositionChange(this.value)">
                        <?php foreach ($positions as $val => $lbl) : ?>
                        <option value="<?php echo esc_attr($val); ?>" <?php selected($currentPos, $val); ?>><?php echo esc_html($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">Onde este anúncio será exibido.</p>
                </td>
            </tr>

            <!-- IMAGE fields -->
            <tr class="field-image field-html" style="<?php echo !in_array($currentType, ['image','html']) ? 'display:none' : ''; ?>">
                <th scope="row"><label for="content">URL da imagem / HTML *</label></th>
                <td>
                    <input type="text" id="content" name="content" class="large-text" value="<?php echo esc_attr($isEdit ? $creative->content : ''); ?>" placeholder="https://... ou cole HTML aqui">
                    <p class="description" id="content-hint-image">URL completa da imagem do banner (JPG, PNG, WebP).</p>
                    <p class="description" id="content-hint-html" style="display:none">Cole o código HTML do anúncio. Será sanitizado automaticamente.</p>
                </td>
            </tr>

            <!-- VIDEO fields -->
            <tr class="field-video" style="<?php echo $currentType !== 'video' ? 'display:none' : ''; ?>">
                <th scope="row"><label for="video_url">URL do vídeo *</label></th>
                <td>
                    <input type="url" id="video_url" name="video_url" class="large-text" value="<?php echo esc_attr($isEdit ? ($creative->videoUrl ?? '') : ''); ?>" placeholder="https://youtube.com/watch?v=... ou URL direta de MP4">
                    <p class="description">YouTube, Vimeo ou URL direta de arquivo MP4/WebM. O vídeo será exibido antes do videoclipe.</p>
                </td>
            </tr>
            <tr class="field-video" style="<?php echo $currentType !== 'video' ? 'display:none' : ''; ?>">
                <th scope="row"><label for="content">Thumbnail (opcional)</label></th>
                <td>
                    <input type="url" id="content_video" name="content" class="large-text" value="<?php echo esc_attr($isEdit ? $creative->content : ''); ?>" placeholder="URL da imagem de preview do anúncio">
                    <p class="description">Imagem exibida enquanto o vídeo carrega. Se vazio, usa o thumbnail do YouTube/Vimeo.</p>
                </td>
            </tr>
            <tr class="field-video" style="<?php echo $currentType !== 'video' ? 'display:none' : ''; ?>">
                <th scope="row"><label for="skip_after_seconds">Pular após (segundos)</label></th>
                <td>
                    <input type="number" id="skip_after_seconds" name="skip_after_seconds" class="small-text" min="0" max="30" value="<?php echo esc_attr($isEdit ? $creative->skipAfterSeconds : 5); ?>">
                    <p class="description">Após quantos segundos o botão "Pular anúncio" aparece. Use 0 para anúncio não-pulável.</p>
                </td>
            </tr>

            <tr>
                <th scope="row"><label for="destination_url">URL de destino</label></th>
                <td>
                    <input type="url" id="destination_url" name="destination_url" class="large-text" value="<?php echo esc_attr($isEdit ? ($creative->destinationUrl ?? '') : ''); ?>" placeholder="https://...">
                    <p class="description">URL para onde o usuário vai ao clicar no anúncio.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="impression_limit">Limite de impressões</label></th>
                <td>
                    <input type="number" id="impression_limit" name="impression_limit" class="regular-text" min="0" value="<?php echo esc_attr($isEdit && $creative->impressionLimit !== null ? $creative->impressionLimit : ''); ?>" placeholder="Sem limite">
                    <p class="description">Ao atingir este número, a peça é pausada automaticamente. Deixe vazio para sem limite.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="click_limit">Limite de cliques</label></th>
                <td>
                    <input type="number" id="click_limit" name="click_limit" class="regular-text" min="0" value="<?php echo esc_attr($isEdit && $creative->clickLimit !== null ? $creative->clickLimit : ''); ?>" placeholder="Sem limite">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="status_creative">Status</label></th>
                <td>
                    <select id="status_creative" name="status">
                        <option value="active" <?php selected($isEdit ? $creative->status : 'active', 'active'); ?>>✅ Ativa</option>
                        <option value="paused" <?php selected($isEdit ? $creative->status : 'active', 'paused'); ?>>⏸️ Pausada</option>
                    </select>
                </td>
            </tr>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary button-hero"><?php echo $isEdit ? 'Salvar alterações' : 'Criar peça'; ?></button>
        </p>
    </form>
</div>

<script>
function vinspeAdTypeChange(type) {
    document.querySelectorAll('.field-image,.field-html,.field-video').forEach(el => el.style.display = 'none');
    if (type === 'image') {
        document.querySelectorAll('.field-image').forEach(el => el.style.display = '');
        document.getElementById('content-hint-image').style.display = '';
        document.getElementById('content-hint-html').style.display = 'none';
    } else if (type === 'html') {
        document.querySelectorAll('.field-html').forEach(el => el.style.display = '');
        document.getElementById('content-hint-image').style.display = 'none';
        document.getElementById('content-hint-html').style.display = '';
    } else if (type === 'video') {
        document.querySelectorAll('.field-video').forEach(el => el.style.display = '');
        // auto-set position to pre_roll
        const posSelect = document.getElementById('position');
        if (posSelect) posSelect.value = 'pre_roll';
    }
}

function vinspePositionChange(pos) {
    if (pos === 'pre_roll') {
        const typeSelect = document.getElementById('creative_type');
        if (typeSelect && typeSelect.value !== 'video') {
            typeSelect.value = 'video';
            vinspeAdTypeChange('video');
        }
    }
}

// Init on load
document.addEventListener('DOMContentLoaded', function() {
    var type = document.getElementById('creative_type').value;
    vinspeAdTypeChange(type);
});
</script>

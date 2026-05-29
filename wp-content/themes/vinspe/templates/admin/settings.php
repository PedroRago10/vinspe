<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$heroMode    = (string) get_option('vinspe_hero_video_mode', 'most_popular');
$heroId      = (int)    get_option('vinspe_hero_video_id', 0);
$saved       = !empty($_GET['settings-updated']);

global $wpdb;
$prefix = $wpdb->prefix;

$videos = $wpdb->get_results(
    "SELECT mv.id,
            COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS title,
            (SELECT ep.post_title FROM {$prefix}mv_relationships er
             INNER JOIN {$wpdb->posts} ep ON ep.ID = er.entity_post_id
             WHERE er.music_video_id = mv.id AND er.entity_type IN ('artist','featured_artist')
             ORDER BY er.sort_order ASC LIMIT 1) AS artist_name
     FROM {$prefix}mv_music_videos mv
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE mv.status = 'published' AND p.post_status = 'publish'
     ORDER BY title ASC
     LIMIT 200"
) ?: [];

$modeOptions = [
    'most_popular' => ['label' => 'Mais popular', 'desc' => 'Videoclipe com maior média de avaliações'],
    'latest'       => ['label' => 'Mais recente',  'desc' => 'Último videoclipe adicionado ao catálogo'],
    'specific'     => ['label' => 'Específico',    'desc' => 'Escolha manualmente qual vídeo aparece no hero'],
];
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Configurações</h1>
                <p class="va-page-header__sub">Configurações gerais da plataforma Vinspe</p>
            </div>
        </div>
    </div>

    <?php if ($saved) : ?>
    <div class="va-notice va-notice--success">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        Configurações salvas com sucesso.
    </div>
    <?php endif; ?>

    <form method="post" action="options.php">
        <?php settings_fields('vinspe_settings'); ?>

        <div class="va-layout-2col">
            <!-- Main -->
            <div>
                <!-- Hero do site -->
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Hero da página inicial</h2>
                    </div>
                    <div class="va-section__body">
                        <p style="font-size:13px;color:var(--va-muted);margin:0 0 18px;">O hero é o videoclipe em destaque exibido na primeira dobra da home.</p>

                        <div class="va-field" style="margin-bottom:20px;">
                            <label class="va-label">Modo de seleção</label>
                            <div class="va-radio-group">
                                <?php foreach ($modeOptions as $mVal => $mOpt) : ?>
                                <label class="va-radio <?php echo $heroMode === $mVal ? 'va-radio--checked' : ''; ?>" onclick="syncHeroMode('<?php echo esc_js($mVal); ?>')">
                                    <input type="radio" name="vinspe_hero_video_mode" value="<?php echo esc_attr($mVal); ?>" <?php checked($heroMode, $mVal); ?>>
                                    <div class="va-radio__body">
                                        <span class="va-radio__title"><?php echo esc_html($mOpt['label']); ?></span>
                                        <span class="va-radio__desc"><?php echo esc_html($mOpt['desc']); ?></span>
                                    </div>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="va-field" id="hero-specific-field" style="<?php echo $heroMode !== 'specific' ? 'display:none;' : ''; ?>">
                            <label class="va-label" for="vinspe_hero_video_id">Videoclipe específico</label>
                            <select name="vinspe_hero_video_id" id="vinspe_hero_video_id" class="va-select">
                                <option value="0">— Selecione um videoclipe —</option>
                                <?php foreach ($videos as $mv) : ?>
                                <option value="<?php echo esc_attr((string)$mv->id); ?>" <?php selected($heroId, (int)$mv->id); ?>>
                                    <?php echo esc_html(($mv->artist_name ?? '') . ' — ' . ($mv->title ?? '')); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sidebar -->
            <div>
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Links rápidos</h2>
                    </div>
                    <div style="padding:12px 0;">
                        <?php
                        $quickLinks = [
                            ['label'=>'Gerenciar videoclipes', 'url'=>add_query_arg('page','vinspe-catalog',admin_url('admin.php'))],
                            ['label'=>'Importar IMVDb',        'url'=>add_query_arg('page','mvp-importer',admin_url('tools.php'))],
                            ['label'=>'Gerenciar anúncios',    'url'=>add_query_arg('page','vinspe-ads',admin_url('admin.php'))],
                            ['label'=>'Usuários do site',      'url'=>admin_url('users.php')],
                        ];
                        foreach ($quickLinks as $ql) : ?>
                        <a href="<?php echo esc_url($ql['url']); ?>" style="display:flex;align-items:center;justify-content:space-between;padding:10px 20px;color:var(--va-muted2);font-size:13px;text-decoration:none;transition:background 0.12s;border-bottom:1px solid var(--va-border);" onmouseover="this.style.background='rgba(255,255,255,0.03)';" onmouseout="this.style.background='';">
                            <?php echo esc_html($ql['label']); ?>
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="va-form-actions">
            <?php submit_button('Salvar configurações', 'primary', 'submit', false, ['class'=>'va-btn va-btn--primary va-btn--lg']); ?>
        </div>
    </form>
</div>

<script>
function syncHeroMode(mode) {
    var field = document.getElementById('hero-specific-field');
    if (field) field.style.display = mode === 'specific' ? '' : 'none';
    document.querySelectorAll('.va-radio').forEach(function(el) {
        var radio = el.querySelector('input[type=radio]');
        el.classList.toggle('va-radio--checked', radio && radio.value === mode);
    });
}
document.querySelectorAll('.va-radio input[type=radio]').forEach(function(r) {
    r.addEventListener('change', function() { syncHeroMode(r.value); });
});
</script>

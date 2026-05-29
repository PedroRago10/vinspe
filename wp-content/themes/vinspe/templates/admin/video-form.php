<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

// Garante que o CSS admin e a body class são aplicados mesmo se o hook não bateu
wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

/**
 * Template: Adicionar Videoclipe Manualmente
 *
 * Variáveis esperadas (injetadas por Admin\Bootstrap::renderAddVideo):
 *   $artists   array de WP_Post (mv_artist)
 *   $directors array de WP_Post (mv_director)
 *   $studios   array de WP_Post (mv_studio)
 *   $genres    array de WP_Term (mv_genre)
 *   $error     string
 *   $success   int (mvId do vídeo criado)
 */

$artists   = $artists   ?? [];
$directors = $directors ?? [];
$studios   = $studios   ?? [];
$genres    = $genres    ?? [];
$error     = $error     ?? '';
$success   = $success   ?? 0;

$errorMessages = [
    'title_required'             => 'O título é obrigatório.',
    'artist_required_for_publish' => 'Para publicar diretamente, selecione um artista.',
];
$errorMsg = $errorMessages[$error] ?? ($error !== '' ? urldecode($error) : '');

$listUrl = admin_url('admin.php?page=vinspe-catalog');
?>
<div class="wrap vinspe-admin-page">

    <!-- ── PAGE HEADER ──────────────────────────────────────────────── -->
    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Adicionar Videoclipe</h1>
                <p class="va-page-header__sub">Cadastre um vídeo manualmente no catálogo</p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <a href="<?php echo esc_url($listUrl); ?>" class="va-btn va-btn--ghost">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                Voltar para lista
            </a>
        </div>
    </div>

    <?php if ($errorMsg !== '') : ?>
    <div class="va-notice va-notice--error">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?php echo esc_html($errorMsg); ?>
    </div>
    <?php endif; ?>

    <!-- ── FORM ─────────────────────────────────────────────────────── -->
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('vinspe_add_video'); ?>
        <input type="hidden" name="action" value="vinspe_add_video">

        <div class="va-layout-2col">

            <!-- ── COLUNA PRINCIPAL ─────────────────────────────────── -->
            <div style="display:flex;flex-direction:column;gap:20px;">

                <!-- Títulos -->
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Informações básicas</h2>
                    </div>
                    <div class="va-section__body">
                        <div class="va-form-grid" style="gap:16px;">

                            <div class="va-field va-form-col-full">
                                <label class="va-label va-label--required" for="title_pt_br">Título (PT-BR)</label>
                                <input type="text" id="title_pt_br" name="title_pt_br" class="va-input"
                                    placeholder="Nome do videoclipe em português"
                                    value="<?php echo esc_attr($_POST['title_pt_br'] ?? ''); ?>"
                                    required autofocus>
                                <span class="va-hint">Título principal exibido no site.</span>
                            </div>

                            <div class="va-field">
                                <label class="va-label" for="title_en_us">Título (EN-US)</label>
                                <input type="text" id="title_en_us" name="title_en_us" class="va-input"
                                    placeholder="Title in English (optional)"
                                    value="<?php echo esc_attr($_POST['title_en_us'] ?? ''); ?>">
                            </div>

                            <div class="va-field">
                                <label class="va-label" for="release_year">Ano de lançamento</label>
                                <input type="number" id="release_year" name="release_year" class="va-input"
                                    placeholder="ex: 2022"
                                    min="1950" max="<?php echo esc_attr((string) date('Y')); ?>"
                                    value="<?php echo esc_attr($_POST['release_year'] ?? ''); ?>">
                            </div>

                            <div class="va-field va-form-col-full">
                                <label class="va-label" for="description_pt_br">Descrição</label>
                                <textarea id="description_pt_br" name="description_pt_br" class="va-textarea" rows="4"
                                    placeholder="Sinopse ou contexto do videoclipe (opcional)"><?php echo esc_textarea($_POST['description_pt_br'] ?? ''); ?></textarea>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- Vídeo e mídia -->
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Vídeo e imagens</h2>
                    </div>
                    <div class="va-section__body">
                        <div class="va-form-grid" style="gap:16px;">

                            <div class="va-field va-form-col-full">
                                <label class="va-label" for="video_url">URL do vídeo (YouTube ou Vimeo)</label>
                                <input type="url" id="video_url" name="video_url" class="va-input"
                                    placeholder="https://www.youtube.com/watch?v=dQw4w9WgXcQ"
                                    value="<?php echo esc_attr($_POST['video_url'] ?? ''); ?>">
                                <span class="va-hint">Cole a URL completa do YouTube ou Vimeo. O ID será extraído automaticamente.</span>
                            </div>

                            <div class="va-field va-form-col-full" id="video-preview-wrap" style="display:none;">
                                <div style="background:var(--va-surface2);border:1px solid var(--va-border);border-radius:8px;overflow:hidden;aspect-ratio:16/9;max-width:420px;">
                                    <iframe id="video-preview-iframe" src="" frameborder="0" allowfullscreen style="width:100%;height:100%;"></iframe>
                                </div>
                            </div>

                            <div class="va-field va-form-col-full">
                                <label class="va-label" for="thumb_url">URL da thumbnail</label>
                                <input type="url" id="thumb_url" name="thumb_url" class="va-input"
                                    placeholder="https://img.youtube.com/vi/VIDEO_ID/hqdefault.jpg"
                                    value="<?php echo esc_attr($_POST['thumb_url'] ?? ''); ?>">
                                <span class="va-hint">Deixe vazio para usar a thumbnail padrão do YouTube/Vimeo (será preenchido automaticamente ao digitar o URL do vídeo).</span>
                            </div>

                            <!-- Preview da thumb -->
                            <div class="va-field" id="thumb-preview-wrap" style="<?php echo empty($_POST['thumb_url']) ? 'display:none;' : ''; ?>">
                                <img id="thumb-preview" src="<?php echo esc_url($_POST['thumb_url'] ?? ''); ?>" alt=""
                                    style="max-width:200px;border-radius:6px;border:1px solid var(--va-border);">
                            </div>

                        </div>
                    </div>
                </div>

                <!-- Créditos -->
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Créditos</h2>
                    </div>
                    <div class="va-section__body">
                        <div class="va-form-grid" style="gap:16px;">

                            <div class="va-field">
                                <label class="va-label" for="artist_id">Artista</label>
                                <select id="artist_id" name="artist_id" class="va-select">
                                    <option value="0">— Selecionar artista —</option>
                                    <?php foreach ($artists as $a) : ?>
                                    <option value="<?php echo esc_attr((string)$a->ID); ?>" <?php selected(($_POST['artist_id'] ?? 0), $a->ID); ?>>
                                        <?php echo esc_html($a->post_title); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="va-hint">Obrigatório para publicar diretamente.</span>
                            </div>

                            <div class="va-field">
                                <label class="va-label" for="director_id">Diretor</label>
                                <select id="director_id" name="director_id" class="va-select">
                                    <option value="0">— Selecionar diretor (opcional) —</option>
                                    <?php foreach ($directors as $d) : ?>
                                    <option value="<?php echo esc_attr((string)$d->ID); ?>" <?php selected(($_POST['director_id'] ?? 0), $d->ID); ?>>
                                        <?php echo esc_html($d->post_title); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="va-field">
                                <label class="va-label" for="studio_id">Produtora</label>
                                <select id="studio_id" name="studio_id" class="va-select">
                                    <option value="0">— Selecionar produtora (opcional) —</option>
                                    <?php foreach ($studios as $s) : ?>
                                    <option value="<?php echo esc_attr((string)$s->ID); ?>" <?php selected(($_POST['studio_id'] ?? 0), $s->ID); ?>>
                                        <?php echo esc_html($s->post_title); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="va-field">
                                <label class="va-label">Gêneros musicais</label>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;padding:12px 14px;background:var(--va-surface2);border:1px solid var(--va-border2);border-radius:8px;max-height:160px;overflow-y:auto;">
                                    <?php
                                    $selectedGenres = array_map('intval', (array) ($_POST['genres'] ?? []));
                                    if (!is_wp_error($genres) && !empty($genres)) :
                                        foreach ($genres as $genre) :
                                            $checked = in_array((int)$genre->term_id, $selectedGenres, true);
                                    ?>
                                    <label style="display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:20px;cursor:pointer;font-size:12px;font-weight:600;background:<?php echo $checked ? 'rgba(188,31,46,0.14)' : 'rgba(255,255,255,0.05)'; ?>;border:1px solid <?php echo $checked ? 'rgba(188,31,46,0.3)' : 'rgba(255,255,255,0.1)'; ?>;color:<?php echo $checked ? '#ff8a94' : 'var(--va-muted2)'; ?>;transition:all 0.15s;"
                                        onmouseenter="this.style.borderColor='rgba(188,31,46,0.3)'" onmouseleave="if(!this.querySelector('input').checked){this.style.borderColor='rgba(255,255,255,0.1)'}">
                                        <input type="checkbox" name="genres[]" value="<?php echo esc_attr((string)$genre->term_id); ?>"
                                            <?php checked($checked); ?>
                                            style="width:0;height:0;position:absolute;opacity:0;"
                                            onchange="var l=this.closest('label');if(this.checked){l.style.background='rgba(188,31,46,0.14)';l.style.borderColor='rgba(188,31,46,0.3)';l.style.color='#ff8a94';}else{l.style.background='rgba(255,255,255,0.05)';l.style.borderColor='rgba(255,255,255,0.1)';l.style.color='var(--va-muted2)';}">
                                        <?php echo esc_html($genre->name); ?>
                                    </label>
                                    <?php
                                        endforeach;
                                    else :
                                    ?>
                                    <span style="color:var(--va-muted);font-size:13px;">Nenhum gênero cadastrado ainda.</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

            </div><!-- /coluna principal -->

            <!-- ── SIDEBAR DIREITA ───────────────────────────────────── -->
            <div style="display:flex;flex-direction:column;gap:20px;">

                <!-- Status e publicação -->
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Publicação</h2>
                    </div>
                    <div class="va-section__body" style="display:flex;flex-direction:column;gap:14px;">

                        <div class="va-field">
                            <label class="va-label" for="status">Status</label>
                            <select id="status" name="status" class="va-select">
                                <option value="draft"     <?php selected(($_POST['status'] ?? 'draft'), 'draft'); ?>>Rascunho</option>
                                <option value="pending"   <?php selected(($_POST['status'] ?? 'draft'), 'pending'); ?>>Pendente de revisão</option>
                                <option value="published" <?php selected(($_POST['status'] ?? 'draft'), 'published'); ?>>Publicado</option>
                            </select>
                            <span class="va-hint" id="status-hint" style="color:var(--va-yellow);">
                                Para publicar diretamente, é necessário selecionar um artista.
                            </span>
                        </div>

                        <div style="border-top:1px solid var(--va-border);padding-top:14px;display:flex;flex-direction:column;gap:8px;">
                            <button type="submit" class="va-btn va-btn--primary va-btn--lg" style="width:100%;justify-content:center;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                Salvar videoclipe
                            </button>
                            <a href="<?php echo esc_url($listUrl); ?>" class="va-btn va-btn--ghost" style="width:100%;justify-content:center;">Cancelar</a>
                        </div>
                    </div>
                </div>

                <!-- Dicas -->
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Dicas</h2>
                    </div>
                    <div class="va-section__body">
                        <ul style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px;font-size:13px;color:var(--va-muted2);line-height:1.5;">
                            <li style="display:flex;gap:8px;align-items:flex-start;">
                                <span style="color:var(--va-red);flex-shrink:0;margin-top:2px;">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                </span>
                                Cole a URL do YouTube ou Vimeo — o thumbnail é preenchido automaticamente.
                            </li>
                            <li style="display:flex;gap:8px;align-items:flex-start;">
                                <span style="color:var(--va-red);flex-shrink:0;margin-top:2px;">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                </span>
                                Salve como <strong style="color:var(--va-text);">Rascunho</strong> primeiro e adicione artistas/créditos depois.
                            </li>
                            <li style="display:flex;gap:8px;align-items:flex-start;">
                                <span style="color:var(--va-red);flex-shrink:0;margin-top:2px;">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                </span>
                                Se o artista não existir ainda, crie-o em <a href="<?php echo esc_url(admin_url('edit.php?post_type=mv_artist')); ?>" style="color:var(--va-red);text-decoration:none;" target="_blank">Catálogo → Artistas</a> antes.
                            </li>
                        </ul>
                    </div>
                </div>

            </div><!-- /sidebar -->

        </div><!-- /layout-2col -->

    </form>

</div>

<script>
(function() {
    var videoInput = document.getElementById('video_url');
    var thumbInput = document.getElementById('thumb_url');
    var thumbPreview = document.getElementById('thumb-preview');
    var thumbWrap    = document.getElementById('thumb-preview-wrap');
    var videoWrap    = document.getElementById('video-preview-wrap');
    var videoFrame   = document.getElementById('video-preview-iframe');
    var statusSelect = document.getElementById('status');
    var statusHint   = document.getElementById('status-hint');
    var artistSelect = document.getElementById('artist_id');

    // Atualiza hint do status
    function updateStatusHint() {
        var isPublished = statusSelect.value === 'published';
        var hasArtist   = artistSelect.value !== '0';
        statusHint.style.display = (isPublished && !hasArtist) ? '' : 'none';
    }
    statusSelect.addEventListener('change', updateStatusHint);
    artistSelect.addEventListener('change', updateStatusHint);
    updateStatusHint();

    // Parse do URL do vídeo → preenche thumbnail automaticamente
    function parseVideoUrl(url) {
        // YouTube
        var ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
        if (ytMatch) {
            return { provider: 'youtube', id: ytMatch[1], thumb: 'https://img.youtube.com/vi/' + ytMatch[1] + '/hqdefault.jpg', embedSrc: 'https://www.youtube.com/embed/' + ytMatch[1] };
        }
        // Vimeo
        var vimeoMatch = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
        if (vimeoMatch) {
            return { provider: 'vimeo', id: vimeoMatch[1], thumb: '', embedSrc: 'https://player.vimeo.com/video/' + vimeoMatch[1] };
        }
        return null;
    }

    videoInput.addEventListener('input', function() {
        var url = this.value.trim();
        var parsed = parseVideoUrl(url);

        if (parsed) {
            // Preview do embed
            videoFrame.src = parsed.embedSrc;
            videoWrap.style.display = '';

            // Auto-preenche thumbnail se o campo estiver vazio
            if (parsed.thumb && thumbInput.value === '') {
                thumbInput.value = parsed.thumb;
                thumbPreview.src = parsed.thumb;
                thumbWrap.style.display = '';
            }
        } else {
            videoWrap.style.display = 'none';
            videoFrame.src = '';
        }
    });

    // Preview da thumbnail ao digitar URL
    thumbInput.addEventListener('input', function() {
        var url = this.value.trim();
        if (url) {
            thumbPreview.src = url;
            thumbWrap.style.display = '';
        } else {
            thumbWrap.style.display = 'none';
        }
    });

    // Dispara o parse se houver valor inicial (reload após erro)
    if (videoInput.value.trim()) {
        videoInput.dispatchEvent(new Event('input'));
    }
})();
</script>

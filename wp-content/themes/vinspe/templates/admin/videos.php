<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$heroMode     = (string) get_option('vinspe_hero_video_mode', 'most_popular');
$statusFilter = $statusFilter ?? '';
$search       = $search ?? '';
$videos       = $videos ?? [];
$total        = $total ?? 0;
$page         = $page ?? 1;
$pages        = $pages ?? 1;
$statusCounts = $statusCounts ?? [];
$perPage      = $perPage ?? 25;

$statusLabels = ['all' => 'Todos', 'published' => 'Publicados', 'draft' => 'Rascunho', 'pending' => 'Pendentes'];
$currentUrl   = add_query_arg('page', 'vinspe-catalog', admin_url('admin.php'));
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Videoclipes</h1>
                <p class="va-page-header__sub"><?php echo esc_html(number_format($total)); ?> vídeo<?php echo $total !== 1 ? 's' : ''; ?> no catálogo</p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <a href="<?php echo esc_url(add_query_arg('page', 'mvp-importer', admin_url('tools.php'))); ?>" class="va-btn va-btn--secondary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>
                Importar IMVDb
            </a>
            <a href="<?php echo esc_url(add_query_arg('page', 'vinspe-add-video', admin_url('admin.php'))); ?>" class="va-btn va-btn--primary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Adicionar manualmente
            </a>
        </div>
    </div>

    <!-- Filtros de status -->
    <div style="display:flex;align-items:center;gap:4px;margin-bottom:20px;flex-wrap:wrap;">
        <?php foreach ($statusLabels as $sVal => $sLabel) :
            $count  = $statusCounts[$sVal] ?? 0;
            $active = ($statusFilter === $sVal) || ($sVal === 'all' && $statusFilter === '');
            $url    = add_query_arg(['status' => $sVal !== 'all' ? $sVal : '', 's' => $search], $currentUrl);
        ?>
        <a href="<?php echo esc_url($url); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;text-decoration:none;transition:all 0.15s;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>">
            <?php echo esc_html($sLabel); ?>
            <span style="opacity:0.75;">(<?php echo esc_html(number_format($count)); ?>)</span>
        </a>
        <?php endforeach; ?>

        <!-- Search -->
        <form method="get" style="margin-left:auto;">
            <input type="hidden" name="page" value="vinspe-catalog">
            <?php if ($statusFilter) : ?><input type="hidden" name="status" value="<?php echo esc_attr($statusFilter); ?>"><?php endif; ?>
            <div style="display:flex;gap:0;">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Buscar vídeos, artistas…"
                    style="background:var(--va-surface2);border:1px solid var(--va-border2);border-right:0;border-radius:8px 0 0 8px;color:var(--va-text);font-size:13px;padding:6px 12px;min-width:220px;outline:none;">
                <button type="submit" style="background:var(--va-surface2);border:1px solid var(--va-border2);border-left:0;border-radius:0 8px 8px 0;color:var(--va-muted);padding:0 10px;cursor:pointer;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </button>
            </div>
        </form>
    </div>

    <div class="va-section">
        <?php if (empty($videos)) : ?>
        <div class="va-empty">
            <div class="va-empty__icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>
            </div>
            <p class="va-empty__title">Nenhum videoclipe encontrado</p>
            <p class="va-empty__sub">Tente outro filtro ou <a href="<?php echo esc_url(add_query_arg('page', 'mvp-importer', admin_url('tools.php'))); ?>" style="color:var(--va-red);">importe do IMVDb</a>.</p>
        </div>
        <?php else : ?>
        <div class="va-table-wrap">
            <table class="va-table">
                <thead>
                    <tr>
                        <th style="width:52px;"></th>
                        <th>Título / Artista</th>
                        <th>Ano</th>
                        <th style="text-align:center;">Nota</th>
                        <th style="text-align:center;">Avaliações</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($videos as $mv) :
                    $isHero    = ($heroMode === 'specific' && $heroId === (int)$mv->id);
                    $editNonce = wp_create_nonce('vinspe_video_action');
                    $publishUrl = add_query_arg(['action'=>'publish','id'=>$mv->id,'_wpnonce'=>$editNonce], $currentUrl);
                    $draftUrl   = add_query_arg(['action'=>'draft',  'id'=>$mv->id,'_wpnonce'=>$editNonce], $currentUrl);
                    $featUrl    = add_query_arg(['action'=>'set_featured','id'=>$mv->id,'_wpnonce'=>$editNonce], $currentUrl);
                    $previewUrl = home_url('/videoclipe/' . ($mv->slug ?? ''));
                ?>
                <tr>
                    <td style="padding:10px 12px;">
                        <?php if (!empty($mv->thumb_large) || !empty($mv->thumb_original)) : ?>
                        <img src="<?php echo esc_url($mv->thumb_large ?: $mv->thumb_original); ?>" alt="" class="va-table__thumb">
                        <?php else : ?>
                        <div class="va-thumb-fallback">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?php echo esc_url($previewUrl); ?>" target="_blank" class="va-table__title">
                            <?php echo esc_html($mv->title ?? '—'); ?>
                            <?php if ($isHero) : ?><span style="margin-left:6px;background:rgba(188,31,46,0.15);color:#ff6170;font-size:10px;font-weight:700;padding:2px 7px;border-radius:20px;letter-spacing:0.05em;">HERO</span><?php endif; ?>
                        </a>
                        <div class="va-table__meta"><?php echo esc_html($mv->artist_name ?? ''); ?></div>
                    </td>
                    <td class="muted" style="font-size:13px;"><?php echo esc_html($mv->release_year ?? '—'); ?></td>
                    <td style="text-align:center;">
                        <?php if ($mv->avg_rating && (float)$mv->avg_rating > 0) : ?>
                        <span style="font-weight:700;color:#f6b73c;"><?php echo esc_html(number_format((float)$mv->avg_rating, 1)); ?></span>
                        <?php else : ?>
                        <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;color:var(--va-muted);"><?php echo esc_html(number_format((int)($mv->rating_count ?? 0))); ?></td>
                    <td>
                        <?php
                        $badgeClass = $mv->status === 'published' ? 'va-badge--published' : ($mv->status === 'draft' ? 'va-badge--draft' : 'va-badge--pending');
                        $badgeLabel = $mv->status === 'published' ? 'Publicado' : ($mv->status === 'draft' ? 'Rascunho' : ucfirst($mv->status ?? ''));
                        ?>
                        <span class="va-badge <?php echo esc_attr($badgeClass); ?>"><?php echo esc_html($badgeLabel); ?></span>
                    </td>
                    <td>
                        <div class="va-table__actions">
                            <a href="<?php echo esc_url($previewUrl); ?>" target="_blank" class="va-btn va-btn--ghost va-btn--sm" title="Ver no site">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                            </a>
                            <?php if ($mv->status !== 'published') : ?>
                            <a href="<?php echo esc_url($publishUrl); ?>" class="va-btn va-btn--sm" style="background:rgba(34,197,94,0.12);color:#4ade80;border-color:rgba(34,197,94,0.2);">Publicar</a>
                            <?php else : ?>
                            <a href="<?php echo esc_url($draftUrl); ?>" class="va-btn va-btn--ghost va-btn--sm">Rascunho</a>
                            <?php endif; ?>
                            <?php if (!$isHero) : ?>
                            <a href="<?php echo esc_url($featUrl); ?>" class="va-btn va-btn--ghost va-btn--sm" title="Definir como hero">⭐</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Paginação -->
    <?php if ($pages > 1) : ?>
    <div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:24px;flex-wrap:wrap;">
        <?php for ($i = 1; $i <= $pages; $i++) :
            $pUrl = add_query_arg(['paged' => $i, 'status' => $statusFilter, 's' => $search], $currentUrl);
            $active = $i === $page;
        ?>
        <a href="<?php echo esc_url($pUrl); ?>" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;transition:all 0.15s;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

</div>

<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$entities    = $entities ?? [];
$total       = $total ?? 0;
$page        = $page ?? 1;
$pages       = $pages ?? 1;
$search      = $search ?? '';
$label       = $label ?? 'Entidades';
$singular    = $singular ?? 'Entidade';
$icon        = $icon ?? '';
$pageSlug    = $pageSlug ?? '';
$urlPrefix   = $urlPrefix ?? '/';
$videoCounts = $videoCounts ?? [];
$created     = $created ?? false;

$currentUrl = add_query_arg('page', $pageSlug, admin_url('admin.php'));
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><?php echo $icon; ?></svg>
            </div>
            <div>
                <h1 class="va-page-header__title"><?php echo esc_html($label); ?></h1>
                <p class="va-page-header__sub"><?php echo esc_html(number_format($total)); ?> <?php echo esc_html(mb_strtolower($total === 1 ? $singular : $label)); ?> no catálogo</p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <form method="get" style="display:flex;gap:0;">
                <input type="hidden" name="page" value="<?php echo esc_attr($pageSlug); ?>">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Buscar <?php echo esc_attr(mb_strtolower($label)); ?>…"
                    class="va-input" style="border-radius:8px 0 0 8px;border-right:0;min-width:200px;height:36px;font-size:13px;">
                <button type="submit" class="va-btn va-btn--secondary" style="border-radius:0 8px 8px 0;border-left:0;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </button>
            </form>
        </div>
    </div>

    <?php if ($created) : ?>
    <div class="va-notice va-notice--success">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        <?php echo esc_html($singular); ?> adicionado(a) com sucesso.
    </div>
    <?php endif; ?>

    <!-- ── Formulário de adição rápida ──────────────────────────────── -->
    <div class="va-section" style="margin-bottom:24px;">
        <div class="va-section__head">
            <h2 class="va-section__title">Adicionar <?php echo esc_html($singular); ?></h2>
        </div>
        <div class="va-section__body">
            <form method="post" action="<?php echo esc_url(add_query_arg(['page' => $pageSlug, 'action' => 'create'], admin_url('admin.php'))); ?>" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
                <?php wp_nonce_field('vinspe_entity_create'); ?>
                <div class="va-field" style="flex:1;min-width:240px;">
                    <label class="va-label va-label--required" for="entity_name">Nome</label>
                    <input type="text" id="entity_name" name="entity_name" class="va-input" placeholder="Nome do(a) <?php echo esc_attr(mb_strtolower($singular)); ?>" required>
                </div>
                <button type="submit" class="va-btn va-btn--primary" style="height:42px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Adicionar
                </button>
            </form>
        </div>
    </div>

    <!-- ── Lista ────────────────────────────────────────────────────── -->
    <div class="va-section">
        <?php if (empty($entities)) : ?>
        <div class="va-empty">
            <div class="va-empty__icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><?php echo $icon; ?></svg>
            </div>
            <p class="va-empty__title">Nenhum(a) <?php echo esc_html(mb_strtolower($singular)); ?> encontrado(a)</p>
            <p class="va-empty__sub">Use o formulário acima para adicionar.</p>
        </div>
        <?php else : ?>
        <div class="va-table-wrap">
            <table class="va-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th style="text-align:center;width:120px;">Videoclipes</th>
                        <th style="width:120px;">Slug</th>
                        <th style="width:100px;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($entities as $entity) :
                    $entityId   = (int) $entity->ID;
                    $name       = $entity->post_title ?? '—';
                    $slug       = $entity->post_name ?? '';
                    $count      = $videoCounts[$entityId] ?? 0;
                    $nonce      = wp_create_nonce('vinspe_entity_action');
                    $deleteUrl  = add_query_arg(['page' => $pageSlug, 'action' => 'delete', 'id' => $entityId, '_wpnonce' => $nonce], admin_url('admin.php'));
                    $frontUrl   = home_url($urlPrefix . $slug);
                ?>
                <tr>
                    <td>
                        <a href="<?php echo esc_url($frontUrl); ?>" target="_blank" class="va-table__title"><?php echo esc_html($name); ?></a>
                    </td>
                    <td style="text-align:center;">
                        <?php if ($count > 0) : ?>
                        <span style="font-weight:700;color:var(--va-text);"><?php echo esc_html(number_format($count)); ?></span>
                        <?php else : ?>
                        <span style="color:var(--va-muted);">0</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span style="font-size:11px;color:var(--va-muted);font-family:monospace;"><?php echo esc_html($slug); ?></span>
                    </td>
                    <td>
                        <div class="va-table__actions">
                            <a href="<?php echo esc_url($frontUrl); ?>" target="_blank" class="va-btn va-btn--ghost va-btn--sm" title="Ver no site">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                            </a>
                            <?php if ($count === 0) : ?>
                            <a href="<?php echo esc_url($deleteUrl); ?>" class="va-btn va-btn--danger va-btn--sm" onclick="return confirm('Excluir <?php echo esc_js(mb_strtolower($singular)); ?> &quot;<?php echo esc_js($name); ?>&quot;?');" title="Excluir">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
                            </a>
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
            $pUrl   = add_query_arg(['paged' => $i, 's' => $search], $currentUrl);
            $active = $i === $page;
        ?>
        <a href="<?php echo esc_url($pUrl); ?>" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

</div>

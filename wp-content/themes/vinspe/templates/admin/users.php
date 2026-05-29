<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);
wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$users        = $users ?? [];
$total        = $total ?? 0;
$page         = $page ?? 1;
$pages        = $pages ?? 1;
$search       = $search ?? '';
$roleFilter   = $roleFilter ?? '';
$roleCounts   = $roleCounts ?? [];
$reviewCounts = $reviewCounts ?? [];
$deleted      = $deleted ?? false;
$created      = $created ?? false;
$updated      = $updated ?? false;

$currentUrl  = add_query_arg('page', 'vinspe-users', admin_url('admin.php'));
$roleLabels  = ['all' => 'Todos', 'administrator' => 'Admin', 'editor' => 'Editor', 'author' => 'Autor', 'subscriber' => 'Assinante'];
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Usuários</h1>
                <p class="va-page-header__sub"><?php echo esc_html(number_format($total)); ?> usuário<?php echo $total !== 1 ? 's' : ''; ?> registrado<?php echo $total !== 1 ? 's' : ''; ?></p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <a href="<?php echo esc_url(add_query_arg(['page' => 'vinspe-users', 'action' => 'new'], admin_url('admin.php'))); ?>" class="va-btn va-btn--primary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Adicionar usuário
            </a>
        </div>
    </div>

    <?php if ($deleted) : ?><div class="va-notice va-notice--success"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Usuário excluído.</div><?php endif; ?>
    <?php if ($created) : ?><div class="va-notice va-notice--success"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Usuário criado com sucesso.</div><?php endif; ?>
    <?php if ($updated) : ?><div class="va-notice va-notice--success"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Usuário atualizado.</div><?php endif; ?>

    <!-- Filtros -->
    <div style="display:flex;align-items:center;gap:4px;margin-bottom:20px;flex-wrap:wrap;">
        <?php foreach ($roleLabels as $rVal => $rLabel) :
            $count  = $roleCounts[$rVal] ?? 0;
            $active = ($roleFilter === $rVal) || ($rVal === 'all' && $roleFilter === '');
            $url    = add_query_arg(['role' => $rVal !== 'all' ? $rVal : '', 's' => $search], $currentUrl);
        ?>
        <a href="<?php echo esc_url($url); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;text-decoration:none;transition:all 0.15s;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>">
            <?php echo esc_html($rLabel); ?>
            <span style="opacity:0.75;">(<?php echo esc_html(number_format($count)); ?>)</span>
        </a>
        <?php endforeach; ?>

        <form method="get" style="margin-left:auto;display:flex;gap:0;">
            <input type="hidden" name="page" value="vinspe-users">
            <?php if ($roleFilter) : ?><input type="hidden" name="role" value="<?php echo esc_attr($roleFilter); ?>"><?php endif; ?>
            <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Buscar por nome, email…" class="va-input" style="border-radius:8px 0 0 8px;border-right:0;min-width:220px;height:36px;font-size:13px;">
            <button type="submit" class="va-btn va-btn--secondary" style="border-radius:0 8px 8px 0;border-left:0;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            </button>
        </form>
    </div>

    <div class="va-section">
        <?php if (empty($users)) : ?>
        <div class="va-empty">
            <div class="va-empty__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
            <p class="va-empty__title">Nenhum usuário encontrado</p>
        </div>
        <?php else : ?>
        <div class="va-table-wrap">
            <table class="va-table">
                <thead>
                    <tr>
                        <th style="width:44px;"></th>
                        <th>Usuário</th>
                        <th>E-mail</th>
                        <th>Papel</th>
                        <th style="text-align:center;">Avaliações</th>
                        <th>Registro</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u) :
                    $uid       = (int) $u->ID;
                    $avatar    = (string) get_user_meta($uid, 'vinspe_avatar_url', true);
                    $initial   = mb_strtoupper(mb_substr($u->display_name ?: '?', 0, 1));
                    $reviews   = $reviewCounts[$uid] ?? 0;
                    $nonce     = wp_create_nonce('vinspe_user_action');
                    $editUrl   = add_query_arg(['page' => 'vinspe-users', 'action' => 'edit', 'user_id' => $uid], admin_url('admin.php'));
                    $deleteUrl = add_query_arg(['page' => 'vinspe-users', 'action' => 'delete', 'user_id' => $uid, '_wpnonce' => $nonce], admin_url('admin.php'));
                    $profileUrl = home_url('/perfil/' . $u->user_login);
                    $role      = !empty($u->roles) ? $u->roles[0] : 'subscriber';
                    $roleBadge = match($role) {
                        'administrator' => ['bg' => 'rgba(188,31,46,0.14)', 'color' => '#ff6170', 'label' => 'Admin'],
                        'editor'        => ['bg' => 'rgba(59,130,246,0.12)', 'color' => '#60a5fa', 'label' => 'Editor'],
                        'author'        => ['bg' => 'rgba(234,179,8,0.12)', 'color' => '#facc15', 'label' => 'Autor'],
                        default         => ['bg' => 'rgba(148,163,184,0.1)', 'color' => '#94a3b8', 'label' => 'Assinante'],
                    };
                ?>
                <tr>
                    <td style="padding:8px 12px;">
                        <?php if ($avatar !== '') : ?>
                        <img src="<?php echo esc_url($avatar); ?>" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;">
                        <?php else : ?>
                        <div style="width:34px;height:34px;border-radius:50%;background:var(--va-red-soft);border:1px solid rgba(188,31,46,0.2);display:grid;place-items:center;font-size:13px;font-weight:700;color:var(--va-red);"><?php echo esc_html($initial); ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?php echo esc_url($editUrl); ?>" class="va-table__title"><?php echo esc_html($u->display_name ?: $u->user_login); ?></a>
                        <div class="va-table__meta">@<?php echo esc_html($u->user_login); ?></div>
                    </td>
                    <td style="font-size:13px;color:var(--va-muted2);"><?php echo esc_html($u->user_email); ?></td>
                    <td>
                        <span style="display:inline-flex;align-items:center;padding:3px 9px;border-radius:20px;font-size:11px;font-weight:700;background:<?php echo esc_attr($roleBadge['bg']); ?>;color:<?php echo esc_attr($roleBadge['color']); ?>;">
                            <?php echo esc_html($roleBadge['label']); ?>
                        </span>
                    </td>
                    <td style="text-align:center;color:var(--va-muted);"><?php echo esc_html(number_format($reviews)); ?></td>
                    <td style="font-size:12px;color:var(--va-muted);white-space:nowrap;"><?php echo esc_html($u->user_registered ? wp_date('d/m/Y', strtotime($u->user_registered)) : '—'); ?></td>
                    <td>
                        <div class="va-table__actions">
                            <a href="<?php echo esc_url($editUrl); ?>" class="va-btn va-btn--ghost va-btn--sm" title="Editar">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </a>
                            <a href="<?php echo esc_url($profileUrl); ?>" target="_blank" class="va-btn va-btn--ghost va-btn--sm" title="Ver perfil">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                            </a>
                            <?php if ($uid !== get_current_user_id()) : ?>
                            <a href="<?php echo esc_url($deleteUrl); ?>" class="va-btn va-btn--danger va-btn--sm" onclick="return confirm('Excluir o usuário @<?php echo esc_js($u->user_login); ?>? Esta ação é irreversível.');" title="Excluir">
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

    <?php if ($pages > 1) : ?>
    <div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:24px;">
        <?php for ($i = 1; $i <= $pages; $i++) :
            $pUrl = add_query_arg(['paged' => $i, 'role' => $roleFilter, 's' => $search], $currentUrl);
            $active = $i === $page;
        ?>
        <a href="<?php echo esc_url($pUrl); ?>" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

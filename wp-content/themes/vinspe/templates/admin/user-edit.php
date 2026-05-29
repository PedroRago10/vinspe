<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);
wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$editUser    = $editUser ?? null;
$reviewCount = $reviewCount ?? 0;
$listCount   = $listCount ?? 0;
$avatarUrl   = $avatarUrl ?? '';

if (!$editUser) wp_die('Usuário não encontrado', 404);

$uid         = (int) $editUser->ID;
$displayName = $editUser->display_name ?? '';
$email       = $editUser->user_email ?? '';
$login       = $editUser->user_login ?? '';
$role        = !empty($editUser->roles) ? $editUser->roles[0] : 'subscriber';
$registered  = $editUser->user_registered ?? '';
$initial     = mb_strtoupper(mb_substr($displayName ?: '?', 0, 1));
$isOwnUser   = $uid === get_current_user_id();

$listUrl = add_query_arg('page', 'vinspe-users', admin_url('admin.php'));
$saveUrl = add_query_arg(['page' => 'vinspe-users', 'action' => 'save_edit', 'user_id' => $uid], admin_url('admin.php'));
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <?php if ($avatarUrl !== '') : ?>
                <img src="<?php echo esc_url($avatarUrl); ?>" alt="" style="width:42px;height:42px;border-radius:10px;object-fit:cover;">
                <?php else : ?>
                <span style="font-size:18px;font-weight:700;color:var(--va-red);"><?php echo esc_html($initial); ?></span>
                <?php endif; ?>
            </div>
            <div>
                <h1 class="va-page-header__title"><?php echo esc_html($displayName ?: $login); ?></h1>
                <p class="va-page-header__sub">@<?php echo esc_html($login); ?> · Registrado em <?php echo esc_html($registered ? wp_date('d/m/Y', strtotime($registered)) : '—'); ?></p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <a href="<?php echo esc_url(home_url('/perfil/' . $login)); ?>" target="_blank" class="va-btn va-btn--secondary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                Ver perfil público
            </a>
            <a href="<?php echo esc_url($listUrl); ?>" class="va-btn va-btn--ghost">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                Voltar
            </a>
        </div>
    </div>

    <!-- Stats rápidos -->
    <div class="va-stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:28px;">
        <div class="va-stat-card">
            <div class="va-stat-card__value"><?php echo esc_html(number_format($reviewCount)); ?></div>
            <div class="va-stat-card__label">Avaliações</div>
        </div>
        <div class="va-stat-card">
            <div class="va-stat-card__value"><?php echo esc_html(number_format($listCount)); ?></div>
            <div class="va-stat-card__label">Listas</div>
        </div>
        <div class="va-stat-card">
            <div class="va-stat-card__value" style="font-size:16px;text-transform:capitalize;"><?php echo esc_html($role); ?></div>
            <div class="va-stat-card__label">Papel</div>
        </div>
    </div>

    <!-- Form de edição -->
    <form method="post" action="<?php echo esc_url($saveUrl); ?>">
        <?php wp_nonce_field('vinspe_user_edit'); ?>

        <div class="va-layout-2col">
            <div>
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Dados do usuário</h2>
                    </div>
                    <div class="va-section__body">
                        <div class="va-form-grid" style="gap:16px;">
                            <div class="va-field">
                                <label class="va-label" for="display_name">Nome de exibição</label>
                                <input type="text" id="display_name" name="display_name" class="va-input" value="<?php echo esc_attr($displayName); ?>">
                            </div>
                            <div class="va-field">
                                <label class="va-label" for="user_email">E-mail</label>
                                <input type="email" id="user_email" name="user_email" class="va-input" value="<?php echo esc_attr($email); ?>">
                            </div>
                            <div class="va-field">
                                <label class="va-label" for="role">Papel</label>
                                <select id="role" name="role" class="va-select" <?php echo $isOwnUser ? 'disabled' : ''; ?>>
                                    <option value="subscriber" <?php selected($role, 'subscriber'); ?>>Assinante</option>
                                    <option value="author" <?php selected($role, 'author'); ?>>Autor</option>
                                    <option value="editor" <?php selected($role, 'editor'); ?>>Editor</option>
                                    <option value="administrator" <?php selected($role, 'administrator'); ?>>Administrador</option>
                                </select>
                                <?php if ($isOwnUser) : ?><span class="va-hint">Não é possível alterar seu próprio papel.</span><?php endif; ?>
                            </div>
                            <div class="va-field">
                                <label class="va-label" for="new_password">Nova senha</label>
                                <input type="password" id="new_password" name="new_password" class="va-input" placeholder="Deixe vazio para manter a atual" autocomplete="new-password">
                                <span class="va-hint">Preencha apenas se quiser redefinir a senha.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="va-form-actions">
                    <button type="submit" class="va-btn va-btn--primary va-btn--lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                        Salvar alterações
                    </button>
                    <a href="<?php echo esc_url($listUrl); ?>" class="va-btn va-btn--ghost">Cancelar</a>
                </div>
            </div>

            <!-- Sidebar -->
            <div>
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Informações</h2>
                    </div>
                    <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px;font-size:13px;">
                        <div style="display:flex;justify-content:space-between;"><span style="color:var(--va-muted);">Username</span><span style="color:var(--va-text);font-weight:600;">@<?php echo esc_html($login); ?></span></div>
                        <div style="display:flex;justify-content:space-between;"><span style="color:var(--va-muted);">ID</span><span style="color:var(--va-text);font-weight:600;">#<?php echo esc_html((string)$uid); ?></span></div>
                        <div style="display:flex;justify-content:space-between;"><span style="color:var(--va-muted);">Registrado</span><span style="color:var(--va-text);"><?php echo esc_html($registered ? wp_date('d/m/Y H:i', strtotime($registered)) : '—'); ?></span></div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

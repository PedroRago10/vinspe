<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);
wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$listUrl = add_query_arg('page', 'vinspe-users', admin_url('admin.php'));
$saveUrl = add_query_arg(['page' => 'vinspe-users', 'action' => 'create'], admin_url('admin.php'));
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Adicionar Usuário</h1>
                <p class="va-page-header__sub">Crie uma nova conta de usuário na plataforma</p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <a href="<?php echo esc_url($listUrl); ?>" class="va-btn va-btn--ghost">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                Voltar
            </a>
        </div>
    </div>

    <form method="post" action="<?php echo esc_url($saveUrl); ?>">
        <?php wp_nonce_field('vinspe_user_create'); ?>

        <div class="va-layout-2col">
            <div>
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Dados do novo usuário</h2>
                    </div>
                    <div class="va-section__body">
                        <div class="va-form-grid" style="gap:16px;">
                            <div class="va-field">
                                <label class="va-label va-label--required" for="display_name">Nome de exibição</label>
                                <input type="text" id="display_name" name="display_name" class="va-input" placeholder="Como o usuário será chamado" required>
                            </div>
                            <div class="va-field">
                                <label class="va-label va-label--required" for="user_email">E-mail</label>
                                <input type="email" id="user_email" name="user_email" class="va-input" placeholder="email@exemplo.com" required>
                            </div>
                            <div class="va-field">
                                <label class="va-label" for="password">Senha</label>
                                <input type="password" id="password" name="password" class="va-input" placeholder="Deixe vazio para gerar automaticamente" autocomplete="new-password">
                                <span class="va-hint">Se vazio, uma senha aleatória será gerada.</span>
                            </div>
                            <div class="va-field">
                                <label class="va-label" for="role">Papel</label>
                                <select id="role" name="role" class="va-select">
                                    <option value="subscriber" selected>Assinante</option>
                                    <option value="author">Autor</option>
                                    <option value="editor">Editor</option>
                                    <option value="administrator">Administrador</option>
                                </select>
                                <span class="va-hint">Assinante = usuário comum que avalia e cria listas.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="va-form-actions">
                    <button type="submit" class="va-btn va-btn--primary va-btn--lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                        Criar usuário
                    </button>
                    <a href="<?php echo esc_url($listUrl); ?>" class="va-btn va-btn--ghost">Cancelar</a>
                </div>
            </div>

            <!-- Sidebar -->
            <div>
                <div class="va-section">
                    <div class="va-section__head">
                        <h2 class="va-section__title">Sobre os papéis</h2>
                    </div>
                    <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px;font-size:13px;color:var(--va-muted2);line-height:1.6;">
                        <div><strong style="color:var(--va-text);">Assinante</strong> — Pode avaliar, criar listas, seguir pessoas e contribuir com conteúdo.</div>
                        <div><strong style="color:var(--va-text);">Autor</strong> — Pode publicar conteúdo diretamente sem moderação.</div>
                        <div><strong style="color:var(--va-text);">Editor</strong> — Pode moderar contribuições e editar conteúdo de outros.</div>
                        <div><strong style="color:var(--va-text);">Administrador</strong> — Acesso total ao painel de administração.</div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

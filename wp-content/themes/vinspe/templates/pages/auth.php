<?php declare(strict_types=1);
/**
 * Template de autenticação — Login / Cadastro / Recuperar senha
 */
$isEn = vinspe_lang() === 'en';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> data-theme="dark" lang="<?php echo $isEn ? 'en' : 'pt-BR'; ?>">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo esc_html($pageTitle); ?> — <?php bloginfo('name'); ?></title>
    <?php wp_head(); ?>
</head>
<body class="auth-page">

<div class="auth-layout">

    <!-- ══ PAINEL VISUAL (esquerda) ══ -->
    <aside class="auth-visual" aria-hidden="true">
        <div class="auth-visual__bg"></div>
        <div class="auth-visual__content">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="auth-visual__logo">
                <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="Vinspe" width="120" height="auto">
            </a>
            <div class="auth-visual__copy">
                <h1 class="auth-visual__title"><?php echo $isEn ? 'Music videos reviewed as <em>miniature cinema.</em>' : 'Videoclipes avaliados como <em>cinema em miniatura.</em>'; ?></h1>
                <p class="auth-visual__lead"><?php echo $isEn ? 'Discover, rate and organize clips by direction, photography, editing, music and cultural impact.' : 'Descubra, avalie e organize clipes por direção, fotografia, edição, música e impacto cultural.'; ?></p>
            </div>
            <ul class="auth-visual__features" aria-label="<?php echo $isEn ? 'Vinspe features' : 'Recursos do Vinspe'; ?>">
                <li><span class="auth-visual__feature-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg></span>
                    <span><?php echo $isEn ? 'Rate direction, photography, editing and more' : 'Avalie direção, fotografia, edição e mais'; ?></span></li>
                <li><span class="auth-visual__feature-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg></span>
                    <span><?php echo $isEn ? 'Create curated lists of your favorite clips' : 'Crie curadoria com suas listas favoritas'; ?></span></li>
                <li><span class="auth-visual__feature-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></span>
                    <span><?php echo $isEn ? 'Follow critics and discover new clips' : 'Siga críticos e descubra novos clipes'; ?></span></li>
                <li><span class="auth-visual__feature-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></span>
                    <span><?php echo $isEn ? 'Contribute to the largest music video catalog' : 'Contribua com o maior catálogo em português'; ?></span></li>
            </ul>
        </div>
    </aside>

    <!-- ══ PAINEL DO FORM (direita) ══ -->
    <main class="auth-form-panel" id="main-content">
        <div class="auth-form-wrap">

            <!-- Logo mobile (só aparece em telas pequenas) -->
            <a href="<?php echo esc_url(home_url('/')); ?>" class="auth-logo-mobile">
                <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="Vinspe" width="100" height="auto">
            </a>

            <!-- ── Tabs de navegação entre modos ── -->
            <div class="auth-tabs" role="tablist" aria-label="Modo de acesso">
                <a class="auth-tab <?php echo $authMode === 'login'    ? 'is-active' : ''; ?>" href="<?php echo esc_url(vinspe_url('/entrar')); ?>" role="tab" aria-selected="<?php echo $authMode === 'login' ? 'true' : 'false'; ?>"><?php echo $isEn ? 'Sign In' : 'Entrar'; ?></a>
                <a class="auth-tab <?php echo $authMode === 'register' ? 'is-active' : ''; ?>" href="<?php echo esc_url(vinspe_url('/criar-conta')); ?>" role="tab" aria-selected="<?php echo $authMode === 'register' ? 'true' : 'false'; ?>"><?php echo $isEn ? 'Create account' : 'Criar conta'; ?></a>
            </div>

            <!-- ══ FORM: LOGIN ══ -->
            <?php if ($authMode === 'login') : ?>
            <div class="auth-form-header">
                <h2 class="auth-form-title"><?php echo $isEn ? 'Welcome back' : 'Bem-vindo de volta'; ?></h2>
                <p class="auth-form-subtitle"><?php echo $isEn ? 'Sign in to your account to continue.' : 'Entre na sua conta para continuar avaliando.'; ?></p>
            </div>

            <?php if ($success) : ?>
            <div class="auth-alert auth-alert--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span><?php echo wp_kses($success, ['strong' => [], 'a' => ['href' => []]]); ?></span>
            </div>
            <?php endif; ?>

            <?php if ($error) : ?><div class="auth-alert auth-alert--error" role="alert"><?php echo wp_kses($error, ['a' => ['href' => []]]); ?></div><?php endif; ?>

            <form class="auth-form" method="post" novalidate>
                <?php wp_nonce_field('vinspe_login'); ?>
                <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirectTo); ?>">

                <div class="auth-field <?php echo isset($fieldErrors['username']) ? 'has-error' : ''; ?>">
                    <label for="auth-username"><?php echo $isEn ? 'Email or username' : 'E-mail ou usuário'; ?></label>
                    <input type="text" id="auth-username" name="username" autocomplete="username" autofocus value="<?php echo esc_attr((string)($_POST['username'] ?? '')); ?>" placeholder="<?php echo $isEn ? 'your@email.com' : 'seu@email.com'; ?>">
                    <?php if (isset($fieldErrors['username'])) : ?><span class="auth-field__error"><?php echo esc_html($fieldErrors['username']); ?></span><?php endif; ?>
                </div>
                <div class="auth-field <?php echo isset($fieldErrors['password']) ? 'has-error' : ''; ?>">
                    <div class="auth-field__label-row">
                        <label for="auth-password"><?php echo $isEn ? 'Password' : 'Senha'; ?></label>
                        <a href="<?php echo esc_url(vinspe_url('/recuperar-senha')); ?>" class="auth-field__link" tabindex="-1"><?php echo $isEn ? 'Forgot password?' : 'Esqueceu a senha?'; ?></a>
                    </div>
                    <div class="auth-field__input-wrap">
                        <input type="password" id="auth-password" name="password" autocomplete="current-password" placeholder="••••••••">
                        <button type="button" class="auth-field__toggle-pwd" data-pwd-toggle="auth-password" aria-label="<?php echo $isEn ? 'Show password' : 'Mostrar senha'; ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <?php if (isset($fieldErrors['password'])) : ?><span class="auth-field__error"><?php echo esc_html($fieldErrors['password']); ?></span><?php endif; ?>
                </div>
                <div class="auth-field auth-field--checkbox">
                    <label class="auth-checkbox">
                        <input type="checkbox" name="remember" value="1">
                        <span class="auth-checkbox__box"></span>
                        <span><?php echo $isEn ? 'Remember me' : 'Lembrar de mim'; ?></span>
                    </label>
                </div>
                <button type="submit" class="auth-submit"><?php echo $isEn ? 'Sign in' : 'Entrar na conta'; ?></button>
            </form>

            <?php if ($registrationEnabled) : ?>
            <p class="auth-switch"><?php echo $isEn ? "Don't have an account?" : 'Não tem conta?'; ?> <a href="<?php echo esc_url(vinspe_url('/criar-conta')); ?>"><?php echo $isEn ? 'Create account' : 'Criar conta grátis'; ?></a></p>
            <?php endif; ?>

            <!-- ══ FORM: REGISTRO ══ -->
            <?php elseif ($authMode === 'register') : ?>
            <div class="auth-form-header">
                <h2 class="auth-form-title"><?php echo $isEn ? 'Create your account' : 'Crie sua conta'; ?></h2>
                <p class="auth-form-subtitle"><?php echo $isEn ? 'Join the music video critics community.' : 'Junte-se à comunidade de críticos de videoclipes.'; ?></p>
            </div>
            <?php if (!$registrationEnabled) : ?>
            <div class="auth-alert auth-alert--error" role="alert"><?php echo $isEn ? 'Registration is temporarily disabled.' : 'O registro está temporariamente desabilitado.'; ?></div>
            <?php else : ?>

            <?php if ($error) : ?><div class="auth-alert auth-alert--error" role="alert"><?php echo esc_html($error); ?></div><?php endif; ?>

            <?php if ($success) : ?>
            <div class="auth-alert auth-alert--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span><?php echo wp_kses($success, ['strong' => [], 'a' => ['href' => []]]); ?></span>
            </div>
            <a href="<?php echo esc_url(vinspe_url('/entrar')); ?>" class="auth-submit auth-submit--outline"><?php echo $isEn ? 'Go to sign in' : 'Ir para o login'; ?></a>
            <?php else : ?>

            <form class="auth-form" method="post" novalidate>
                <?php wp_nonce_field('vinspe_register'); ?>

                <div class="auth-field <?php echo isset($fieldErrors['display_name']) ? 'has-error' : ''; ?>">
                    <label for="auth-name">Seu nome</label>
                    <input type="text" id="auth-name" name="display_name" autocomplete="name" autofocus
                           value="<?php echo esc_attr((string)($_POST['display_name'] ?? '')); ?>"
                           placeholder="Como quer ser chamado?">
                    <?php if (isset($fieldErrors['display_name'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['display_name']); ?></span>
                    <?php endif; ?>
                </div>

                <div class="auth-field <?php echo isset($fieldErrors['email']) ? 'has-error' : ''; ?>">
                    <label for="auth-email">E-mail</label>
                    <input type="email" id="auth-email" name="email" autocomplete="email"
                           value="<?php echo esc_attr((string)($_POST['email'] ?? '')); ?>"
                           placeholder="seu@email.com">
                    <?php if (isset($fieldErrors['email'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['email']); ?></span>
                    <?php endif; ?>
                </div>

                <div class="auth-field <?php echo isset($fieldErrors['password']) ? 'has-error' : ''; ?>">
                    <label for="auth-reg-password">Senha</label>
                    <div class="auth-field__input-wrap">
                        <input type="password" id="auth-reg-password" name="password" autocomplete="new-password" placeholder="Mínimo 8 caracteres" data-auth-password>
                        <button type="button" class="auth-field__toggle-pwd" data-pwd-toggle="auth-reg-password" aria-label="Mostrar senha">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <?php if (isset($fieldErrors['password'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['password']); ?></span>
                    <?php endif; ?>
                    <!-- Strength bar -->
                    <div class="auth-pwd-strength" id="reg-pwd-strength" hidden>
                        <div class="auth-pwd-strength__bar"><span id="reg-pwd-bar"></span></div>
                        <span id="reg-pwd-label"></span>
                    </div>
                </div>

                <div class="auth-field <?php echo isset($fieldErrors['confirm_password']) ? 'has-error' : ''; ?>">
                    <label for="auth-confirm">Confirmar senha</label>
                    <div class="auth-field__input-wrap">
                        <input type="password" id="auth-confirm" name="confirm_password" autocomplete="new-password" placeholder="Repita a senha">
                        <button type="button" class="auth-field__toggle-pwd" data-pwd-toggle="auth-confirm" aria-label="Mostrar senha">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <?php if (isset($fieldErrors['confirm_password'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['confirm_password']); ?></span>
                    <?php endif; ?>
                </div>

                <p class="auth-terms">Ao criar uma conta, você concorda com nossos <a href="#">Termos de uso</a> e <a href="#">Política de privacidade</a>.</p>

                <button type="submit" class="auth-submit"><?php echo $isEn ? 'Create account' : 'Criar conta grátis'; ?></button>
            </form>
            <?php endif; ?> <?php /* end if !$success */ ?>
            <?php endif; ?>
            <p class="auth-switch"><?php echo $isEn ? 'Already have an account?' : 'Já tem conta?'; ?> <a href="<?php echo esc_url(vinspe_url('/entrar')); ?>"><?php echo $isEn ? 'Sign in' : 'Entrar'; ?></a></p>

            <!-- ══ FORM: RECUPERAR SENHA ══ -->
            <?php elseif ($authMode === 'recover') : ?>
            <div class="auth-form-header">
                <h2 class="auth-form-title"><?php echo $isEn ? 'Forgot your password?' : 'Esqueceu a senha?'; ?></h2>
                <p class="auth-form-subtitle"><?php echo $isEn ? 'Enter your email and we\'ll send a reset link.' : 'Digite seu e-mail e enviaremos um link para redefinir.'; ?></p>
            </div>
            <?php if ($success) : ?>
            <div class="auth-alert auth-alert--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span><?php echo wp_kses($success, ['strong' => []]); ?></span>
            </div>
            <a href="<?php echo esc_url(vinspe_url('/entrar')); ?>" class="auth-submit auth-submit--outline"><?php echo $isEn ? '← Back to sign in' : 'Voltar para o login'; ?></a>
            <?php else : ?>

            <?php if ($error) : ?><div class="auth-alert auth-alert--error" role="alert"><?php echo esc_html($error); ?></div><?php endif; ?>

            <form class="auth-form" method="post" novalidate>
                <?php wp_nonce_field('vinspe_recover'); ?>

                <div class="auth-field <?php echo isset($fieldErrors['email']) ? 'has-error' : ''; ?>">
                    <label for="recover-email">E-mail da conta</label>
                    <input type="email" id="recover-email" name="email" autocomplete="email" autofocus
                           value="<?php echo esc_attr((string)($_POST['email'] ?? '')); ?>"
                           placeholder="seu@email.com">
                    <?php if (isset($fieldErrors['email'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['email']); ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" class="auth-submit"><?php echo $isEn ? 'Send recovery email' : 'Enviar link de recuperação'; ?></button>
            </form>
            <p class="auth-switch"><a href="<?php echo esc_url(vinspe_url('/entrar')); ?>"><?php echo $isEn ? '← Back to sign in' : '← Voltar para o login'; ?></a></p>
            <?php endif; ?>

            <!-- ══ FORM: REDEFINIR SENHA ══ -->
            <?php elseif ($authMode === 'reset') : ?>
            <div class="auth-form-header">
                <h2 class="auth-form-title"><?php echo $isEn ? 'Reset password' : 'Redefinir senha'; ?></h2>
                <p class="auth-form-subtitle"><?php echo $isEn ? 'Choose a new password for your account.' : 'Escolha uma nova senha para sua conta.'; ?></p>
            </div>
            <?php if ($success) : ?>
            <div class="auth-alert auth-alert--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span><?php echo wp_kses($success, ['a' => ['href' => []]]); ?></span>
            </div>
            <?php elseif ($error && empty($resetKey)) : ?>
            <div class="auth-alert auth-alert--error" role="alert">
                <?php echo $isEn ? 'Invalid or expired link.' : 'Link inválido ou expirado.'; ?> <a href="<?php echo esc_url(vinspe_url('/recuperar-senha')); ?>"><?php echo $isEn ? 'Request a new one' : 'Solicitar um novo'; ?></a>.
            </div>
            <?php else : ?>

            <?php if ($error) : ?><div class="auth-alert auth-alert--error" role="alert"><?php echo wp_kses($error, ['a' => ['href' => []]]); ?></div><?php endif; ?>

            <form class="auth-form" method="post" novalidate>
                <?php wp_nonce_field('vinspe_reset'); ?>
                <input type="hidden" name="reset_key"   value="<?php echo esc_attr($resetKey); ?>">
                <input type="hidden" name="reset_login" value="<?php echo esc_attr($resetLogin); ?>">

                <div class="auth-field <?php echo isset($fieldErrors['password']) ? 'has-error' : ''; ?>">
                    <label for="reset-password">Nova senha</label>
                    <div class="auth-field__input-wrap">
                        <input type="password" id="reset-password" name="password" autocomplete="new-password" autofocus placeholder="Mínimo 8 caracteres" data-auth-password>
                        <button type="button" class="auth-field__toggle-pwd" data-pwd-toggle="reset-password" aria-label="Mostrar senha">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <?php if (isset($fieldErrors['password'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['password']); ?></span>
                    <?php endif; ?>
                    <div class="auth-pwd-strength" id="reg-pwd-strength" hidden>
                        <div class="auth-pwd-strength__bar"><span id="reg-pwd-bar"></span></div>
                        <span id="reg-pwd-label"></span>
                    </div>
                </div>

                <div class="auth-field <?php echo isset($fieldErrors['confirm_password']) ? 'has-error' : ''; ?>">
                    <label for="reset-confirm">Confirmar nova senha</label>
                    <div class="auth-field__input-wrap">
                        <input type="password" id="reset-confirm" name="confirm_password" autocomplete="new-password" placeholder="Repita a senha">
                        <button type="button" class="auth-field__toggle-pwd" data-pwd-toggle="reset-confirm" aria-label="Mostrar senha">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <?php if (isset($fieldErrors['confirm_password'])) : ?>
                    <span class="auth-field__error"><?php echo esc_html($fieldErrors['confirm_password']); ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" class="auth-submit"><?php echo $isEn ? 'Save new password' : 'Salvar nova senha'; ?></button>
            </form>
            <?php endif; ?>

            <?php endif; ?>

        </div><!-- /.auth-form-wrap -->
    </main>

</div><!-- /.auth-layout -->

<script>
// Password strength meter (auth page specific — não depende do main.js)
var pwdInput = document.querySelector('[data-auth-password]');
if (pwdInput) {
    pwdInput.addEventListener('input', function() {
        var val = this.value;
        var bar = document.getElementById('reg-pwd-bar');
        var label = document.getElementById('reg-pwd-label');
        var container = document.getElementById('reg-pwd-strength');
        if (!bar || !label || !container) return;
        if (!val) { container.hidden = true; return; }
        container.hidden = false;
        var score = 0;
        if (val.length >= 8)  score++;
        if (val.length >= 12) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/\d/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;
        var levels = [
            { w: '20%', c: '#ef4444', t: 'Muito fraca' },
            { w: '40%', c: '#ef4444', t: 'Fraca' },
            { w: '60%', c: '#f97316', t: 'Razoável' },
            { w: '80%', c: '#eab308', t: 'Boa' },
            { w: '100%', c: '#22c55e', t: 'Forte' }
        ];
        var level = levels[Math.min(score, 4)];
        bar.style.width = level.w;
        bar.style.background = level.c;
        label.textContent = level.t;
        label.style.color = level.c;
    });
}
</script>

<?php wp_footer(); ?>
</body>
</html>

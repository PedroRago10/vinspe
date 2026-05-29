<?php
declare(strict_types=1);

/**
 * Auth route handler: /entrar, /criar-conta, /recuperar-senha
 */

$authMode    = (string) get_query_var('vinspe_auth', 'login');
$redirectTo  = sanitize_url((string) ($_GET['redirect_to'] ?? home_url('/')));
$error       = '';
$success     = '';
$fieldErrors = [];

// ── Processar POST ────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nonce = (string) ($_POST['_wpnonce'] ?? '');

    // ── LOGIN ──────────────────────────────────────────────────────────────────
    if ($authMode === 'login' && wp_verify_nonce($nonce, 'vinspe_login')) {
        $username = sanitize_user((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $remember = !empty($_POST['remember']);

        if (empty($username)) $fieldErrors['username'] = 'Informe o e-mail ou usuário.';
        if (empty($password)) $fieldErrors['password'] = 'Informe a senha.';

        if (empty($fieldErrors)) {
            $creds  = ['user_login' => $username, 'user_password' => $password, 'remember' => $remember];
            $result = wp_signon($creds, is_ssl());

            if (is_wp_error($result)) {
                $code = $result->get_error_code();
                if (in_array($code, ['invalid_username', 'invalid_email', 'incorrect_password'], true)) {
                    $error = 'E-mail/usuário ou senha incorretos.';
                } else {
                    $error = $result->get_error_message();
                }
            } else {
                wp_redirect($redirectTo ?: home_url('/'));
                exit;
            }
        }
    }

    // ── REGISTRO ───────────────────────────────────────────────────────────────
    elseif ($authMode === 'register' && wp_verify_nonce($nonce, 'vinspe_register')) {
        // Verificar se registro está habilitado
        if (!get_option('users_can_register')) {
            $error = 'O registro de novos usuários está desabilitado.';
        } else {
            $displayName = sanitize_text_field((string) ($_POST['display_name'] ?? ''));
            $email       = sanitize_email((string) ($_POST['email'] ?? ''));
            $password    = (string) ($_POST['password'] ?? '');
            $confirm     = (string) ($_POST['confirm_password'] ?? '');

            if (empty($displayName))  $fieldErrors['display_name']     = 'Informe seu nome.';
            if (empty($email))        $fieldErrors['email']             = 'Informe o e-mail.';
            elseif (!is_email($email)) $fieldErrors['email']            = 'E-mail inválido.';
            if (strlen($password) < 8) $fieldErrors['password']        = 'Mínimo de 8 caracteres.';
            if ($password !== $confirm) $fieldErrors['confirm_password'] = 'As senhas não coincidem.';

            if (empty($fieldErrors)) {
                // Checar se e-mail já existe
                if (email_exists($email)) {
                    $fieldErrors['email'] = 'Este e-mail já está em uso.';
                } else {
                    $username = sanitize_user(strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $displayName)));
                    // Garantir username único
                    $baseUsername = $username;
                    $i = 1;
                    while (username_exists($username)) {
                        $username = $baseUsername . $i++;
                    }

                    $userId = wp_create_user($username, $password, $email);

                    if (is_wp_error($userId)) {
                        $error = $userId->get_error_message();
                    } else {
                        wp_update_user(['ID' => $userId, 'display_name' => $displayName]);
                        // Auto-login após registro
                        wp_set_auth_cookie($userId, false);
                        wp_redirect(home_url('/perfil/' . $username . '?welcome=1'));
                        exit;
                    }
                }
            }
        }
    }

    // ── RECUPERAR SENHA ────────────────────────────────────────────────────────
    elseif ($authMode === 'recover' && wp_verify_nonce($nonce, 'vinspe_recover')) {
        $email = sanitize_email((string) ($_POST['email'] ?? ''));

        if (empty($email)) {
            $fieldErrors['email'] = 'Informe o e-mail.';
        } elseif (!is_email($email)) {
            $fieldErrors['email'] = 'E-mail inválido.';
        } else {
            $result = retrieve_password($email);
            if (is_wp_error($result)) {
                $error = $result->get_error_message();
            } else {
                $success = 'Enviamos um link de recuperação para <strong>' . esc_html($email) . '</strong>. Verifique sua caixa de entrada.';
            }
        }
    }

    // ── REDEFINIR SENHA (link do email) ────────────────────────────────────────
    elseif ($authMode === 'reset' && wp_verify_nonce($nonce, 'vinspe_reset')) {
        $key      = sanitize_text_field((string) ($_POST['reset_key']   ?? ''));
        $login    = sanitize_text_field((string) ($_POST['reset_login'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($password) < 8) {
            $fieldErrors['password'] = 'Mínimo de 8 caracteres.';
        } elseif ($password !== $confirm) {
            $fieldErrors['confirm_password'] = 'As senhas não coincidem.';
        } else {
            // Valida o key
            $user = check_password_reset_key($key, $login);
            if (is_wp_error($user)) {
                $error = 'O link de recuperação é inválido ou expirou. <a href="' . esc_url(home_url('/recuperar-senha')) . '">Solicitar um novo</a>.';
            } else {
                // Redefine a senha
                reset_password($user, $password);
                $success = 'Senha redefinida com sucesso! Você já pode <a href="' . esc_url(home_url('/entrar')) . '">entrar na sua conta</a>.';
            }
        }
    }
}

// ── Dados para o template ─────────────────────────────────────────────────────

$pageTitle = match($authMode) {
    'register' => 'Criar conta',
    'recover'  => 'Recuperar senha',
    'reset'    => 'Redefinir senha',
    default    => 'Entrar',
};

$registrationEnabled = (bool) get_option('users_can_register');
// Para o modo reset, pegar key e login da URL
$resetKey   = sanitize_text_field((string) ($_GET['key']   ?? ''));
$resetLogin = sanitize_text_field((string) ($_GET['login'] ?? ''));

include get_template_directory() . '/templates/pages/auth.php';

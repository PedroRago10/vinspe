<?php
declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Social\Services\UserProfileService;

/**
 * REST controller for user profile endpoints.
 *
 * Routes:
 *   GET  /mvp/v1/users/{id}/profile  — public
 *   POST /mvp/v1/users/{id}/profile  — update profile (auth, own user)
 *   POST /mvp/v1/users/{id}/avatar   — upload avatar image
 *   POST /mvp/v1/users/{id}/banner   — upload banner image
 */
final class UserProfileRestController
{
    private const NAMESPACE = 'mvp/v1';

    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    public function registerRoutes(): void
    {
        // GET profile
        register_rest_route(self::NAMESPACE, '/users/(?P<id>\d+)/profile', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getProfile'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'required'          => true,
                    'validate_callback' => static fn ($v) => is_numeric($v) && (int) $v > 0,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        // POST profile (update)
        register_rest_route(self::NAMESPACE, '/users/(?P<id>\d+)/profile', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'updateProfile'],
            'permission_callback' => [$this, 'canEditProfile'],
            'args'                => [
                'id'               => ['required' => true, 'sanitize_callback' => 'absint'],
                'display_name'     => ['sanitize_callback' => 'sanitize_text_field'],
                'bio'              => ['sanitize_callback' => 'sanitize_textarea_field'],
                'social_instagram' => ['sanitize_callback' => 'sanitize_text_field'],
                'social_youtube'   => ['sanitize_callback' => 'esc_url_raw'],
                'social_twitter'   => ['sanitize_callback' => 'sanitize_text_field'],
                'social_website'   => ['sanitize_callback' => 'esc_url_raw'],
            ],
        ]);

        // POST avatar upload
        register_rest_route(self::NAMESPACE, '/users/(?P<id>\d+)/avatar', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'uploadAvatar'],
            'permission_callback' => [$this, 'canEditProfile'],
        ]);

        // POST banner upload
        register_rest_route(self::NAMESPACE, '/users/(?P<id>\d+)/banner', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'uploadBanner'],
            'permission_callback' => [$this, 'canEditProfile'],
        ]);

        // POST change password
        register_rest_route(self::NAMESPACE, '/users/(?P<id>\d+)/password', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'changePassword'],
            'permission_callback' => [$this, 'canEditProfile'],
            'args'                => [
                'id'               => ['required' => true, 'sanitize_callback' => 'absint'],
                'current_password' => ['required' => true],
                'new_password'     => ['required' => true],
            ],
        ]);
    }

    /** Alias for Bootstrap compatibility */
    public function register(): void
    {
        $this->registerRoutes();
    }

    // ── Permission ────────────────────────────────────────────────

    public function canEditProfile(\WP_REST_Request $request): bool|\WP_Error
    {
        if (!is_user_logged_in()) {
            return new \WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        $targetId = (int) $request->get_param('id');
        if (get_current_user_id() !== $targetId && !current_user_can('edit_users')) {
            return new \WP_Error('rest_forbidden', 'Forbidden.', ['status' => 403]);
        }
        return true;
    }

    // ── Handlers ──────────────────────────────────────────────────

    public function getProfile(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId  = (int) $request->get_param('id');
        $profile = $this->profileService->getProfile($userId);

        if ($profile['wp_user'] === false) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'User not found.', 'code' => 'not_found']]),
                404
            );
        }

        return new \WP_REST_Response(ResponseFactory::success($profile), 200);
    }

    public function updateProfile(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId = (int) $request->get_param('id');

        $displayName = (string) ($request->get_param('display_name') ?? '');
        if ($displayName !== '') {
            wp_update_user(['ID' => $userId, 'display_name' => $displayName]);
        }

        $bio = $request->get_param('bio');
        if ($bio !== null) {
            update_user_meta($userId, 'description', (string) $bio);
        }

        $social = [
            'instagram' => (string) ($request->get_param('social_instagram') ?? ''),
            'youtube'   => (string) ($request->get_param('social_youtube')   ?? ''),
            'twitter'   => (string) ($request->get_param('social_twitter')   ?? ''),
            'website'   => (string) ($request->get_param('social_website')   ?? ''),
        ];
        update_user_meta($userId, 'vinspe_social_links', $social);

        return new \WP_REST_Response(ResponseFactory::success(['updated' => true]), 200);
    }

    public function uploadAvatar(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->handleImageUpload($request, 'vinspe_avatar_url');
    }

    public function uploadBanner(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->handleImageUpload($request, 'vinspe_banner_url');
    }

    public function changePassword(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId          = (int) $request->get_param('id');
        $currentPassword = (string) ($request->get_param('current_password') ?? '');
        $newPassword     = (string) ($request->get_param('new_password')     ?? '');

        if (strlen($newPassword) < 8) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'A nova senha deve ter no mínimo 8 caracteres.', 'code' => 'password_too_short']]),
                400
            );
        }

        $user = get_user_by('id', $userId);
        if (!$user || !wp_check_password($currentPassword, $user->user_pass, $userId)) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'Senha atual incorreta.', 'code' => 'wrong_password']]),
                400
            );
        }

        wp_set_password($newPassword, $userId);

        return new \WP_REST_Response(ResponseFactory::success(['changed' => true]), 200);
    }

    // ── Helpers ───────────────────────────────────────────────────

    private function handleImageUpload(\WP_REST_Request $request, string $metaKey): \WP_REST_Response
    {
        $userId = (int) $request->get_param('id');
        $files  = $request->get_file_params();
        $file   = $files['file'] ?? null;

        if (!$file || empty($file['tmp_name'])) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'No file uploaded.', 'code' => 'no_file']]),
                400
            );
        }

        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($file['type'] ?? '', $allowed, true)) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'Invalid file type. Use JPEG, PNG or WebP.', 'code' => 'invalid_type']]),
                400
            );
        }

        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'File too large. Max 5MB.', 'code' => 'too_large']]),
                400
            );
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $upload = wp_handle_upload($file, ['test_form' => false]);

        if (isset($upload['error'])) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => $upload['error'], 'code' => 'upload_error']]),
                500
            );
        }

        update_user_meta($userId, $metaKey, $upload['url']);

        return new \WP_REST_Response(ResponseFactory::success(['url' => $upload['url']]), 200);
    }
}

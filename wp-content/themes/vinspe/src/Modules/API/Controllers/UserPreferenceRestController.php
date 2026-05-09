<?php

declare(strict_types=1);

namespace Vinspe\Modules\API\Controllers;

use Vinspe\Modules\API\ResponseFactory;

/**
 * REST controller for preferences stored in WordPress user meta.
 *
 * Routes:
 * - GET  /mvp/v1/users/me/preferences
 * - POST /mvp/v1/users/me/preferences
 *
 * Requirements: 10.2, 14.3, 9.1, 9.2, 12.2
 */
final class UserPreferenceRestController
{
    private const NAMESPACE = 'mvp/v1';

    public function registerRoutes(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/users/me/preferences',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [$this, 'getPreferences'],
                    'permission_callback' => [$this, 'requireAuth'],
                ],
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'updatePreferences'],
                    'permission_callback' => [$this, 'requireAuth'],
                    'args'                => $this->preferenceArgs(),
                ],
            ],
        );
    }

    public function register(): void
    {
        $this->registerRoutes();
    }

    public function requireAuth(): bool|\WP_Error
    {
        if (is_user_logged_in()) {
            return true;
        }

        return new \WP_Error(
            'rest_not_logged_in',
            'Authentication required.',
            ['status' => 401],
        );
    }

    public function getPreferences(): \WP_REST_Response
    {
        return new \WP_REST_Response(
            ResponseFactory::success($this->readPreferences(get_current_user_id())),
            200,
        );
    }

    public function updatePreferences(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId = get_current_user_id();
        $theme  = $request->get_param('theme');
        $locale = $request->get_param('locale');

        if ($theme !== null) {
            update_user_meta($userId, 'vinspe_theme', sanitize_key((string) $theme));
        }

        if ($locale !== null) {
            update_user_meta($userId, 'vinspe_locale', sanitize_text_field((string) $locale));
        }

        return new \WP_REST_Response(
            ResponseFactory::success($this->readPreferences($userId)),
            200,
        );
    }

    /**
     * @return array{theme: string, locale: string}
     */
    private function readPreferences(int $userId): array
    {
        $theme = (string) get_user_meta($userId, 'vinspe_theme', true);
        if (!in_array($theme, ['dark', 'light'], true)) {
            $theme = '';
        }

        $locale = (string) get_user_meta($userId, 'vinspe_locale', true);
        if (!in_array($locale, ['pt-BR', 'en-US'], true)) {
            $locale = '';
        }

        return [
            'theme'  => $theme,
            'locale' => $locale,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function preferenceArgs(): array
    {
        return [
            'theme' => [
                'required'          => false,
                'validate_callback' => static fn ($value) => $value === null
                    || in_array((string) $value, ['dark', 'light'], true),
                'sanitize_callback' => 'sanitize_key',
            ],
            'locale' => [
                'required'          => false,
                'validate_callback' => static fn ($value) => $value === null
                    || in_array((string) $value, ['pt-BR', 'en-US'], true),
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ];
    }
}

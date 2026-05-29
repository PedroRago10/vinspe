<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;

/**
 * REST controller para notificações do usuário autenticado.
 *
 * Rotas:
 *   GET    /mvp/v1/notifications           — lista paginada (não lidas primeiro)
 *   POST   /mvp/v1/notifications/read-all  — marca todas como lidas
 *   POST   /mvp/v1/notifications/{id}/read — marca uma como lida
 *   GET    /mvp/v1/notifications/unread-count — contagem de não lidas
 */
final class NotificationRestController
{
    private const NAMESPACE = 'mvp/v1';

    public function __construct(private readonly \wpdb $wpdb) {}

    private function table(): string
    {
        return $this->wpdb->prefix . 'mv_notifications';
    }

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/notifications', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'list'],
                'permission_callback' => [$this, 'requireAuth'],
                'args'                => [
                    'page'     => ['default' => 1,  'sanitize_callback' => 'absint'],
                    'per_page' => ['default' => 20, 'sanitize_callback' => 'absint'],
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/notifications/unread-count', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'unreadCount'],
            'permission_callback' => [$this, 'requireAuth'],
        ]);

        register_rest_route(self::NAMESPACE, '/notifications/read-all', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'markAllRead'],
            'permission_callback' => [$this, 'requireAuth'],
        ]);

        register_rest_route(self::NAMESPACE, '/notifications/(?P<id>\d+)/read', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'markRead'],
            'permission_callback' => [$this, 'requireAuth'],
            'args'                => ['id' => ['sanitize_callback' => 'absint']],
        ]);
    }

    public function requireAuth(): bool|\WP_Error
    {
        if (is_user_logged_in()) return true;
        return new \WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
    }

    /**
     * GET /mvp/v1/notifications
     * Retorna notificações com dados do ator (nome, avatar).
     */
    public function list(\WP_REST_Request $request): \WP_REST_Response
    {
        $userId  = get_current_user_id();
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = min(50, max(1, (int) $request->get_param('per_page')));
        $offset  = ($page - 1) * $perPage;
        $table   = $this->table();

        $total = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE user_id = %d",
            $userId
        ));

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT n.*,
                    u.display_name AS actor_name, u.user_login AS actor_slug,
                    um.meta_value  AS actor_avatar_url
             FROM `{$table}` n
             INNER JOIN {$this->wpdb->users} u ON u.ID = n.actor_id
             LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = n.actor_id AND um.meta_key = 'vinspe_avatar_url'
             WHERE n.user_id = %d
             ORDER BY n.is_read ASC, n.created_at DESC
             LIMIT %d OFFSET %d",
            $userId,
            $perPage,
            $offset
        )) ?: [];

        // Enriquecer com título do objeto
        foreach ($rows as $row) {
            $row->object_url   = $this->resolveObjectUrl((string)$row->object_type, (int)$row->object_id);
            $row->object_title = $this->resolveObjectTitle((string)$row->object_type, (int)$row->object_id);
        }

        return new \WP_REST_Response(ResponseFactory::paginated($rows, $page, $perPage, $total), 200);
    }

    public function unreadCount(\WP_REST_Request $request): \WP_REST_Response
    {
        $count = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$this->table()}` WHERE user_id = %d AND is_read = 0",
            get_current_user_id()
        ));

        return new \WP_REST_Response(ResponseFactory::success(['count' => $count]), 200);
    }

    public function markAllRead(\WP_REST_Request $request): \WP_REST_Response
    {
        $this->wpdb->update(
            $this->table(),
            ['is_read' => 1],
            ['user_id' => get_current_user_id(), 'is_read' => 0],
            ['%d'],
            ['%d', '%d']
        );

        return new \WP_REST_Response(ResponseFactory::success(['marked' => true]), 200);
    }

    public function markRead(\WP_REST_Request $request): \WP_REST_Response
    {
        $id = (int) $request->get_param('id');
        $this->wpdb->update(
            $this->table(),
            ['is_read' => 1],
            ['id' => $id, 'user_id' => get_current_user_id()],
            ['%d'],
            ['%d', '%d']
        );

        return new \WP_REST_Response(ResponseFactory::success(['marked' => true]), 200);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function resolveObjectUrl(string $type, int $id): string
    {
        switch ($type) {
            case 'playlist':
                $slug = $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT slug FROM {$this->wpdb->prefix}mv_playlists WHERE id = %d", $id
                ));
                return $slug ? home_url('/lista/' . $slug) : '#';
            case 'review':
            case 'music_video':
                $slug = $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT slug FROM {$this->wpdb->prefix}mv_music_videos WHERE id = %d", $id
                ));
                return $slug ? home_url('/videoclipe/' . $slug) : '#';
            case 'user':
                $login = $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT user_login FROM {$this->wpdb->users} WHERE ID = %d", $id
                ));
                return $login ? home_url('/perfil/' . $login) : '#';
            default:
                return '#';
        }
    }

    private function resolveObjectTitle(string $type, int $id): string
    {
        switch ($type) {
            case 'playlist':
                return (string) ($this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT title FROM {$this->wpdb->prefix}mv_playlists WHERE id = %d", $id
                )) ?? '');
            case 'review':
            case 'music_video':
                return (string) ($this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COALESCE(NULLIF(title_pt_br,''), (SELECT post_title FROM {$this->wpdb->posts} p WHERE p.ID = mv.post_id)) FROM {$this->wpdb->prefix}mv_music_videos mv WHERE id = %d", $id
                )) ?? '');
            case 'user':
                return (string) ($this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT display_name FROM {$this->wpdb->users} WHERE ID = %d", $id
                )) ?? '');
            default:
                return '';
        }
    }
}

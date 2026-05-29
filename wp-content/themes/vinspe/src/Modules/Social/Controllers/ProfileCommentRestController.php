<?php
declare(strict_types=1);

namespace Vinspe\Modules\Social\Controllers;

use Vinspe\Modules\API\ResponseFactory;

/**
 * REST controller para recados/comentários no perfil de usuário.
 *
 * Routes:
 *   GET    /mvp/v1/users/{id}/comments         — lista paginada (público)
 *   POST   /mvp/v1/users/{id}/comments         — criar recado (auth, não pode no próprio perfil)
 *   DELETE /mvp/v1/users/{id}/comments/{cid}   — deletar (dono do perfil ou autor)
 */
final class ProfileCommentRestController
{
    private const NS    = 'mvp/v1';
    private const TABLE = 'mv_profile_comments';

    public function __construct(private readonly \wpdb $wpdb) {}

    private function table(): string
    {
        return $this->wpdb->prefix . self::TABLE;
    }

    public function register(): void
    {
        // GET comments
        register_rest_route(self::NS, '/users/(?P<id>\d+)/comments', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'list'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id'       => ['required' => true, 'sanitize_callback' => 'absint'],
                'page'     => ['default' => 1,  'sanitize_callback' => 'absint'],
                'per_page' => ['default' => 10, 'sanitize_callback' => 'absint'],
            ],
        ]);

        // POST create comment
        register_rest_route(self::NS, '/users/(?P<id>\d+)/comments', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'create'],
            'permission_callback' => [$this, 'canCreate'],
            'args'                => [
                'id'      => ['required' => true, 'sanitize_callback' => 'absint'],
                'content' => ['required' => true, 'sanitize_callback' => 'sanitize_textarea_field'],
            ],
        ]);

        // DELETE comment
        register_rest_route(self::NS, '/users/(?P<id>\d+)/comments/(?P<cid>\d+)', [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'delete'],
            'permission_callback' => [$this, 'canDelete'],
            'args'                => [
                'id'  => ['required' => true, 'sanitize_callback' => 'absint'],
                'cid' => ['required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]);
    }

    // ── Permissions ───────────────────────────────────────────────

    public function canCreate(\WP_REST_Request $request): bool|\WP_Error
    {
        if (!is_user_logged_in()) {
            return new \WP_Error('rest_not_logged_in', 'Você precisa estar logado.', ['status' => 401]);
        }
        $targetId = (int) $request->get_param('id');
        if (get_current_user_id() === $targetId) {
            return new \WP_Error('rest_forbidden', 'Não é possível comentar no próprio perfil.', ['status' => 403]);
        }
        return true;
    }

    public function canDelete(\WP_REST_Request $request): bool|\WP_Error
    {
        if (!is_user_logged_in()) {
            return new \WP_Error('rest_not_logged_in', 'Autenticação necessária.', ['status' => 401]);
        }
        $profileId  = (int) $request->get_param('id');
        $commentId  = (int) $request->get_param('cid');
        $currentId  = get_current_user_id();

        // Dono do perfil pode deletar qualquer recado
        if ($currentId === $profileId) return true;

        // Autor pode deletar o próprio recado
        $authorId = (int) ($this->wpdb->get_var($this->wpdb->prepare(
            "SELECT author_user_id FROM `{$this->table()}` WHERE id = %d", $commentId
        )) ?? 0);

        if ($currentId === $authorId) return true;

        // Admin pode deletar qualquer
        if (current_user_can('manage_options')) return true;

        return new \WP_Error('rest_forbidden', 'Sem permissão.', ['status' => 403]);
    }

    // ── Handlers ──────────────────────────────────────────────────

    public function list(\WP_REST_Request $request): \WP_REST_Response
    {
        $profileId = (int) $request->get_param('id');
        $page      = max(1, (int) $request->get_param('page'));
        $perPage   = min(20, max(1, (int) $request->get_param('per_page')));
        $offset    = ($page - 1) * $perPage;

        $total = (int) ($this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$this->table()}` WHERE profile_user_id = %d",
            $profileId
        )) ?? 0);

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT c.id, c.content, c.created_at,
                    u.ID AS author_id, u.display_name AS author_name, u.user_login AS author_slug,
                    um.meta_value AS author_avatar_url
             FROM `{$this->table()}` c
             INNER JOIN {$this->wpdb->users} u ON u.ID = c.author_user_id
             LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'vinspe_avatar_url'
             WHERE c.profile_user_id = %d
             ORDER BY c.created_at DESC
             LIMIT %d OFFSET %d",
            $profileId, $perPage, $offset
        )) ?: [];

        return new \WP_REST_Response(ResponseFactory::paginated($rows, $page, $perPage, $total), 200);
    }

    public function create(\WP_REST_Request $request): \WP_REST_Response
    {
        $profileId = (int) $request->get_param('id');
        $content   = trim((string) ($request->get_param('content') ?? ''));

        if ($content === '') {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'O recado não pode ser vazio.', 'code' => 'empty_content']]),
                400
            );
        }

        if (mb_strlen($content) > 280) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'Máximo de 280 caracteres.', 'code' => 'too_long']]),
                400
            );
        }

        // Rate limit: máximo 3 recados por perfil por dia por usuário
        $authorId  = get_current_user_id();
        $today     = gmdate('Y-m-d');
        $todayCount = (int) ($this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$this->table()}`
             WHERE author_user_id = %d AND profile_user_id = %d AND DATE(created_at) = %s",
            $authorId, $profileId, $today
        )) ?? 0);

        if ($todayCount >= 3) {
            return new \WP_REST_Response(
                ResponseFactory::error([['message' => 'Limite de 3 recados por dia por perfil.', 'code' => 'rate_limit']]),
                429
            );
        }

        $this->wpdb->insert($this->table(), [
            'profile_user_id' => $profileId,
            'author_user_id'  => $authorId,
            'content'         => $content,
            'created_at'      => current_time('mysql'),
        ]);

        $newId = (int) $this->wpdb->insert_id;

        // Busca o comentário recém-criado com dados do autor
        $comment = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT c.id, c.content, c.created_at,
                    u.ID AS author_id, u.display_name AS author_name, u.user_login AS author_slug,
                    um.meta_value AS author_avatar_url
             FROM `{$this->table()}` c
             INNER JOIN {$this->wpdb->users} u ON u.ID = c.author_user_id
             LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'vinspe_avatar_url'
             WHERE c.id = %d",
            $newId
        ));

        return new \WP_REST_Response(ResponseFactory::success($comment), 201);
    }

    public function delete(\WP_REST_Request $request): \WP_REST_Response
    {
        $commentId = (int) $request->get_param('cid');
        $this->wpdb->delete($this->table(), ['id' => $commentId]);

        return new \WP_REST_Response(ResponseFactory::success(['deleted' => true]), 200);
    }
}

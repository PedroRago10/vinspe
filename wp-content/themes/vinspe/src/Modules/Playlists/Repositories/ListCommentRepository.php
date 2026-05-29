<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Repositories;

use Vinspe\Support\PaginatedResult;

/**
 * Repository para a tabela mv_list_comments.
 *
 * Requirement 9 (listas-de-videoclipes) — Comentários em listas públicas.
 */
final class ListCommentRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_list_comments';
    }

    /**
     * Retorna comentários paginados de uma playlist, ordenados por created_at DESC.
     */
    public function findByPlaylist(int $playlistId, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$this->table}` WHERE playlist_id = %d",
                $playlistId,
            ),
        );

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT c.*, u.display_name AS author_name, u.user_login AS author_slug,
                        um.meta_value AS author_avatar_url
                 FROM `{$this->table}` c
                 INNER JOIN {$this->wpdb->users} u ON u.ID = c.user_id
                 LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = c.user_id AND um.meta_key = 'vinspe_avatar_url'
                 WHERE c.playlist_id = %d
                 ORDER BY c.created_at DESC
                 LIMIT %d OFFSET %d",
                $playlistId,
                $perPage,
                $offset,
            ),
        );

        return new PaginatedResult(
            items: $rows ?? [],
            total: $total,
            page: $page,
            perPage: $perPage,
        );
    }

    /**
     * Busca um comentário por ID com dados do autor.
     */
    public function findById(int $id): ?object
    {
        return $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT c.*, u.display_name AS author_name, u.user_login AS author_slug,
                        um.meta_value AS author_avatar_url
                 FROM `{$this->table}` c
                 INNER JOIN {$this->wpdb->users} u ON u.ID = c.user_id
                 LEFT JOIN {$this->wpdb->usermeta} um ON um.user_id = c.user_id AND um.meta_key = 'vinspe_avatar_url'
                 WHERE c.id = %d LIMIT 1",
                $id,
            ),
        ) ?: null;
    }

    /**
     * Insere um novo comentário.
     *
     * @return int ID do comentário inserido (0 em caso de falha).
     */
    public function insert(int $playlistId, int $userId, string $body): int
    {
        $result = $this->wpdb->insert(
            $this->table,
            [
                'playlist_id' => $playlistId,
                'user_id'     => $userId,
                'body'        => $body,
            ],
            ['%d', '%d', '%s'],
        );

        return $result !== false ? (int) $this->wpdb->insert_id : 0;
    }

    /**
     * Exclui um comentário por ID.
     *
     * @return bool True quando deletado, false se não encontrado.
     */
    public function delete(int $id): bool
    {
        $affected = $this->wpdb->delete($this->table, ['id' => $id], ['%d']);
        return $affected !== false && $affected > 0;
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists\Services;

use RuntimeException;
use Vinspe\Modules\Playlists\Repositories\PlaylistItemRepository;
use Vinspe\Modules\Playlists\Repositories\PlaylistRepository;

/**
 * Serviço de negócio para gerenciamento de playlists.
 *
 * Orquestra PlaylistRepository e PlaylistItemRepository, aplica regras de
 * propriedade (ownership) e dispara hooks WordPress após operações bem-sucedidas.
 *
 * Requirement 5.1 — Playlists armazenadas em mv_playlists com user_id, título,
 *                   descrição, visibilidade e timestamps.
 * Requirement 5.2 — Itens armazenados em mv_playlist_items com playlist_id,
 *                   music_video_id, posição e timestamp de adição.
 * Requirement 5.3 — Duplicidade de music video na mesma playlist é rejeitada.
 * Requirement 5.4 — Reordenação de itens atualiza o campo position.
 * Requirement 5.7 — Playlists públicas são indexadas para descoberta.
 * Requirement 5.8 — Playlists privadas são restritas ao proprietário.
 */
final class PlaylistService
{
    public function __construct(
        private readonly PlaylistRepository     $playlistRepo,
        private readonly PlaylistItemRepository $itemRepo,
    ) {}

    // -------------------------------------------------------------------------
    // Playlist CRUD
    // -------------------------------------------------------------------------

    /**
     * Cria uma nova playlist para o usuário informado.
     *
     * Requirement 5.1 — Playlist armazenada em mv_playlists com user_id,
     * título, descrição, visibilidade e timestamps.
     *
     * @param int         $userId      ID do usuário proprietário.
     * @param string      $title       Título da playlist.
     * @param string|null $description Descrição opcional.
     * @param string      $visibility  'public' ou 'private' (padrão: 'public').
     *
     * @return int ID da playlist recém-criada.
     */
    public function create(
        int     $userId,
        string  $title,
        ?string $description = null,
        string  $visibility  = 'public',
    ): int {
        $slug = $this->playlistRepo->generateSlug($title);

        $playlist = (object) [
            'user_id'     => $userId,
            'title'       => $title,
            'slug'        => $slug,
            'description' => $description,
            'visibility'  => $visibility,
        ];

        return $this->playlistRepo->save($playlist);
    }

    /**
     * Adiciona um music video a uma playlist.
     *
     * Verifica que a playlist pertence ao usuário antes de inserir.
     * Lança RuntimeException quando o music video já está na playlist
     * (delegado ao PlaylistItemRepository).
     *
     * Após inserção bem-sucedida dispara o hook WordPress 'mvp/playlist_add'.
     *
     * Requirement 5.2 — Item armazenado em mv_playlist_items.
     * Requirement 5.3 — Duplicidade rejeitada com mensagem de erro.
     *
     * @param int $playlistId ID da playlist.
     * @param int $mvId       ID do music video.
     * @param int $userId     ID do usuário que realiza a operação.
     *
     * @return int ID do item recém-inserido.
     *
     * @throws RuntimeException Quando a playlist não pertence ao usuário.
     * @throws RuntimeException Quando o music video já está na playlist.
     */
    public function addItem(int $playlistId, int $mvId, int $userId): int
    {
        $this->assertOwnership($playlistId, $userId);

        // Delega a verificação de duplicidade e a inserção ao repositório.
        // PlaylistItemRepository::insert() lança RuntimeException em duplicidade.
        $itemId = $this->itemRepo->insert($playlistId, $mvId);

        /**
         * Disparado após um music video ser adicionado com sucesso a uma playlist.
         *
         * @param int $playlistId ID da playlist.
         * @param int $mvId       ID do music video adicionado.
         * @param int $userId     ID do usuário que realizou a ação.
         */
        do_action('mvp/playlist_add', $playlistId, $mvId, $userId);

        return $itemId;
    }

    /**
     * Reordena os itens de uma playlist.
     *
     * $orderedMvIds deve conter os music_video_id na ordem desejada.
     * Cada entrada recebe position igual ao seu índice (0-based).
     *
     * Requirement 5.4 — Reordenação atualiza o campo position em
     * mv_playlist_items.
     *
     * @param int       $playlistId   ID da playlist.
     * @param list<int> $orderedMvIds IDs dos music videos na nova ordem.
     * @param int       $userId       ID do usuário que realiza a operação.
     *
     * @return bool True quando todas as posições foram atualizadas.
     *
     * @throws RuntimeException Quando a playlist não pertence ao usuário.
     */
    public function reorder(int $playlistId, array $orderedMvIds, int $userId): bool
    {
        $this->assertOwnership($playlistId, $userId);

        return $this->itemRepo->updatePositions($playlistId, $orderedMvIds);
    }

    /**
     * Remove uma playlist e todos os seus itens.
     *
     * A exclusão em cascata dos itens é garantida pela constraint FK
     * ON DELETE CASCADE definida no DDL de mv_playlist_items.
     *
     * Requirement 5.1 — Playlist armazenada em mv_playlists.
     * Requirement 5.8 — Acesso restrito ao proprietário.
     *
     * @param int $playlistId ID da playlist.
     * @param int $userId     ID do usuário que realiza a operação.
     *
     * @return bool True quando a playlist foi removida.
     *
     * @throws RuntimeException Quando a playlist não pertence ao usuário.
     */
    public function delete(int $playlistId, int $userId): bool
    {
        $this->assertOwnership($playlistId, $userId);

        return $this->playlistRepo->delete($playlistId);
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Retorna uma playlist pelo seu ID primário.
     *
     * Não verifica visibilidade — o chamador (Controller) é responsável por
     * aplicar a regra de acesso para playlists privadas (Requirement 5.8).
     *
     * @param int $playlistId ID da playlist.
     *
     * @return object|null O registro da playlist ou null quando não encontrado.
     */
    public function getById(int $playlistId): ?object
    {
        return $this->playlistRepo->findById($playlistId);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Verifica que a playlist existe e pertence ao usuário informado.
     *
     * @param int $playlistId ID da playlist.
     * @param int $userId     ID do usuário esperado como proprietário.
     *
     * @throws RuntimeException Quando a playlist não existe ou não pertence ao usuário.
     */
    private function assertOwnership(int $playlistId, int $userId): void
    {
        $playlist = $this->playlistRepo->findById($playlistId);

        if ($playlist === null) {
            throw new RuntimeException(
                sprintf('Playlist %d not found.', $playlistId),
            );
        }

        if ((int) $playlist->user_id !== $userId) {
            throw new RuntimeException(
                sprintf(
                    'User %d does not own playlist %d.',
                    $userId,
                    $playlistId,
                ),
            );
        }
    }
}

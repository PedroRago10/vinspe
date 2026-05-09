<?php

declare(strict_types=1);

namespace Vinspe\Modules\Lists\Services;

use RuntimeException;
use Vinspe\Modules\Lists\Repositories\UserListItemRepository;
use Vinspe\Modules\Lists\Repositories\UserListRepository;

/**
 * Serviço de negócio para gerenciamento de listas personalizadas.
 *
 * Orquestra UserListRepository e UserListItemRepository, aplica regras de
 * propriedade (ownership) e dispara hooks WordPress após operações bem-sucedidas.
 *
 * Requirement 5.1 — Listas armazenadas em mv_lists com user_id, título,
 *                   descrição, visibilidade e timestamps.
 * Requirement 5.2 — Itens armazenados em mv_list_items com list_id,
 *                   music_video_id, posição e timestamp de adição.
 * Requirement 5.3 — Duplicidade de music video na mesma lista é rejeitada.
 * Requirement 5.4 — Reordenação de itens atualiza o campo position.
 * Requirement 5.7 — Listas públicas são indexadas para descoberta.
 * Requirement 5.8 — Listas privadas são restritas ao proprietário.
 */
final class UserListService
{
    public function __construct(
        private readonly UserListRepository     $listRepo,
        private readonly UserListItemRepository $itemRepo,
    ) {}

    // -------------------------------------------------------------------------
    // List CRUD
    // -------------------------------------------------------------------------

    /**
     * Cria uma nova lista para o usuário informado.
     *
     * Requirement 5.1 — Lista armazenada em mv_lists com user_id,
     * título, descrição, visibilidade e timestamps.
     *
     * @param int         $userId      ID do usuário proprietário.
     * @param string      $title       Título da lista.
     * @param string|null $description Descrição opcional.
     * @param string      $visibility  'public' ou 'private' (padrão: 'public').
     *
     * @return int ID da lista recém-criada.
     */
    public function create(
        int     $userId,
        string  $title,
        ?string $description = null,
        string  $visibility  = 'public',
    ): int {
        $list = (object) [
            'user_id'     => $userId,
            'title'       => $title,
            'description' => $description,
            'visibility'  => $visibility,
        ];

        return $this->listRepo->save($list);
    }

    /**
     * Adiciona um music video a uma lista.
     *
     * Verifica que a lista pertence ao usuário antes de inserir.
     * Lança RuntimeException quando o music video já está na lista
     * (delegado ao UserListItemRepository).
     *
     * Após inserção bem-sucedida dispara o hook WordPress 'mvp/list_add'.
     *
     * Requirement 5.2 — Item armazenado em mv_list_items.
     * Requirement 5.3 — Duplicidade rejeitada com mensagem de erro.
     *
     * @param int $listId ID da lista.
     * @param int $mvId   ID do music video.
     * @param int $userId ID do usuário que realiza a operação.
     *
     * @return int ID do item recém-inserido.
     *
     * @throws RuntimeException Quando a lista não pertence ao usuário.
     * @throws RuntimeException Quando o music video já está na lista.
     */
    public function addItem(int $listId, int $mvId, int $userId): int
    {
        $this->assertOwnership($listId, $userId);

        // Delega a verificação de duplicidade e a inserção ao repositório.
        // UserListItemRepository::insert() lança RuntimeException em duplicidade.
        $itemId = $this->itemRepo->insert($listId, $mvId);

        /**
         * Disparado após um music video ser adicionado com sucesso a uma lista.
         *
         * @param int $listId ID da lista.
         * @param int $mvId   ID do music video adicionado.
         * @param int $userId ID do usuário que realizou a ação.
         */
        do_action('mvp/list_add', $listId, $mvId, $userId);

        return $itemId;
    }

    /**
     * Reordena os itens de uma lista.
     *
     * $orderedMvIds deve conter os music_video_id na ordem desejada.
     * Cada entrada recebe position igual ao seu índice (0-based).
     *
     * Requirement 5.4 — Reordenação atualiza o campo position em
     * mv_list_items.
     *
     * @param int       $listId       ID da lista.
     * @param list<int> $orderedMvIds IDs dos music videos na nova ordem.
     * @param int       $userId       ID do usuário que realiza a operação.
     *
     * @return bool True quando todas as posições foram atualizadas.
     *
     * @throws RuntimeException Quando a lista não pertence ao usuário.
     */
    public function reorder(int $listId, array $orderedMvIds, int $userId): bool
    {
        $this->assertOwnership($listId, $userId);

        return $this->itemRepo->updatePositions($listId, $orderedMvIds);
    }

    /**
     * Remove uma lista e todos os seus itens.
     *
     * A exclusão em cascata dos itens é garantida pela constraint FK
     * ON DELETE CASCADE definida no DDL de mv_list_items.
     *
     * Requirement 5.1 — Lista armazenada em mv_lists.
     * Requirement 5.8 — Acesso restrito ao proprietário.
     *
     * @param int $listId ID da lista.
     * @param int $userId ID do usuário que realiza a operação.
     *
     * @return bool True quando a lista foi removida.
     *
     * @throws RuntimeException Quando a lista não pertence ao usuário.
     */
    public function delete(int $listId, int $userId): bool
    {
        $this->assertOwnership($listId, $userId);

        return $this->listRepo->delete($listId);
    }

    // -------------------------------------------------------------------------
    // Read operations
    // -------------------------------------------------------------------------

    /**
     * Retorna uma lista pelo seu ID primário.
     *
     * Não verifica visibilidade — o chamador (Controller) é responsável por
     * aplicar a regra de acesso para listas privadas (Requirement 5.8).
     *
     * @param int $listId ID da lista.
     *
     * @return object|null O registro da lista ou null quando não encontrado.
     */
    public function getById(int $listId): ?object
    {
        return $this->listRepo->findById($listId);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Verifica que a lista existe e pertence ao usuário informado.
     *
     * @param int $listId ID da lista.
     * @param int $userId ID do usuário esperado como proprietário.
     *
     * @throws RuntimeException Quando a lista não existe ou não pertence ao usuário.
     */
    private function assertOwnership(int $listId, int $userId): void
    {
        $list = $this->listRepo->findById($listId);

        if ($list === null) {
            throw new RuntimeException(
                sprintf('List %d not found.', $listId),
            );
        }

        if ((int) $list->user_id !== $userId) {
            throw new RuntimeException(
                sprintf(
                    'User %d does not own list %d.',
                    $userId,
                    $listId,
                ),
            );
        }
    }
}

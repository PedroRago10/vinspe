# Documento de Requisitos — Listas de Videoclipes

## Introdução

Esta feature introduz a seção de **Listas de Videoclipes** na plataforma Vinspe: uma rede social de avaliação de videoclipes. Usuários podem criar listas públicas ou privadas de videoclipes, compartilhá-las com a comunidade e comentar em listas alheias. A experiência é centrada em duas rotas novas — `/listas` (feed social + descoberta) e `/lista/{slug}` (detalhe da lista) — e em um modal/drawer inline de criação e edição, sem navegação para outra página. O backend reutiliza a infra existente (`mv_playlists`, `mv_playlist_items`, `PlaylistService`, `PlaylistRepository`) e adiciona o campo `slug` e o sistema de comentários em listas.

---

## Glossário

- **Lista**: Conjunto ordenado de videoclipes criado por um usuário, armazenado em `mv_playlists`. Sinônimo de *playlist* no contexto da plataforma.
- **Item de Lista**: Registro em `mv_playlist_items` que associa um videoclipe (`music_video_id`) a uma Lista, com campo `position` e timestamp de adição.
- **Slug de Lista**: Identificador textual único gerado a partir do título da Lista, armazenado na coluna `slug` de `mv_playlists`, usado na URL `/lista/{slug}`.
- **Feed Social de Listas**: Seção superior da página `/listas` que exibe Listas criadas ou modificadas por usuários que o visitante segue, ordenadas por atividade mais recente.
- **Feed da Comunidade**: Seção inferior da página `/listas` que exibe todas as Listas públicas da plataforma, ordenadas por popularidade ou recência.
- **Modal de Lista**: Overlay inline (modal ou drawer) para criar e editar uma Lista sem sair da página atual.
- **Comentário de Lista**: Texto curto publicado por um usuário autenticado em uma Lista pública, armazenado em uma tabela dedicada (ex.: `mv_list_comments`).
- **Visibilidade**: Propriedade de uma Lista com dois estados possíveis: `public` (visível para todos) ou `private` (visível apenas ao proprietário).
- **Sistema**: O tema WordPress Vinspe e sua REST API sob o namespace `mvp/v1`.
- **PlaylistService**: Serviço PHP `Vinspe\Modules\Playlists\Services\PlaylistService` responsável pelas regras de negócio de Listas.
- **PlaylistRepository**: Repositório PHP `Vinspe\Modules\Playlists\Repositories\PlaylistRepository` responsável pela persistência de Listas.
- **PlaylistRestController**: Controlador REST PHP `Vinspe\Modules\Playlists\Controllers\PlaylistRestController` que registra rotas sob `/wp-json/mvp/v1/playlists`.
- **FollowService**: Serviço PHP `Vinspe\Modules\Social\Services\FollowService` que gerencia relacionamentos de seguir entre usuários.
- **Usuário Autenticado**: Usuário WordPress com sessão válida (`is_user_logged_in() === true`).
- **Proprietário**: Usuário Autenticado cujo `user_id` corresponde ao `user_id` da Lista.

---

## Requisitos

---

### Requisito 1 — Adição do campo slug em mv_playlists

**User Story:** Como desenvolvedor, quero que cada Lista possua um slug único e legível, para que a URL `/lista/{slug}` seja compartilhável e semântica.

#### Critérios de Aceitação

1. THE Sistema SHALL adicionar a coluna `slug VARCHAR(200) NOT NULL DEFAULT ''` à tabela `mv_playlists`, com índice `UNIQUE KEY uq_playlist_slug (slug)`.
2. WHEN uma Lista é criada com título `$title`, THE Sistema SHALL gerar um slug aplicando sanitização de URL (equivalente ao `sanitize_title()` do WordPress) ao título e garantindo unicidade com sufixo numérico incremental (`-2`, `-3` …) quando houver colisão.
3. WHEN uma Lista é renomeada, THE Sistema SHALL regenerar o slug a partir do novo título, garantindo unicidade conforme o critério 1.2.
4. THE Sistema SHALL expor o campo `slug` em todos os payloads JSON retornados pelos endpoints de Listas (`GET /wp-json/mvp/v1/playlists`, `GET /wp-json/mvp/v1/playlists/{id}`, `POST /wp-json/mvp/v1/playlists`).
5. IF o título enviado na criação resultar em slug vazio após sanitização, THEN THE Sistema SHALL retornar HTTP 422 com código de erro `invalid_title` e mensagem "O título da lista é inválido.".

---

### Requisito 2 — Rota WordPress `/listas`

**User Story:** Como usuário, quero acessar `/listas` e ver um feed organizado das listas da plataforma, para descobrir listas novas e acompanhar as dos usuários que sigo.

#### Critérios de Aceitação

1. THE Sistema SHALL registrar a rota `/listas` via `add_rewrite_rule()` apontando para o template `page-listas.php` (seguindo o mesmo padrão de `page-videoclipes.php`).
2. THE Sistema SHALL renderizar `page-listas.php`, que delega o layout para `templates/pages/listas.php`.
3. WHILE o visitante está autenticado e segue pelo menos um usuário, THE Sistema SHALL exibir a seção "Feed Social" no topo da página, contendo Listas criadas por usuários seguidos, ordenadas por `updated_at DESC`, limitadas a 20 itens por página.
4. THE Sistema SHALL exibir a seção "Comunidade" abaixo do Feed Social (ou como seção única quando o Feed Social estiver vazio), contendo todas as Listas públicas da plataforma, com duas opções de ordenação: `Mais Populares` (por `item_count DESC`) e `Recentes` (`created_at DESC`), sendo `Recentes` o padrão.
5. WHEN o visitante não está autenticado, THE Sistema SHALL exibir somente a seção "Comunidade", sem Feed Social.
6. THE Sistema SHALL aplicar paginação do tipo "Carregar mais" nas duas seções, carregando 20 itens adicionais por requisição via REST API, sem recarregar a página.
7. IF a seção "Comunidade" não contiver nenhuma Lista pública, THEN THE Sistema SHALL exibir a mensagem "Nenhuma lista pública encontrada." com botão "Criar lista" visível para usuários autenticados.

---

### Requisito 3 — Rota WordPress `/lista/{slug}`

**User Story:** Como usuário, quero acessar a URL `/lista/{slug}` para ver o conteúdo completo de uma Lista, incluindo seus videoclipes e comentários.

#### Critérios de Aceitação

1. THE Sistema SHALL registrar a rota `/lista/(?P<slug>[a-z0-9-]+)` via `add_rewrite_rule()` capturando o parâmetro `slug`.
2. WHEN a URL `/lista/{slug}` é acessada, THE Sistema SHALL resolver o slug para o `id` da Lista correspondente na tabela `mv_playlists` e renderizar o template `templates/pages/lista-detalhe.php`.
3. IF o slug não corresponder a nenhuma Lista existente, THEN THE Sistema SHALL retornar HTTP 404 usando o template padrão de 404 do WordPress.
4. WHILE a Lista é privada e o visitante não é o Proprietário, THE Sistema SHALL retornar HTTP 403 com a mensagem "Esta lista é privada.".
5. THE Sistema SHALL exibir na página de detalhe: título da Lista, descrição (quando presente), nome e avatar do Proprietário com link para `/perfil/{slug}`, contagem de itens, data de criação e lista paginada dos videoclipes (20 por página), cada um exibido como card no padrão `video-card.php`.
6. THE Sistema SHALL incluir metadados Open Graph (`og:title`, `og:description`, `og:url`) na `<head>` da página de detalhe para Listas públicas.

---

### Requisito 4 — Criação de Lista via Modal Inline

**User Story:** Como usuário autenticado, quero criar uma Lista diretamente de qualquer página, sem ser redirecionado, para que o fluxo seja rápido e não interrompa minha navegação.

#### Critérios de Aceitação

1. THE Sistema SHALL disponibilizar o botão "Criar lista" na página `/listas` e na barra de ações da página de detalhe de videoclipe, visível apenas para Usuários Autenticados.
2. WHEN o botão "Criar lista" é acionado, THE Sistema SHALL abrir o Modal de Lista com campos: título (obrigatório, máx. 100 caracteres), descrição (opcional, máx. 500 caracteres) e visibilidade (`Pública` / `Privada`, padrão `Pública`).
3. WHEN o formulário do Modal de Lista é submetido com título válido, THE Sistema SHALL enviar `POST /wp-json/mvp/v1/playlists` com `title`, `description` e `visibility`, fechar o modal e exibir um toast de confirmação "Lista criada com sucesso.".
4. IF o campo título estiver vazio ao submeter o formulário, THEN THE Sistema SHALL exibir a mensagem de validação "O título é obrigatório." inline abaixo do campo, sem fechar o modal.
5. WHEN a criação for bem-sucedida na página `/listas`, THE Sistema SHALL inserir o card da nova Lista no topo da seção correspondente sem recarregar a página.
6. THE Modal de Lista SHALL ser acessível conforme WCAG 2.1 AA: foco gerenciado ao abrir/fechar, atributos `role="dialog"`, `aria-modal="true"`, `aria-labelledby` referenciando o título do modal e tecla `Escape` para fechar.

---

### Requisito 5 — Edição de Lista via Modal Inline

**User Story:** Como Proprietário de uma Lista, quero editar título, descrição e visibilidade da minha Lista sem sair da página, para manter minhas listas atualizadas com facilidade.

#### Critérios de Aceitação

1. THE Sistema SHALL exibir o botão "Editar lista" na página `/lista/{slug}` somente quando o Usuário Autenticado for o Proprietário da Lista.
2. WHEN o botão "Editar lista" é acionado, THE Sistema SHALL abrir o Modal de Lista pré-preenchido com os valores atuais de título, descrição e visibilidade.
3. WHEN o formulário de edição é submetido com dados válidos, THE Sistema SHALL enviar `PUT /wp-json/mvp/v1/playlists/{id}` com os campos alterados, fechar o modal e atualizar os dados exibidos na página sem recarregar.
4. IF o Usuário Autenticado não for o Proprietário e tentar acionar a edição via API diretamente, THEN THE Sistema SHALL retornar HTTP 403 com código de erro `forbidden`.
5. WHEN a visibilidade é alterada de `public` para `private`, THE Sistema SHALL ocultar imediatamente a Lista da seção "Comunidade" sem recarregar a página.

---

### Requisito 6 — Exclusão de Lista

**User Story:** Como Proprietário de uma Lista, quero excluir minha Lista quando ela não for mais relevante.

#### Critérios de Aceitação

1. THE Sistema SHALL exibir o botão "Excluir lista" na página `/lista/{slug}` somente para o Proprietário.
2. WHEN o botão "Excluir lista" é acionado, THE Sistema SHALL exibir uma caixa de confirmação com a mensagem "Tem certeza que deseja excluir esta lista? Esta ação não pode ser desfeita." e botões "Cancelar" e "Excluir".
3. WHEN o usuário confirma a exclusão, THE Sistema SHALL enviar `DELETE /wp-json/mvp/v1/playlists/{id}`, redirecionar o usuário para `/listas` e exibir o toast "Lista excluída.".
4. THE Sistema SHALL excluir em cascata todos os Itens de Lista associados (comportamento garantido pela constraint `ON DELETE CASCADE` em `mv_playlist_items`).
5. IF o `DELETE /wp-json/mvp/v1/playlists/{id}` retornar HTTP 403, THEN THE Sistema SHALL exibir o toast de erro "Você não tem permissão para excluir esta lista." sem redirecionar o usuário.

---

### Requisito 7 — Gerenciamento de Itens da Lista

**User Story:** Como Proprietário de uma Lista, quero adicionar, remover e reordenar videoclipes na minha Lista para curá-la conforme meu critério.

#### Critérios de Aceitação

1. WHEN o Proprietário acessa `/lista/{slug}` com sua Lista, THE Sistema SHALL exibir controles de reordenação (arrastar ou botões ↑/↓) e botão "Remover" em cada item.
2. WHEN o Proprietário remove um item da Lista, THE Sistema SHALL enviar `DELETE /wp-json/mvp/v1/playlists/{id}/items/{item_id}` e remover o card do item da página sem recarregar.
3. WHEN o Proprietário reordena os itens e confirma, THE Sistema SHALL enviar `PUT /wp-json/mvp/v1/playlists/{id}/items/reorder` com o array `ordered_ids` e atualizar os valores de `position` na tabela `mv_playlist_items`.
4. IF um videoclipe já estiver na Lista ao tentar adicioná-lo novamente via API, THEN THE Sistema SHALL retornar HTTP 409 com código `duplicate_item` e mensagem "Este videoclipe já está na lista.".
5. THE Sistema SHALL registrar os endpoints `DELETE /wp-json/mvp/v1/playlists/{id}/items/{item_id}` e `PUT /wp-json/mvp/v1/playlists/{id}/items/reorder` no PlaylistRestController, exigindo autenticação.

---

### Requisito 8 — Adição de Videoclipe a uma Lista a partir da página de detalhe

**User Story:** Como usuário autenticado, quero adicionar um videoclipe a uma das minhas Listas diretamente da página do videoclipe, para organizar minha coleção sem sair da página.

#### Critérios de Aceitação

1. THE Sistema SHALL exibir o botão "Adicionar à lista" (com `data-list-add` e `data-mv-id`) nos cards de videoclipe e na página de detalhe do videoclipe, visível somente para Usuários Autenticados.
2. WHEN o botão "Adicionar à lista" é acionado, THE Sistema SHALL acionar o fluxo existente em `lists.js` (`choosePlaylistId` → `openListModal`) para o usuário selecionar ou criar uma Lista.
3. WHEN uma Lista é selecionada, THE Sistema SHALL enviar `POST /wp-json/mvp/v1/playlists/{id}/items` com `music_video_id` e, em caso de sucesso, exibir o toast "Adicionado à lista.".
4. IF o usuário não estiver autenticado ao acionar o botão, THEN THE Sistema SHALL exibir o toast informativo "Faça login para adicionar a uma lista." sem abrir o modal.

---

### Requisito 9 — Comentários em Listas Públicas

**User Story:** Como usuário autenticado, quero comentar em Listas públicas de outros usuários para expressar minha opinião e interagir com a comunidade.

#### Critérios de Aceitação

1. THE Sistema SHALL criar a tabela `mv_list_comments` com colunas: `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `playlist_id BIGINT UNSIGNED NOT NULL`, `user_id BIGINT UNSIGNED NOT NULL`, `body TEXT NOT NULL`, `created_at DATETIME DEFAULT CURRENT_TIMESTAMP`, com chaves estrangeiras para `mv_playlists(id) ON DELETE CASCADE` e `wp_users(ID) ON DELETE CASCADE`.
2. THE Sistema SHALL exibir a seção de comentários na parte inferior da página `/lista/{slug}` para Listas com visibilidade `public`.
3. WHILE a Lista é pública e o visitante não está autenticado, THE Sistema SHALL exibir os comentários existentes em modo somente leitura e um aviso "Faça login para comentar.".
4. WHEN um Usuário Autenticado submete um comentário com corpo não vazio, THE Sistema SHALL enviar `POST /wp-json/mvp/v1/playlists/{id}/comments` com `body`, persistir o registro em `mv_list_comments` e inserir o comentário no topo da lista sem recarregar a página.
5. IF o corpo do comentário for enviado vazio ou contiver mais de 1000 caracteres, THEN THE Sistema SHALL retornar HTTP 422 com código `invalid_body` e mensagem "O comentário deve ter entre 1 e 1000 caracteres.".
6. THE Sistema SHALL exibir cada comentário com: avatar e nome do autor (link para `/perfil/{slug}`), texto do comentário e data relativa (ex.: "há 3 horas").
7. THE Sistema SHALL paginar os comentários em blocos de 20, com botão "Carregar mais comentários" ao final da lista.
8. WHEN o autor do comentário ou o Proprietário da Lista aciona a exclusão de um comentário, THE Sistema SHALL enviar `DELETE /wp-json/mvp/v1/playlists/{id}/comments/{comment_id}` e remover o comentário do DOM.
9. IF o usuário autenticado não for o autor do comentário nem o Proprietário da Lista ao tentar excluir via API, THEN THE Sistema SHALL retornar HTTP 403 com código `forbidden`.

---

### Requisito 10 — REST API — Endpoints de Comentários

**User Story:** Como desenvolvedor, quero endpoints REST bem definidos para comentários em Listas, para que o frontend possa consumir e manipular comentários de forma consistente.

#### Critérios de Aceitação

1. THE Sistema SHALL registrar `GET /wp-json/mvp/v1/playlists/{id}/comments` como rota pública que retorna comentários paginados (`page`, `per_page` máx. 20) no envelope `{ data: [], meta: { total, page, per_page, total_pages } }`.
2. THE Sistema SHALL registrar `POST /wp-json/mvp/v1/playlists/{id}/comments` exigindo autenticação, aceitando `body` (string, obrigatório) e retornando HTTP 201 com o comentário criado.
3. THE Sistema SHALL registrar `DELETE /wp-json/mvp/v1/playlists/{id}/comments/{comment_id}` exigindo autenticação, retornando HTTP 200 em caso de sucesso.
4. IF o `playlist_id` referenciado não existir, THEN THE Sistema SHALL retornar HTTP 404 com código `not_found` em todos os endpoints de comentários.
5. IF a Lista referenciada for privada e o solicitante não for o Proprietário, THEN THE Sistema SHALL retornar HTTP 403 com código `forbidden` nos endpoints de comentários.

---

### Requisito 11 — REST API — Feed Social e Descoberta

**User Story:** Como desenvolvedor, quero endpoints REST para alimentar o feed social e a seção de comunidade da página `/listas`.

#### Critérios de Aceitação

1. THE Sistema SHALL registrar `GET /wp-json/mvp/v1/playlists/feed` como rota autenticada que retorna Listas públicas de usuários seguidos pelo solicitante, ordenadas por `updated_at DESC`, paginadas com `page` e `per_page` (máx. 20).
2. THE Sistema SHALL registrar `GET /wp-json/mvp/v1/playlists/community` como rota pública que retorna todas as Listas públicas, aceitando parâmetro `order` com valores `popular` (ordenado por `item_count DESC`) e `recent` (ordenado por `created_at DESC`, padrão).
3. THE Sistema SHALL incluir no payload de cada Lista retornada pelos endpoints de feed e comunidade: `id`, `slug`, `title`, `description`, `visibility`, `item_count`, `thumbnail_url`, `created_at`, `updated_at` e objeto `author` com `id`, `name` e `avatar_url`.
4. IF o parâmetro `order` em `GET /wp-json/mvp/v1/playlists/community` contiver valor diferente de `popular` ou `recent`, THEN THE Sistema SHALL retornar HTTP 422 com código `invalid_param`.

---

### Requisito 12 — Exibição do Card de Lista

**User Story:** Como usuário, quero ver cards informativos de cada Lista na página `/listas`, para decidir rapidamente quais listas explorar.

#### Critérios de Aceitação

1. THE Sistema SHALL renderizar cada Lista nas seções de feed e comunidade como um card contendo: thumbnail (capa do primeiro videoclipe ou placeholder), título, nome do Proprietário (com link para `/perfil/{slug}`), contagem de itens ("X videoclipes") e data relativa de criação.
2. THE Sistema SHALL tornar o card inteiramente clicável como link para `/lista/{slug}`.
3. WHILE o Usuário Autenticado é o Proprietário da Lista, THE Sistema SHALL exibir um menu de ações no card com opções "Editar" e "Excluir".
4. THE Sistema SHALL aplicar o padrão visual existente dos componentes `.card` e `.grid--mv-cards` definidos em `components.css` e `layouts.css`.

---

### Requisito 13 — Visibilidade e Controle de Acesso

**User Story:** Como usuário, quero controlar quem pode ver minhas Listas, para manter privadas as que são pessoais.

#### Critérios de Aceitação

1. THE Sistema SHALL exibir apenas Listas com `visibility = 'public'` nos feeds da página `/listas` e na seção de Listas do perfil de outros usuários.
2. WHILE o Proprietário está autenticado e acessa `/listas`, THE Sistema SHALL incluir suas próprias Listas privadas em uma seção "Minhas listas" separada, não visível para outros usuários.
3. IF um visitante não autenticado acessar `/lista/{slug}` de uma Lista privada, THEN THE Sistema SHALL redirecionar para a página de login do WordPress (`wp-login.php`) preservando `redirect_to` com a URL original.
4. THE Sistema SHALL garantir que os endpoints REST `GET /wp-json/mvp/v1/playlists/{id}` e `GET /wp-json/mvp/v1/playlists/{id}/comments` retornem HTTP 403 para Listas privadas acessadas por não-proprietários.

---

### Requisito 14 — Persistência e Integridade de Dados

**User Story:** Como desenvolvedor, quero que as operações de Lista sejam persistidas com integridade referencial, para evitar dados corrompidos.

#### Critérios de Aceitação

1. THE Sistema SHALL executar todas as queries em `PlaylistRepository` e no repositório de comentários usando `$wpdb->prepare()` para prevenir injeção SQL.
2. THE Sistema SHALL garantir que a exclusão de uma Lista remova em cascata todos os Itens de Lista (`mv_playlist_items`) e os Comentários (`mv_list_comments`) via constraint `ON DELETE CASCADE`.
3. THE Sistema SHALL garantir que o campo `slug` em `mv_playlists` possua constraint `UNIQUE`, de modo que o Sistema retorne erro de banco de dados capturável em caso de colisão não tratada na camada de serviço.
4. WHEN uma Lista é atualizada (título, descrição, visibilidade ou itens reordenados), THE Sistema SHALL atualizar o campo `updated_at` na tabela `mv_playlists` para o timestamp atual.

---

### Requisito 15 — Acessibilidade e Experiência Mobile

**User Story:** Como usuário mobile, quero interagir com as Listas em qualquer dispositivo com boa usabilidade e acessibilidade.

#### Critérios de Aceitação

1. THE Sistema SHALL aplicar layout responsivo às páginas `/listas` e `/lista/{slug}` seguindo o padrão mobile-first definido em `mobile.css`, com breakpoint principal em 768px.
2. THE Sistema SHALL garantir que o Modal de Lista em viewport mobile seja exibido como drawer deslizante a partir da parte inferior da tela, ocupando no máximo 90% da altura da viewport.
3. THE Sistema SHALL garantir que todos os botões de ação (Criar lista, Editar, Excluir, Adicionar à lista, Remover item) possuam `aria-label` descritivo e área de toque mínima de 44×44px.
4. THE Sistema SHALL garantir que as seções de feed e comunidade possuam `aria-live="polite"` nos contêineres de resultados para anunciar atualizações dinâmicas a leitores de tela.
5. THE Sistema SHALL garantir que a navegação por teclado percorra todos os elementos interativos das páginas e do modal em ordem lógica, sem armadilhas de foco.

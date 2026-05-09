# Requirements Document

## Introduction

Plataforma social de reviews focada em videoclipes musicais, inspirada em Filmow, IMDb e BancoDeSeries. A plataforma permite que usuários descubram, avaliem, comentem e organizem videoclipes musicais, com integração à API IMVDb para importação de dados, sistema social completo, sistema de anúncios próprio e API REST pública. Construída sobre WordPress como framework administrativo, com PHP 8+, MySQL, tema totalmente customizado e arquitetura modular preparada para escala e internacionalização.

---

## Glossary

- **Platform**: O sistema completo da plataforma social de reviews de videoclipes.
- **Music_Video**: Entidade central representando um videoclipe musical, armazenada em CPT e tabelas customizadas.
- **Artist**: Entidade representando um artista musical (cantor, banda), armazenada como CPT.
- **Director**: Entidade representando um diretor de videoclipes, armazenada como CPT.
- **Studio**: Entidade representando uma produtora ou estúdio de produção, armazenada como CPT.
- **Country**: Entidade representando um país de origem, armazenada em tabela customizada.
- **Genre**: Entidade representando um gênero musical ou estético, armazenada em taxonomia ou tabela customizada.
- **Tag**: Etiqueta livre associada a entidades, armazenada em taxonomia customizada.
- **Review**: Avaliação completa de um Music_Video por um usuário registrado, contendo nota geral e subnotas.
- **Rating**: Nota numérica de 0 a 10 (com uma casa decimal) atribuída a um Music_Video.
- **Sub_Rating**: Nota numérica de 0 a 10 para uma dimensão específica de avaliação (direção, fotografia, música, edição, criatividade).
- **UserList**: Lista personalizada de Music_Videos criada por um usuário para curadoria pessoal.
- **Activity_Feed**: Fluxo cronológico de ações sociais de usuários seguidos.
- **IMVDb_API**: API externa em https://imvdb.com/developers/api usada como fonte de dados para importação de videoclipes.
- **Import_Job**: Processo de importação de dados da IMVDb_API, com log e controle de deduplicação.
- **Ad_Campaign**: Campanha publicitária gerenciada internamente pela Platform, com datas, posições e limites de exibição.
- **Ad_Position**: Local predefinido onde anúncios podem ser exibidos (home, sidebar, feed, entre listas, mobile sticky, header, footer).
- **UGC**: Conteúdo Gerado pelo Usuário — criação ou edição de páginas por usuários registrados, sujeito a moderação.
- **Moderator**: Usuário com permissão para aprovar, rejeitar ou editar contribuições UGC.
- **REST_API**: API REST pública e versionada da Platform, preparada para autenticação JWT futura.
- **Embed**: Incorporação de vídeo externo (YouTube, Vimeo) em uma página de Music_Video.
- **Cache_Layer**: Camada de cache (object cache, transients, query cache) para otimização de performance.
- **i18n**: Internacionalização — suporte a múltiplos idiomas (pt-BR e en-US) com detecção automática e URLs preparadas.
- **CPT**: Custom Post Type do WordPress, usado para entidades com necessidade de integração ao admin WP.
- **Custom_Table**: Tabela MySQL customizada, usada para dados relacionais, massivos ou de alta frequência de escrita.

---

## Requirements

### Requirement 1: Gestão de Entidades de Conteúdo

**User Story:** Como administrador, quero gerenciar videoclipes, artistas, diretores, produtoras, países e gêneros com relacionamentos corretos, para que o conteúdo da plataforma seja consistente e sem duplicação de entidades.

#### Acceptance Criteria

1. THE Platform SHALL armazenar Music_Videos como CPT com metadados em Custom_Tables dedicadas, evitando uso de wp_postmeta para dados relacionais.
2. THE Platform SHALL armazenar Artists, Directors e Studios como CPTs independentes com slugs únicos e imutáveis após criação.
3. WHEN um Music_Video é criado ou editado, THE Platform SHALL validar que pelo menos um Artist está associado antes de publicar.
4. THE Platform SHALL armazenar relacionamentos entre Music_Video, Artist, Director e Studio em uma Custom_Table de relacionamentos (ex: `mv_relationships`), não em post_meta.
5. THE Platform SHALL armazenar Countries em Custom_Table com código ISO 3166-1 alpha-2 como chave primária.
6. THE Platform SHALL armazenar Genres como taxonomia customizada do WordPress com suporte a hierarquia.
7. THE Platform SHALL armazenar Tags como taxonomia customizada do WordPress sem hierarquia.
8. WHEN uma entidade (Artist, Director, Studio) é excluída, THE Platform SHALL preservar os Music_Videos associados e registrar a dissociação em log de auditoria.
9. THE Platform SHALL garantir unicidade de entidades por slug, impedindo duplicação de Artists, Directors e Studios com o mesmo identificador.
10. WHERE i18n está habilitado, THE Platform SHALL armazenar títulos, descrições e metadados de Music_Videos em múltiplos idiomas na mesma Custom_Table usando colunas de locale.

---

### Requirement 2: Integração com IMVDb API

**User Story:** Como administrador, quero importar e sincronizar videoclipes da IMVDb API, para que a plataforma tenha uma base de dados rica sem entrada manual massiva de dados.

#### Acceptance Criteria

1. WHEN uma importação manual é iniciada pelo administrador, THE Import_Job SHALL buscar dados da IMVDb_API usando os endpoints documentados em https://imvdb.com/developers/api e armazenar os resultados em fila de processamento.
2. THE Import_Job SHALL realizar deduplicação baseada no identificador único da IMVDb antes de inserir qualquer registro, verificando existência prévia na Custom_Table de Music_Videos.
3. WHEN a IMVDb_API retorna um Music_Video já existente na Platform, THE Import_Job SHALL atualizar apenas campos marcados como sincronizáveis (título, thumbnail, ano, artistas, diretores), preservando dados editoriais locais.
4. THE Import_Job SHALL registrar em Custom_Table de logs cada operação de importação com: timestamp, identificador IMVDb, ação realizada (inserido, atualizado, ignorado, erro), e mensagem de detalhe.
5. IF a IMVDb_API retornar erro HTTP 4xx ou 5xx, THEN THE Import_Job SHALL registrar o erro no log, incrementar contador de falhas e continuar processando os demais itens da fila.
6. THE Import_Job SHALL respeitar os rate limits da IMVDb_API, aguardando o intervalo mínimo entre requisições conforme documentação da API.
7. THE Platform SHALL exibir no painel administrativo o status do último Import_Job com: data/hora de início, data/hora de término, total processado, total inserido, total atualizado, total ignorado e total de erros.
8. WHEN uma sincronização incremental é agendada, THE Import_Job SHALL buscar apenas registros modificados após o timestamp da última sincronização bem-sucedida.
9. THE Platform SHALL armazenar o mapeamento entre identificadores IMVDb e IDs internos em Custom_Table dedicada (`mv_imvdb_map`) para rastreabilidade.

---

### Requirement 3: Sistema de Avaliações

**User Story:** Como usuário registrado, quero avaliar videoclipes com nota geral e subnotas por dimensão, para que eu possa expressar minha opinião de forma detalhada e contribuir para rankings da plataforma.

#### Acceptance Criteria

1. WHEN um usuário registrado submete uma Review, THE Platform SHALL aceitar uma nota geral (Rating) de 0.0 a 10.0 com precisão de uma casa decimal.
2. THE Platform SHALL aceitar Sub_Ratings opcionais para as dimensões: direção, fotografia, música, edição e criatividade, cada uma com valor de 0.0 a 10.0.
3. THE Platform SHALL armazenar Reviews em Custom_Table dedicada (`mv_reviews`) com: user_id, music_video_id, rating, sub_ratings em JSON, texto da review, data de criação e data de atualização.
4. WHEN um usuário tenta submeter mais de uma Review para o mesmo Music_Video, THE Platform SHALL rejeitar a submissão e retornar mensagem de erro indicando que o usuário já avaliou este videoclipe.
5. WHEN uma nova Review é submetida ou atualizada, THE Platform SHALL recalcular e armazenar a média geral do Music_Video em campo desnormalizado na Custom_Table de Music_Videos para leitura eficiente.
6. WHEN uma nova Review é submetida ou atualizada, THE Platform SHALL recalcular e armazenar as médias de cada Sub_Rating do Music_Video em campo desnormalizado.
7. THE Platform SHALL calcular rankings de Music_Videos por média de Rating, filtrável por Genre, Country, Artist e período de tempo.
8. WHEN um usuário edita sua Review, THE Platform SHALL registrar a versão anterior em Custom_Table de histórico (`mv_reviews_history`) antes de aplicar a atualização.
9. IF um usuário tenta submeter uma Review com Rating fora do intervalo 0.0–10.0, THEN THE Platform SHALL rejeitar a submissão e retornar erro de validação com o campo inválido identificado.
10. THE Platform SHALL exibir o total de avaliações (count) junto à média de cada Music_Video em todas as listagens e páginas de detalhe.

---

### Requirement 4: Sistema Social

**User Story:** Como usuário registrado, quero seguir outros usuários, curtir conteúdos, comentar e ver um feed de atividades, para que eu possa interagir com a comunidade e descobrir novos videoclipes.

#### Acceptance Criteria

1. WHEN um usuário registrado segue outro usuário, THE Platform SHALL armazenar o relacionamento em Custom_Table (`mv_follows`) com: follower_id, followed_id e timestamp.
2. WHEN um usuário registrado deixa de seguir outro usuário, THE Platform SHALL remover o registro correspondente da Custom_Table `mv_follows`.
3. THE Platform SHALL exibir no Activity_Feed do usuário as ações dos usuários que ele segue, ordenadas cronologicamente decrescente, com paginação de 20 itens por página.
4. THE Activity_Feed SHALL incluir os seguintes tipos de ação: nova Review publicada, Music_Video adicionado a Lista, Music_Video marcado como favorito, novo usuário seguido.
5. THE Platform SHALL armazenar eventos do Activity_Feed em Custom_Table (`mv_activity`) com: actor_id, action_type, object_type, object_id, target_id e timestamp.
6. WHEN um usuário registrado curte um Music_Video, Review ou Lista, THE Platform SHALL armazenar o like em Custom_Table (`mv_likes`) com: user_id, object_type, object_id e timestamp.
7. WHEN um usuário registrado remove um like, THE Platform SHALL remover o registro correspondente da Custom_Table `mv_likes`.
8. THE Platform SHALL exibir o total de likes de cada objeto (Music_Video, Review, Lista) em tempo real a partir de campo desnormalizado atualizado a cada like/unlike.
9. WHEN um usuário registrado publica um comentário em um Music_Video ou Review, THE Platform SHALL armazenar o comentário em Custom_Table (`mv_comments`) com: user_id, object_type, object_id, parent_comment_id (para respostas), texto, status e timestamps.
10. THE Platform SHALL suportar comentários aninhados com profundidade máxima de 2 níveis (comentário e resposta direta).
11. IF um comentário contiver conteúdo marcado como spam pelo sistema de moderação, THEN THE Platform SHALL ocultar o comentário e notificar o Moderator para revisão.
12. THE Platform SHALL exibir o perfil público de cada usuário com: avatar, bio, total de reviews, total de seguidores, total de seguidos, listas públicas e atividade recente.

---

### Requirement 5: Listas Personalizadas e Favoritos

**User Story:** Como usuário registrado, quero criar listas personalizadas de videoclipes e marcar favoritos, para que eu possa organizar e compartilhar minha coleção pessoal.

#### Acceptance Criteria

1. WHEN um usuário registrado cria uma Lista, THE Platform SHALL armazenar a Lista em Custom_Table (`mv_lists`) com: user_id, título, descrição, visibilidade (pública/privada), thumbnail e timestamps.
2. THE Platform SHALL armazenar os itens de cada Lista em Custom_Table (`mv_list_items`) com: list_id, music_video_id, posição e timestamp de adição.
3. WHEN um usuário adiciona um Music_Video a uma Lista, THE Platform SHALL verificar se o Music_Video já está na Lista e, se estiver, rejeitar a adição com mensagem de erro.
4. THE Platform SHALL permitir que o usuário reordene os itens de uma Lista, atualizando o campo de posição na Custom_Table `mv_list_items`.
5. WHEN um usuário marca um Music_Video como favorito, THE Platform SHALL armazenar o favorito em Custom_Table (`mv_favorites`) com: user_id, music_video_id e timestamp.
6. THE Platform SHALL exibir a lista de favoritos do usuário ordenada por data de adição decrescente, com paginação de 20 itens por página.
7. WHERE a visibilidade da Lista é pública, THE Platform SHALL indexar a Lista para descoberta por outros usuários e motores de busca.
8. WHERE a visibilidade da Lista é privada, THE Platform SHALL restringir o acesso exclusivamente ao usuário proprietário.

---

### Requirement 6: Conteúdo Gerado pelo Usuário (UGC)

**User Story:** Como usuário registrado, quero criar e sugerir correções em páginas de videoclipes e artistas, para que a plataforma tenha dados mais completos e precisos com contribuição da comunidade.

#### Acceptance Criteria

1. WHEN um usuário registrado submete uma contribuição UGC (criação ou edição de entidade), THE Platform SHALL armazenar a contribuição em Custom_Table (`mv_contributions`) com: user_id, object_type, object_id (nulo para criações), payload JSON com os dados propostos, status (pendente, aprovado, rejeitado) e timestamps.
2. THE Platform SHALL exibir contribuições com status pendente em fila de moderação acessível apenas a Moderators.
3. WHEN um Moderator aprova uma contribuição, THE Platform SHALL aplicar o payload da contribuição à entidade correspondente e atualizar o status para aprovado.
4. WHEN um Moderator rejeita uma contribuição, THE Platform SHALL atualizar o status para rejeitado e armazenar o motivo da rejeição fornecido pelo Moderator.
5. THE Platform SHALL armazenar versões anteriores de entidades editadas via UGC em Custom_Table de histórico (`mv_entity_history`) antes de aplicar qualquer aprovação.
6. THE Platform SHALL exibir no perfil do usuário o histórico de contribuições com status de cada uma.
7. IF um usuário submete mais de 5 contribuições rejeitadas consecutivas, THEN THE Platform SHALL sinalizar o usuário para revisão manual pelo Moderator.
8. THE Platform SHALL calcular e exibir um score de reputação por usuário baseado no histórico de contribuições aprovadas e rejeitadas.

---

### Requirement 7: Sistema de Vídeos e Embeds

**User Story:** Como administrador ou usuário contribuidor, quero associar múltiplos vídeos a um videoclipe com diferentes tipos, para que os usuários possam assistir ao conteúdo diretamente na plataforma.

#### Acceptance Criteria

1. THE Platform SHALL armazenar Embeds em Custom_Table (`mv_video_embeds`) com: music_video_id, provider (youtube, vimeo), external_id, tipo (oficial, trailer, backstage, entrevista, ao_vivo), idioma, status (ativo, inativo) e timestamps.
2. WHEN um Embed é adicionado, THE Platform SHALL validar o formato do external_id conforme o provider (YouTube: 11 caracteres alfanuméricos; Vimeo: numérico).
3. THE Platform SHALL suportar múltiplos Embeds por Music_Video, exibindo o de tipo "oficial" como principal e os demais em seção secundária.
4. WHEN um Embed é marcado como inativo, THE Platform SHALL ocultar o Embed das páginas públicas sem excluir o registro.
5. THE Platform SHALL gerar URLs de embed responsivas para YouTube e Vimeo usando os padrões de iframe de cada provider, sem depender de plugins externos.
6. IF o external_id de um Embed não corresponder a um vídeo acessível no provider, THEN THE Platform SHALL registrar o erro e marcar o Embed com status de verificação pendente.

---

### Requirement 8: Sistema de Anúncios Próprio

**User Story:** Como administrador, quero gerenciar campanhas publicitárias internas com controle de posições, datas e limites de exibição, para que a plataforma possa monetizar sem depender de redes de anúncios externas.

#### Acceptance Criteria

1. THE Platform SHALL armazenar Ad_Campaigns em Custom_Table (`mv_ad_campaigns`) com: título, anunciante, data de início, data de término, status (ativa, pausada, encerrada), orçamento e timestamps.
2. THE Platform SHALL armazenar peças publicitárias em Custom_Table (`mv_ad_creatives`) com: campaign_id, Ad_Position, tipo (imagem, HTML), conteúdo, limite de impressões, limite de cliques e timestamps.
3. THE Platform SHALL suportar as seguintes Ad_Positions: home_top, home_mid, sidebar, feed_inline, between_lists, mobile_sticky, header e footer.
4. WHEN uma página é carregada, THE Platform SHALL selecionar o Ad_Creative ativo para cada Ad_Position disponível na página, priorizando campanhas com menor percentual de entrega em relação ao limite.
5. THE Platform SHALL registrar cada impressão de anúncio em Custom_Table (`mv_ad_impressions`) com: creative_id, user_id (nulo para anônimos), session_id, timestamp e URL da página.
6. THE Platform SHALL registrar cada clique em anúncio em Custom_Table (`mv_ad_clicks`) com: creative_id, user_id (nulo para anônimos), session_id, timestamp e URL de destino.
7. WHEN o limite de impressões de um Ad_Creative é atingido, THE Platform SHALL pausar automaticamente o Ad_Creative e não exibi-lo em novas requisições.
8. WHEN a data de término de uma Ad_Campaign é atingida, THE Platform SHALL encerrar automaticamente todos os Ad_Creatives da campanha.
9. THE Platform SHALL exibir no painel administrativo relatórios de Ad_Campaign com: total de impressões, total de cliques, CTR (cliques/impressões × 100) e percentual de entrega em relação ao limite.
10. IF nenhum Ad_Creative ativo estiver disponível para uma Ad_Position, THEN THE Platform SHALL exibir o espaço vazio sem quebrar o layout da página.

---

### Requirement 9: REST API Pública

**User Story:** Como desenvolvedor externo ou cliente mobile futuro, quero consumir dados da plataforma via REST API versionada, para que eu possa construir integrações e aplicativos sem depender do front-end web.

#### Acceptance Criteria

1. THE REST_API SHALL expor endpoints versionados sob o prefixo `/wp-json/mvp/v1/` para todas as entidades públicas: music_videos, artists, directors, studios, genres, tags e lists.
2. THE REST_API SHALL retornar respostas no formato JSON com estrutura consistente contendo: `data`, `meta` (paginação) e `errors` (quando aplicável).
3. WHEN uma requisição é feita a um endpoint de listagem, THE REST_API SHALL suportar os parâmetros de paginação `page` e `per_page` (máximo 100 itens por página).
4. THE REST_API SHALL suportar filtragem por Genre, Country, Artist, Director, ano de lançamento e Rating mínimo nos endpoints de listagem de Music_Videos.
5. THE REST_API SHALL suportar ordenação por: data de lançamento, média de Rating, total de Reviews e título nos endpoints de listagem.
6. WHEN uma requisição é feita a um recurso inexistente, THE REST_API SHALL retornar HTTP 404 com corpo JSON contendo código de erro e mensagem descritiva.
7. THE REST_API SHALL implementar rate limiting de 60 requisições por minuto por IP para endpoints públicos não autenticados.
8. IF o rate limit for excedido, THEN THE REST_API SHALL retornar HTTP 429 com header `Retry-After` indicando o tempo em segundos até a próxima requisição permitida.
9. THE REST_API SHALL incluir headers de cache (`Cache-Control`, `ETag`) em todas as respostas de leitura para permitir cache em CDN e clientes.
10. WHERE autenticação JWT está habilitada, THE REST_API SHALL aceitar tokens Bearer no header `Authorization` para endpoints que requerem usuário autenticado.
11. THE REST_API SHALL versionar breaking changes incrementando o número de versão no prefixo (ex: `/mvp/v2/`) sem remover a versão anterior por no mínimo 6 meses.

---

### Requirement 10: Internacionalização (i18n)

**User Story:** Como usuário, quero acessar a plataforma no meu idioma preferido (pt-BR ou en-US), para que eu possa navegar e contribuir com conteúdo no idioma que domino.

#### Acceptance Criteria

1. THE Platform SHALL detectar automaticamente o idioma preferido do usuário a partir do header `Accept-Language` da requisição HTTP na primeira visita.
2. THE Platform SHALL armazenar a preferência de idioma do usuário registrado em seu perfil e utilizá-la em todas as sessões subsequentes.
3. THE Platform SHALL servir todas as strings de interface em pt-BR e en-US usando o sistema de traduções nativo do WordPress (`.po`/`.mo` files).
4. THE Platform SHALL estruturar URLs com prefixo de locale (`/pt-br/` e `/en/`) para suporte a SEO internacional e hreflang correto.
5. THE Platform SHALL incluir tags `hreflang` no `<head>` de todas as páginas públicas apontando para as versões equivalentes em cada idioma suportado.
6. WHEN um Music_Video possui título e descrição em múltiplos idiomas, THE Platform SHALL exibir a versão no idioma ativo do usuário, com fallback para pt-BR quando a tradução não estiver disponível.
7. THE Platform SHALL armazenar traduções de conteúdo editorial (títulos, descrições) em colunas de locale na Custom_Table correspondente, sem duplicar registros.

---

### Requirement 11: Performance e Cache

**User Story:** Como usuário, quero que as páginas da plataforma carreguem rapidamente mesmo com grande volume de dados, para que a experiência de navegação seja fluida.

#### Acceptance Criteria

1. THE Platform SHALL implementar Cache_Layer usando WordPress Object Cache (compatível com Redis/Memcached) para resultados de queries complexas de listagem e ranking.
2. THE Platform SHALL invalidar entradas do Cache_Layer automaticamente quando os dados subjacentes forem modificados (criação, edição ou exclusão de entidades relacionadas).
3. THE Platform SHALL servir páginas de detalhe de Music_Video, Artist e Director com tempo de resposta inferior a 500ms para o percentil 95 das requisições em condições normais de carga.
4. THE Platform SHALL utilizar índices compostos nas Custom_Tables para as queries de maior frequência: listagem por Genre + Rating, listagem por Artist + data, feed de atividade por follower.
5. THE Platform SHALL implementar lazy loading para imagens em todas as listagens, usando o atributo `loading="lazy"` nativo do HTML.
6. THE Platform SHALL servir assets estáticos (CSS, JS, imagens) com headers de cache de longa duração (`Cache-Control: max-age=31536000`) e versionamento por hash de conteúdo.
7. WHEN o Cache_Layer não estiver disponível (falha do Redis/Memcached), THE Platform SHALL degradar graciosamente para queries diretas ao banco de dados sem retornar erro ao usuário.

---

### Requirement 12: Segurança e Autenticação

**User Story:** Como administrador, quero que a plataforma proteja dados de usuários e impeça acessos não autorizados, para que a plataforma seja confiável e esteja em conformidade com boas práticas de segurança.

#### Acceptance Criteria

1. THE Platform SHALL autenticar usuários usando o sistema nativo de autenticação do WordPress com suporte a sessões seguras (cookies HttpOnly e Secure).
2. THE Platform SHALL implementar proteção CSRF em todos os formulários e endpoints de escrita usando nonces do WordPress.
3. WHEN um usuário tenta acessar um recurso que requer permissão que ele não possui, THE Platform SHALL retornar HTTP 403 com mensagem de erro sem expor detalhes internos do sistema.
4. THE Platform SHALL sanitizar e validar todos os inputs de usuário antes de persistir no banco de dados, usando prepared statements para todas as queries SQL customizadas.
5. THE Platform SHALL implementar rate limiting de tentativas de login: após 5 tentativas falhas consecutivas do mesmo IP, THE Platform SHALL bloquear novas tentativas por 15 minutos.
6. THE Platform SHALL armazenar senhas usando o algoritmo de hash nativo do WordPress (bcrypt via `wp_hash_password`), nunca em texto plano.
7. THE Platform SHALL registrar em log de auditoria todas as ações administrativas sensíveis: aprovação/rejeição de UGC, alterações de permissão de usuário, exclusão de entidades e configurações de Ad_Campaign.
8. IF uma requisição à REST_API contiver payload superior a 1MB, THEN THE Platform SHALL rejeitar a requisição com HTTP 413 antes de processar o corpo.

---

### Requirement 13: Arquitetura Modular e Organização de Código

**User Story:** Como desenvolvedor, quero que o código da plataforma seja organizado em módulos independentes com responsabilidades claras, para que a manutenção, extensão e testes sejam viáveis a longo prazo.

#### Acceptance Criteria

1. THE Platform SHALL organizar o código em módulos independentes por domínio: `Content`, `Importer`, `Reviews`, `Social`, `Lists`, `UGC`, `Ads`, `API`, `i18n`, `Auth`, cada um com suas próprias classes de repositório, serviço e controlador.
2. THE Platform SHALL centralizar regras de negócio em classes de serviço (`*Service`) que não dependem diretamente de funções globais do WordPress, permitindo teste unitário isolado.
3. THE Platform SHALL utilizar classes de repositório (`*Repository`) como única camada de acesso ao banco de dados, encapsulando todas as queries SQL customizadas.
4. THE Platform SHALL registrar CPTs, taxonomias, endpoints de REST_API e hooks do WordPress em classes de bootstrap por módulo, separando configuração de lógica de negócio.
5. THE Platform SHALL seguir a estrutura de diretórios: `src/Modules/{ModuleName}/{Controllers,Services,Repositories,Models}` dentro do tema customizado.
6. THE Platform SHALL utilizar autoloading PSR-4 via Composer para todas as classes PHP do tema customizado.
7. THE Platform SHALL incluir testes unitários para todas as classes de serviço usando PHPUnit, com cobertura mínima de 80% das regras de negócio críticas (Reviews, Ads, UGC).

---

### Requirement 14: Front-end Mobile-First e Dark Mode

**User Story:** Como usuário mobile, quero que a interface da plataforma seja otimizada para dispositivos móveis com dark mode nativo, para que eu possa navegar confortavelmente em qualquer dispositivo e condição de iluminação.

#### Acceptance Criteria

1. THE Platform SHALL implementar layout mobile-first com breakpoints definidos para: mobile (< 768px), tablet (768px–1199px) e desktop (≥ 1200px).
2. THE Platform SHALL implementar dark mode nativo usando a media query `prefers-color-scheme: dark` como padrão, com opção de alternância manual pelo usuário.
3. THE Platform SHALL armazenar a preferência de tema (dark/light) do usuário registrado em seu perfil e aplicá-la em todas as sessões.
4. THE Platform SHALL atingir pontuação mínima de 90 no Google Lighthouse para as categorias Performance, Accessibility e SEO nas páginas de detalhe de Music_Video e listagens principais.
5. THE Platform SHALL implementar navegação sem recarregamento de página (SPA-like) para transições entre listagens e páginas de detalhe usando a History API do navegador.
6. THE Platform SHALL garantir que todos os elementos interativos (botões, links, formulários) sejam acessíveis via teclado e compatíveis com leitores de tela (ARIA labels, roles e live regions).
7. THE Platform SHALL servir imagens em formato WebP com fallback para JPEG/PNG para navegadores sem suporte, usando o elemento `<picture>` com `<source>` e `<img>`.

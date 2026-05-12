# Plano de Implementacao: Music Video Platform

## Visao Geral

Implementacao modular da plataforma social de reviews de videoclipes musicais sobre WordPress 6.5+ com PHP 8.2+, MySQL 8.0, Redis e Vite 5. A implementacao segue a arquitetura definida no design: Container DI, Repository Pattern, Service Layer e modulos PSR-4 independentes.

## Tarefas

- [x] 1. Estrutura base do tema e infraestrutura
  - Criar estrutura de diretorios do tema: src/Modules, src/Contracts, src/Support, templates, assets/src, tests
  - Configurar composer.json com PSR-4 autoloading e dependencias (phpunit/phpunit, wp-mock, giorgiosironi/eris)
  - Configurar package.json e vite.config.js para build de assets
  - Implementar src/Container.php com bind, singleton e make
  - Implementar src/Contracts/RepositoryInterface.php, CacheableInterface.php e ImportClientInterface.php
  - Implementar src/Support/PaginatedResult.php, ValidationException.php, AuditLogger.php, RateLimiter.php e CacheManager.php
  - Criar functions.php com bootstrap principal registrando todos os modulos
  - Criar style.css com header do tema WordPress
  - _Requirements: 13.1, 13.2, 13.3, 13.4, 13.5, 13.6_

- [x] 2. Migracao do banco de dados e DDL
  - [x] 2.1 Criar classe de instalacao do schema (src/Support/SchemaInstaller.php)
    - Implementar metodo install() que executa todos os CREATE TABLE usando dbDelta()
    - Criar todas as custom tables: mv_music_videos, mv_relationships, mv_countries, mv_music_video_countries
    - Criar tabelas: mv_reviews, mv_reviews_history, mv_follows, mv_activity, mv_likes, mv_comments
    - Criar tabelas: mv_playlists, mv_playlist_items, mv_favorites, mv_video_embeds, mv_contributions, mv_entity_history
    - Criar tabelas: mv_ad_campaigns, mv_ad_creatives, mv_ad_impressions, mv_ad_clicks
    - Criar tabelas: mv_import_jobs, mv_import_logs, mv_imvdb_map, mv_login_attempts, mv_audit_log
    - Registrar hook register_activation_hook para executar SchemaInstaller::install()
    - _Requirements: 1.1, 1.4, 1.5, 3.3, 4.1, 4.5, 4.6, 4.9, 5.1, 5.2, 5.5, 6.1, 7.1, 8.1, 8.2, 8.5, 8.6_

  - [x] 2.2 Popular tabela mv_countries com dados ISO 3166-1
    - Criar seed com todos os paises ISO 3166-1 alpha-2 com name_pt_br, name_en_us e flag_emoji
    - Executar seed no hook de ativacao apos SchemaInstaller::install()
    - _Requirements: 1.5_

- [x] 3. Modulo Content: CPTs, taxonomias e repositorios
  - [x] 3.1 Implementar Content/Bootstrap.php
    - Registrar CPT music_video com suporte a title, editor, thumbnail, custom-fields
    - Registrar CPT mv_artist, mv_director, mv_studio com slugs unicos
    - Registrar taxonomia mv_genre (hierarquica) e mv_tag (plana) associadas ao CPT music_video
    - Registrar rewrite rules para URLs de detalhe
    - _Requirements: 1.1, 1.2, 1.6, 1.7, 13.4_

  - [x] 3.2 Implementar Content/Repositories/MusicVideoRepository.php
    - Implementar findById, findBySlug, findAll com criterios e paginacao, save, delete
    - Implementar getListings(ListingCriteria) com filtros por genre, country, artist, year, min_rating
    - Implementar getRankings(RankingCriteria) com queries SQL otimizadas usando indices compostos
    - Implementar updateDenormalized(mvId, RatingStats) para campos avg_rating, rating_count e sub-ratings
    - Implementar incrementLikeCount e decrementLikeCount
    - Usar prepared statements em todas as queries; integrar CacheManager
    - _Requirements: 1.1, 3.5, 3.6, 3.7, 3.10, 11.1, 11.4, 12.4_

  - [x] 3.3 Implementar Content/Repositories/ArtistRepository.php, DirectorRepository.php, CountryRepository.php
    - Implementar findById, findBySlug, findAll, save, delete para Artist e Director
    - Implementar findAll para Country (dados estaticos)
    - Garantir unicidade de slug via constraint de banco e validacao no save()
    - _Requirements: 1.2, 1.9_

  - [x] 3.4 Implementar Content/Repositories/RelationshipRepository.php
    - Implementar findByMusicVideo(mvId), findByEntity(entityPostId, entityType)
    - Implementar insert(mvId, entityPostId, entityType, roleNotes, sortOrder)
    - Implementar delete(mvId, entityPostId, entityType) com log de auditoria
    - _Requirements: 1.4, 1.8_

  - [x] 3.5 Implementar Content/Services/MusicVideoService.php
    - Implementar getBySlug, getListings, getRankings com cache-first via CacheManager
    - Implementar create(MusicVideoInput, userId): valida artista obrigatorio antes de publicar
    - Implementar update(id, MusicVideoInput, userId) com invalidacao de cache
    - Implementar delete(id, userId) com log de auditoria e preservacao de entidades associadas
    - Implementar associateArtist, dissociateEntity com log de auditoria
    - _Requirements: 1.3, 1.8, 1.10, 11.1, 11.2, 12.7_

  - [x] 3.6 Escrever property test para unicidade de slug de entidades
    - **Property 1: Unicidade de Slug de Entidades**
    - **Validates: Requirements 1.2, 1.9**

  - [x] 3.7 Escrever property test para validacao de artista obrigatorio
    - **Property 2: Validacao de Artista Obrigatorio na Publicacao**
    - **Validates: Requirements 1.3**

  - [x] 3.8 Escrever property test para round-trip de locale em titulos
    - **Property 3: Round-trip de Locale em Titulos**
    - **Validates: Requirements 1.10, 10.6**

  - [x] 3.9 Escrever testes unitarios para MusicVideoService e Repositories
    - Testar create com e sem artista associado
    - Testar getBySlug com cache hit e cache miss
    - Testar delete com preservacao de entidades associadas
    - _Requirements: 1.3, 1.8, 13.7_

- [x] 4. Checkpoint - Verificar estrutura base e modulo Content
  - Garantir que todos os testes passam, perguntar ao usuario se houver duvidas.

- [x] 5. Modulo Reviews: avaliacao e calculo de medias
  - [x] 5.1 Implementar Reviews/Models/ReviewDTO.php, SubRatings.php, RatingStats.php
    - Definir DTOs imutaveis com propriedades tipadas para review, sub-ratings e estatisticas
    - _Requirements: 3.1, 3.2, 3.3_

  - [x] 5.2 Implementar Reviews/Repositories/ReviewRepository.php e ReviewHistoryRepository.php
    - Implementar findById, findByUserAndMV, getForMusicVideo (paginado), countByUser
    - Implementar insert, update com snapshot automatico em mv_reviews_history antes de atualizar
    - Implementar getAggregates(mvId): COUNT, AVG(rating), AVG de cada sub-rating para status=published
    - Implementar incrementLikeCount
    - Usar prepared statements; integrar CacheManager para invalidacao
    - _Requirements: 3.3, 3.4, 3.5, 3.6, 3.8, 3.10, 12.4_

  - [x] 5.3 Implementar Reviews/Services/ReviewValidator.php
    - Validar rating no intervalo [0.0, 10.0] com precisao de uma casa decimal
    - Validar sub-ratings opcionais no mesmo intervalo quando presentes
    - Lancar ValidationException com campo identificado em caso de erro
    - _Requirements: 3.1, 3.2, 3.9_

  - [x] 5.4 Implementar Reviews/Services/RatingCalculator.php
    - Implementar recalculate(mvId): busca agregados via ReviewRepository e atualiza MusicVideoRepository
    - Calcular avg_rating e cada avg_sub_rating com round(value, 2)
    - _Requirements: 3.5, 3.6_

  - [x] 5.5 Implementar Reviews/Services/ReviewService.php
    - Implementar submit(ReviewInput, userId): valida, verifica duplicidade, insere, recalcula medias, invalida cache
    - Implementar update(reviewId, ReviewInput, userId): salva historico, atualiza, recalcula, invalida cache
    - Implementar delete(reviewId, userId): remove, recalcula, invalida cache
    - Implementar getForMusicVideo, getUserReview, recalculateAverages
    - Disparar hook mvp/review_published apos submit bem-sucedido
    - _Requirements: 3.3, 3.4, 3.5, 3.6, 3.7, 3.8, 3.10, 11.2_

  - [x] 5.6 Implementar Reviews/Controllers/ReviewRestController.php
    - Registrar rotas POST /mvp/v1/music-videos/{id}/reviews e GET /mvp/v1/music-videos/{id}/reviews
    - Implementar permission_callback verificando is_user_logged_in() para POST
    - Retornar HTTP 201 em submit, HTTP 409 em duplicidade, HTTP 422 em validacao
    - _Requirements: 3.1, 3.4, 3.9, 9.1, 9.2, 12.2_

  - [x] 5.7 Escrever property test para validacao de intervalo de rating
    - **Property 7: Validacao de Intervalo de Rating**
    - **Validates: Requirements 3.1, 3.9**

  - [x] 5.8 Escrever property test para unicidade de review por usuario e videoclipe
    - **Property 8: Unicidade de Review por Usuario e Videoclipe**
    - **Validates: Requirements 3.4**

  - [x] 5.9 Escrever property test para invariante de desnormalizacao de medias
    - **Property 9: Invariante de Desnormalizacao de Medias**
    - **Validates: Requirements 3.5, 3.6**

  - [x] 5.10 Escrever property test para auditoria de edicao de review
    - **Property 10: Auditoria de Edicao de Review**
    - **Validates: Requirements 3.8**

  - [x] 5.11 Escrever testes unitarios para ReviewService, ReviewValidator e RatingCalculator
    - Testar submit com rating valido, invalido e duplicado
    - Testar update com snapshot de historico
    - Testar recalculate com conjunto de ratings
    - _Requirements: 3.1, 3.4, 3.5, 3.8, 13.7_

- [x] 6. Modulo Social: follows, likes, comentarios e feed
  - [x] 6.1 Implementar Social/Repositories (ActivityRepository, FollowRepository, LikeRepository, CommentRepository)
    - FollowRepository: insert(followerId, followedId), delete, countFollowers, countFollowing, existsFollow
    - LikeRepository: insert, delete, countByObject, existsLike
    - CommentRepository: findById, findByObject (paginado), insert, updateStatus
    - ActivityRepository: insert, findByActor, findFeedForUser (paginado com JOIN em mv_follows)
    - Usar prepared statements em todas as queries
    - _Requirements: 4.1, 4.2, 4.5, 4.6, 4.7, 4.9, 12.4_

  - [x] 6.2 Implementar Social/Services/FollowService.php
    - Implementar follow(followerId, followedId): insere em mv_follows, dispara evento de feed
    - Implementar unfollow(followerId, followedId): remove de mv_follows
    - _Requirements: 4.1, 4.2_

  - [x] 6.3 Implementar Social/Services/LikeService.php
    - Implementar like(userId, objectType, objectId): insere em mv_likes, incrementa like_count desnormalizado
    - Implementar unlike(userId, objectType, objectId): remove de mv_likes, decrementa like_count
    - Tratar DuplicateKeyException silenciosamente no like
    - _Requirements: 4.6, 4.7, 4.8_

  - [x] 6.4 Implementar Social/Services/CommentService.php
    - Implementar post(CommentInput, userId): valida profundidade maxima de 2 niveis, insere, verifica spam
    - Implementar delete(commentId, userId): atualiza status para hidden
    - Notificar moderadores quando comentario for marcado como spam
    - _Requirements: 4.9, 4.10, 4.11_

  - [x] 6.5 Implementar Social/Services/FeedService.php e UserProfileService.php
    - FeedService: publish(actorId, actionType, objectType, objectId, targetId) - insere em mv_activity
    - FeedService: registrar listeners para hooks mvp/review_published, mvp/playlist_add, mvp/favorited, mvp/followed_user
    - UserProfileService: getProfile(userId) agregando dados de multiplos repositorios
    - _Requirements: 4.3, 4.4, 4.5, 4.12_

  - [x] 6.6 Implementar Social/Controllers (FeedRestController, UserProfileRestController)
    - Registrar GET /mvp/v1/users/{id}/feed (autenticado), GET /mvp/v1/users/{id}/profile (publico)
    - Registrar POST/DELETE /mvp/v1/users/{id}/follow (autenticado)
    - _Requirements: 4.3, 4.12, 9.1, 9.2_

  - [x] 6.7 Escrever property test para round-trip de follow/unfollow
    - **Property 11: Round-trip de Follow/Unfollow**
    - **Validates: Requirements 4.1, 4.2**

  - [x] 6.8 Escrever property test para invariante de contagem desnormalizada de likes
    - **Property 12: Invariante de Contagem Desnormalizada de Likes**
    - **Validates: Requirements 4.6, 4.7, 4.8**

  - [x] 6.9 Escrever property test para restricao de profundidade de comentarios
    - **Property 13: Restricao de Profundidade de Comentarios**
    - **Validates: Requirements 4.10**

  - [x] 6.10 Escrever testes unitarios para LikeService, CommentService e FollowService
    - Testar like/unlike com contagem desnormalizada
    - Testar comentario com profundidade maxima
    - Testar follow/unfollow
    - _Requirements: 4.1, 4.6, 4.10, 13.7_

- [x] 7. Checkpoint - Verificar modulos Reviews e Social
  - Garantir que todos os testes passam, perguntar ao usuario se houver duvidas.

- [x] 8. Modulo Playlists e Favoritos
  - [x] 8.1 Implementar Playlists/Repositories (PlaylistRepository, PlaylistItemRepository)
    - PlaylistRepository: findById, findPublicByUser, findAll (publicas), save, delete
    - PlaylistItemRepository: findByPlaylist (ordenado por position), insert, delete, updatePositions
    - Verificar unicidade de (playlist_id, music_video_id) antes de inserir
    - _Requirements: 5.1, 5.2, 5.3, 5.4_

  - [x] 8.2 Implementar Playlists/Services/PlaylistService.php
    - Implementar create(userId, title, description, visibility): cria playlist em mv_playlists
    - Implementar addItem(playlistId, mvId, userId): verifica duplicidade, insere em mv_playlist_items
    - Implementar reorder(playlistId, orderedMvIds, userId): atualiza campo position
    - Implementar delete(playlistId, userId): remove playlist e itens em cascata
    - Disparar hook mvp/playlist_add apos addItem bem-sucedido
    - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.7, 5.8_

  - [x] 8.3 Implementar logica de favoritos em Content/Services ou Playlists/Services
    - Implementar addFavorite(userId, mvId): insere em mv_favorites, dispara hook mvp/favorited
    - Implementar removeFavorite(userId, mvId): remove de mv_favorites
    - Implementar getFavorites(userId, page): retorna lista paginada ordenada por added_at DESC
    - _Requirements: 5.5, 5.6_

  - [x] 8.4 Implementar Playlists/Controllers/PlaylistRestController.php
    - Registrar GET /mvp/v1/playlists (publico), GET /mvp/v1/playlists/{id} (publico/autenticado)
    - Registrar POST /mvp/v1/playlists, PUT /mvp/v1/playlists/{id} (autenticado)
    - Verificar visibilidade privada: retornar HTTP 403 para usuarios nao-proprietarios
    - _Requirements: 5.7, 5.8, 9.1, 9.2_

  - [x] 8.5 Escrever property test para unicidade de item em playlist
    - **Property 14: Unicidade de Item em Playlist**
    - **Validates: Requirements 5.3**

  - [x] 8.6 Escrever testes unitarios para PlaylistService
    - Testar addItem com duplicidade
    - Testar reorder com posicoes validas
    - Testar visibilidade privada
    - _Requirements: 5.3, 5.4, 5.8, 13.7_

- [x] 9. Modulo UGC: contribuicoes e moderacao
  - [x] 9.1 Implementar UGC/Repositories (ContributionRepository, EntityHistoryRepository)
    - ContributionRepository: findById, findPending (paginado), findByUser, insert, updateStatus
    - EntityHistoryRepository: insert(objectType, objectId, contributionId, snapshot, createdBy)
    - _Requirements: 6.1, 6.2, 6.5_

  - [x] 9.2 Implementar UGC/Services/ContributionService.php
    - Implementar submit(userId, objectType, objectId, payload): insere com status=pending, moderator_id=null
    - Verificar se usuario tem mais de 5 rejeicoes consecutivas e sinalizar para revisao
    - _Requirements: 6.1, 6.7_

  - [x] 9.3 Implementar UGC/Services/ModerationService.php
    - Implementar approve(contributionId, moderatorId): salva snapshot em mv_entity_history, aplica payload, atualiza status
    - Implementar reject(contributionId, moderatorId, reason): atualiza status para rejected com motivo
    - Registrar acao em log de auditoria em ambos os casos
    - _Requirements: 6.3, 6.4, 6.5, 12.7_

  - [x] 9.4 Implementar UGC/Services/ReputationService.php
    - Calcular score de reputacao baseado em contribuicoes aprovadas e rejeitadas
    - Expor getScore(userId) e getHistory(userId)
    - _Requirements: 6.8_

  - [x] 9.5 Implementar UGC/Controllers/ContributionRestController.php
    - Registrar POST /mvp/v1/contributions (autenticado)
    - Registrar GET /mvp/v1/contributions (moderador)
    - Registrar POST /mvp/v1/contributions/{id}/approve e /reject (moderador)
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 9.1_

  - [x] 9.6 Escrever property test para status inicial de contribuicao UGC
    - **Property 15: Status Inicial de Contribuicao UGC**
    - **Validates: Requirements 6.1**

  - [x] 9.7 Escrever property test para aplicacao de payload UGC na aprovacao
    - **Property 16: Aplicacao de Payload UGC na Aprovacao**
    - **Validates: Requirements 6.3**

  - [x] 9.8 Escrever testes unitarios para ContributionService e ModerationService
    - Testar submit com status inicial correto
    - Testar approve com aplicacao de payload e snapshot
    - Testar reject com motivo
    - _Requirements: 6.1, 6.3, 6.4, 13.7_

- [x] 10. Modulo Embeds de Video
  - [x] 10.1 Implementar repositorio e servico de embeds
    - Criar repositorio para mv_video_embeds: findByMusicVideo, insert, updateStatus
    - Implementar validacao de external_id: YouTube (11 chars alfanumericos), Vimeo (numerico)
    - Implementar geracao de URL de embed responsiva para YouTube e Vimeo sem plugins externos
    - Marcar embed com status pending_verification quando external_id invalido
    - _Requirements: 7.1, 7.2, 7.3, 7.4, 7.5, 7.6_

  - [x] 10.2 Escrever property test para validacao de formato de external_id de embed
    - **Property 17: Validacao de Formato de External ID de Embed**
    - **Validates: Requirements 7.2**

  - [x] 10.3 Escrever testes unitarios para validacao de embeds
    - Testar external_id valido e invalido para YouTube e Vimeo
    - _Requirements: 7.2, 13.7_

- [x] 11. Checkpoint - Verificar modulos Playlists, UGC e Embeds
  - Garantir que todos os testes passam, perguntar ao usuario se houver duvidas.

- [x] 12. Modulo Ads: campanhas e rastreamento
  - [x] 12.1 Implementar Ads/Repositories (AdCampaignRepository, AdCreativeRepository, AdImpressionRepository, AdClickRepository)
    - AdCampaignRepository: findById, findActive, findExpired, updateStatus
    - AdCreativeRepository: findActiveForPosition (query com delivery_ratio), findById, incrementImpressionCount, incrementClickCount, updateStatus, pauseAllForCampaign
    - AdImpressionRepository: insert(creativeId, userId, sessionId, pageUrl)
    - AdClickRepository: insert(creativeId, userId, sessionId, destinationUrl)
    - _Requirements: 8.1, 8.2, 8.3, 8.4, 8.5, 8.6_

  - [x] 12.2 Implementar Ads/Services/AdSelectionService.php
    - Implementar selectForPosition(AdPosition, userId, sessionId): busca criativo com menor delivery_ratio via cache (TTL 60s)
    - Retornar null quando nenhum criativo ativo disponivel
    - _Requirements: 8.4, 8.10_

  - [x] 12.3 Implementar Ads/Services/ImpressionService.php
    - Implementar recordImpression: agenda registro assincrono via WP-Cron, incrementa contador desnormalizado imediatamente
    - Verificar se impression_limit foi atingido e atualizar status para exhausted
    - Implementar recordClick: insere em mv_ad_clicks, incrementa click_count
    - _Requirements: 8.5, 8.6, 8.7_

  - [x] 12.4 Implementar encerramento automatico de campanhas expiradas
    - Registrar hook mvp/daily_maintenance no Bootstrap do modulo Ads
    - Agendar evento diario com wp_schedule_event
    - Encerrar campanhas com end_date < hoje e pausar todos os criativos associados
    - _Requirements: 8.8_

  - [x] 12.5 Implementar Ads/Services/AdReportService.php e Ads/Controllers/AdAdminController.php
    - AdReportService: getCampaignReport(campaignId) com total_impressions, total_clicks, CTR, delivery_pct
    - AdAdminController: registrar paginas de admin para gerenciamento de campanhas e criativos
    - _Requirements: 8.9_

  - [x] 12.6 Implementar Ads/Controllers/AdTrackingRestController.php
    - Registrar POST /mvp/v1/ads/impression e POST /mvp/v1/ads/click
    - _Requirements: 8.5, 8.6_

  - [x] 12.7 Escrever property test para selecao de anuncio por menor entrega
    - **Property 18: Selecao de Anuncio por Menor Entrega**
    - **Validates: Requirements 8.4**

  - [x] 12.8 Escrever property test para exaustao automatica de criativo ao atingir limite
    - **Property 19: Exaustao Automatica de Criativo ao Atingir Limite**
    - **Validates: Requirements 8.7**

  - [x] 12.9 Escrever testes unitarios para AdSelectionService e ImpressionService
    - Testar selecao com multiplos criativos e delivery_ratios diferentes
    - Testar exaustao ao atingir impression_limit
    - Testar retorno null quando sem criativos disponiveis
    - _Requirements: 8.4, 8.7, 8.10, 13.7_

- [x] 13. Modulo Importer: integracao IMVDb
  - [x] 13.1 Implementar Importer/Repositories (ImportJobRepository, ImportLogRepository, IMVDbMapRepository)
    - ImportJobRepository: findNextQueued (FOR UPDATE), updateStatus, updateTotals
    - ImportLogRepository: insert(jobId, imvdbId, action, detail)
    - IMVDbMapRepository: existsByImvdbId, findInternalId, insert(imvdbId, internalMvId)
    - _Requirements: 2.4, 2.9_

  - [x] 13.2 Implementar Importer/Services/IMVDbClient.php
    - Implementar fetchVideo(externalId), searchVideos(query, page), fetchEntity(externalId)
    - Usar wp_remote_request com header IMVDB-APP-KEY
    - Integrar RateLimiter com MIN_INTERVAL_MS = 60 (1000 req/min)
    - Tratar erros HTTP 4xx/5xx: logar e retornar null
    - Implementar retry 1x com backoff de 2s em caso de timeout
    - _Requirements: 2.1, 2.5, 2.6_

  - [x] 13.3 Implementar Importer/Services/DeduplicationService.php e FieldMapper.php
    - DeduplicationService: isDuplicate(imvdbId), getInternalId(imvdbId), findEntityBySlug(slug, postType)
    - FieldMapper: mapToInternal(payload) e mapSyncableFields(payload) conforme tabela de mapeamento do design
    - Preservar campos nao-sincronizaveis (slug, dados editoriais locais)
    - _Requirements: 2.2, 2.3_

  - [x] 13.4 Implementar Importer/Services/ImportJobService.php
    - Implementar createJob(params, userId): insere em mv_import_jobs com status=queued
    - Implementar processNextJob(): seleciona job com FOR UPDATE, processa paginas de resultados
    - Para cada video: verificar deduplicacao, buscar detalhe, mapear campos, inserir ou atualizar
    - Registrar log para cada operacao (inserted, updated, skipped, error)
    - Atualizar totais e status do job ao concluir
    - Para sincronizacao incremental: usar last_sync_ts para buscar apenas registros modificados
    - _Requirements: 2.1, 2.2, 2.3, 2.4, 2.5, 2.7, 2.8_

  - [x] 13.5 Implementar Importer/Controllers/ImportAdminController.php
    - Registrar pagina de admin com dashboard de status do ultimo Import_Job
    - Exibir: data/hora inicio, fim, total processado, inserido, atualizado, ignorado, erros
    - Registrar endpoint admin-ajax para iniciar importacao manual
    - _Requirements: 2.7_

  - [x] 13.6 Escrever property test para deduplicacao de importacao IMVDb
    - **Property 4: Deduplicacao de Importacao IMVDb**
    - **Validates: Requirements 2.2**

  - [x] 13.7 Escrever property test para preservacao de campos editoriais na sincronizacao
    - **Property 5: Preservacao de Campos Editoriais na Sincronizacao**
    - **Validates: Requirements 2.3**

  - [x] 13.8 Escrever property test para continuidade de importacao em caso de erro parcial
    - **Property 6: Continuidade de Importacao em Caso de Erro Parcial**
    - **Validates: Requirements 2.5**

  - [x] 13.9 Escrever testes unitarios para ImportJobService e DeduplicationService
    - Testar deduplicacao com imvdb_id existente e novo
    - Testar mapeamento de campos sincronizaveis
    - Testar contagem de erros em lote com falhas parciais
    - _Requirements: 2.2, 2.3, 2.5, 13.7_

- [x] 14. Checkpoint - Verificar modulos Ads e Importer
  - Garantir que todos os testes passam, perguntar ao usuario se houver duvidas.

- [x] 15. Modulo REST API: middleware e formato de resposta
  - [x] 15.1 Implementar API/ResponseFactory.php
    - Implementar success(data, meta): retorna array com data, meta e errors=null
    - Implementar error(errors): retorna array com data=null, meta=null e errors
    - Implementar paginated(items, page, perPage, total): calcula total_pages e retorna resposta paginada
    - _Requirements: 9.2_

  - [x] 15.2 Implementar API/Middleware/RateLimitMiddleware.php
    - Implementar check(WP_REST_Request): verifica contador por IP usando wp_cache_get/set/incr
    - Retornar WP_Error com status 429 e retry_after quando limite de 60 req/min for excedido
    - Injetar header Retry-After via filtro rest_post_dispatch
    - _Requirements: 9.7, 9.8_

  - [x] 15.3 Implementar API/Middleware/AuthMiddleware.php e validacao de payload
    - Implementar verificacao de nonce via X-WP-Nonce para endpoints autenticados
    - Implementar filtro rest_pre_dispatch para rejeitar payloads > 1MB com HTTP 413
    - _Requirements: 9.10, 12.2, 12.8_

  - [x] 15.4 Implementar headers de cache nas respostas da REST API
    - Adicionar Cache-Control, ETag e Vary via filtro rest_post_dispatch para rotas cacheaveis
    - Implementar versionamento com headers Deprecation, Sunset e Link para versoes antigas
    - _Requirements: 9.9, 9.11_

  - [x] 15.5 Implementar endpoints de listagem com filtros e paginacao
    - Registrar GET /mvp/v1/music-videos com todos os parametros de filtragem e ordenacao do design
    - Registrar GET /mvp/v1/artists, /directors, /studios, /genres, /tags, /countries
    - Implementar suporte a per_page maximo de 100 itens
    - Retornar HTTP 404 com corpo JSON para recursos inexistentes
    - _Requirements: 9.1, 9.3, 9.4, 9.5, 9.6_

  - [x] 15.6 Escrever property test para limite de paginacao da REST API
    - **Property 20: Limite de Paginacao da REST API**
    - **Validates: Requirements 9.3**

  - [x] 15.7 Escrever property test para rate limiting da REST API por IP
    - **Property 21: Rate Limiting da REST API por IP**
    - **Validates: Requirements 9.7**

  - [x] 15.8 Escrever property test para protecao CSRF em endpoints de escrita
    - **Property 22: Protecao CSRF em Endpoints de Escrita**
    - **Validates: Requirements 12.2**

  - [x] 15.9 Escrever testes de integracao para endpoints REST
    - Testar listagem com paginacao e meta corretos
    - Testar rate limit retornando 429 apos 60 requisicoes
    - Testar rejeicao de payload > 1MB
    - _Requirements: 9.2, 9.3, 9.7, 12.8_

- [x] 16. Modulo Auth: seguranca e auditoria
  - [x] 16.1 Implementar Auth/Services/LoginRateLimiter.php e Auth/Repositories/LoginAttemptRepository.php
    - LoginAttemptRepository: findByIp, insert, incrementAttempts, setBlockedUntil, delete
    - LoginRateLimiter: check(ip) verificando blocked_until, recordFailure(ip) com bloqueio apos 5 tentativas por 15 min
    - LoginRateLimiter: clearFailures(ip) apos login bem-sucedido
    - Registrar hooks authenticate, wp_login_failed e wp_login
    - _Requirements: 12.5_

  - [x] 16.2 Implementar Auth/Services/AuditLogger.php
    - Implementar log(userId, action, objectType, objectId, context): insere em mv_audit_log
    - Registrar todas as acoes sensiveis: ugc.approved, ugc.rejected, entity.deleted, user.permission_changed, ad_campaign.created, ad_campaign.status_changed, import_job.started, import_job.completed
    - _Requirements: 12.7_

  - [x] 16.3 Implementar configuracoes de seguranca de sessao
    - Configurar cookies HttpOnly e Secure via filtros do WordPress
    - Implementar sanitizacao de inputs em todos os formularios com wp_kses_post e sanitize_text_field
    - Garantir uso de prepared statements em todos os repositorios
    - _Requirements: 12.1, 12.3, 12.4, 12.6_

  - [x] 16.4 Escrever property test para rate limiting de login por IP
    - **Property 23: Rate Limiting de Login por IP**
    - **Validates: Requirements 12.5**

  - [x] 16.5 Escrever testes unitarios para LoginRateLimiter
    - Testar bloqueio apos 5 tentativas falhas
    - Testar desbloqueio apos login bem-sucedido
    - Testar tempo de bloqueio de 15 minutos
    - _Requirements: 12.5, 13.7_

- [x] 17. Modulo i18n: internacionalizacao
  - [x] 17.1 Implementar i18n/Services/LocaleDetector.php
    - Implementar detect(): prioridade - preferencia do usuario registrado, prefixo na URL, Accept-Language header, fallback pt-BR
    - _Requirements: 10.1, 10.2_

  - [x] 17.2 Implementar i18n/Services/TranslationService.php
    - Implementar getTitle(row, locale) e getDescription(row, locale) com fallback para pt-BR
    - _Requirements: 10.6, 10.7_

  - [x] 17.3 Implementar i18n/Bootstrap.php com rewrite rules e hreflang
    - Registrar rewrite rules para /pt-br/videoclipe/{slug} e /en/music-video/{slug}
    - Implementar HreflangHelper para injetar tags hreflang no wp_head
    - Configurar arquivos .po/.mo para pt-BR e en-US
    - _Requirements: 10.3, 10.4, 10.5_

  - [x] 17.4 Escrever property test para round-trip de locale em titulos
    - (Coberto pela Property 3 na tarefa 3.8 - verificar se ja implementado)
    - _Requirements: 10.6_

  - [x] 17.5 Escrever testes unitarios para LocaleDetector e TranslationService
    - Testar deteccao de locale por Accept-Language, URL e preferencia do usuario
    - Testar fallback para pt-BR quando traducao en-US nao existe
    - _Requirements: 10.1, 10.6_

- [x] 18. Checkpoint - Verificar modulos API, Auth e i18n
  - Garantir que todos os testes passam, perguntar ao usuario se houver duvidas.

- [x] 19. Cache Layer e performance
  - [x] 19.1 Integrar CacheManager em todos os repositorios e services
    - Verificar que MusicVideoRepository usa cache-first em findBySlug e getListings
    - Verificar que ReviewService invalida grupos de cache apos submit/update/delete
    - Verificar que FeedService usa cache com TTL de 5 min para usuarios com mais de 500 follows
    - Implementar degradacao graciosamente: try/catch em todas as operacoes de cache com fallback para DB
    - _Requirements: 11.1, 11.2, 11.7_

  - [x] 19.2 Implementar lazy loading e otimizacoes de front-end
    - Adicionar atributo loading="lazy" em todas as imagens de listagem nos templates PHP
    - Configurar Vite para gerar assets com hash de conteudo no nome do arquivo
    - Configurar headers Cache-Control: max-age=31536000 para assets estaticos via .htaccess ou filtro WP
    - _Requirements: 11.5, 11.6_

- [x] 20. Front-end: templates, CSS e JavaScript
  - [x] 20.1 Implementar CSS base com design tokens e dark mode
    - Criar assets/src/css/tokens.css com todas as CSS Custom Properties do design
    - Criar assets/src/css/dark.css com overrides para dark mode via media query e data-theme
    - Implementar layout mobile-first com breakpoints: mobile < 768px, tablet 768-1199px, desktop >= 1200px
    - _Requirements: 14.1, 14.2_

  - [x] 20.2 Implementar templates PHP principais
    - Criar templates/partials/: header.php, footer.php, nav.php, music-video-card.php, artist-card.php, review-card.php, rating-stars.php, ad-slot.php
    - Criar templates/pages/: home.php, music-video-detail.php, artist-detail.php, listings.php, rankings.php, user-profile.php, playlist-detail.php, search-results.php
    - Criar templates/admin/: import-dashboard.php, ad-campaigns.php
    - Usar elemento picture com source WebP e img fallback JPEG/PNG com loading="lazy"
    - _Requirements: 14.1, 14.5, 14.7_

  - [x] 20.3 Implementar JavaScript: router SPA-like e modulos
    - Implementar assets/src/js/router.js com History API (navigate, dispatch, handleLinkClick, handlePopState)
    - Implementar assets/src/js/modules/theme.js com ThemeManager (init, toggle, persistencia em localStorage e perfil)
    - Implementar assets/src/js/utils/api.js como wrapper fetch para REST API com nonce
    - Implementar assets/src/js/modules/reviews.js, social.js, player.js, search.js, ads.js
    - _Requirements: 14.2, 14.3, 14.5_

  - [x] 20.4 Garantir acessibilidade nos elementos interativos
    - Adicionar ARIA labels, roles e live regions em botoes, formularios e regioes dinamicas
    - Garantir navegacao por teclado em todos os elementos interativos
    - _Requirements: 14.6_

- [x] 21. Integracao final e wiring de todos os modulos
  - [x] 21.1 Verificar bootstrap de todos os modulos em functions.php
    - Confirmar que todos os modulos estao registrados no array de modulos do bootstrap principal
    - Verificar que todos os hooks, CPTs, taxonomias e REST routes estao sendo registrados corretamente
    - Verificar que o Container DI resolve todas as dependencias sem erros
    - _Requirements: 13.1, 13.4_

  - [x] 21.2 Verificar integracao entre modulos
    - Confirmar que ReviewService dispara hook mvp/review_published e FeedService o escuta
    - Confirmar que PlaylistService dispara mvp/playlist_add e FeedService o escuta
    - Confirmar que LikeService atualiza like_count desnormalizado em MV, Review e Playlist
    - Confirmar que ModerationService chama AuditLogger em approve e reject
    - _Requirements: 4.4, 4.8, 12.7_

  - [x] 21.3 Configurar WP-Cron para jobs agendados
    - Registrar evento diario mvp/daily_maintenance para encerramento de campanhas
    - Registrar evento a cada 1 minuto para processamento de import jobs (ou usar Action Scheduler)
    - _Requirements: 2.8, 8.8_

  - [x] 21.4 Escrever testes de integracao end-to-end
    - Testar fluxo completo: criar MV, submeter review, verificar avg_rating atualizado
    - Testar fluxo de importacao: criar job, processar, verificar logs e deduplicacao
    - Testar fluxo de anuncio: selecionar criativo, registrar impressao, verificar exaustao
    - _Requirements: 3.5, 2.2, 8.7_

- [x] 22. Checkpoint final - Garantir que todos os testes passam
  - Garantir que todos os testes passam, perguntar ao usuario se houver duvidas.

## Notas

- Tarefas marcadas com `*` sao opcionais e podem ser puladas para um MVP mais rapido
- Cada tarefa referencia requisitos especificos para rastreabilidade
- Checkpoints garantem validacao incremental a cada conjunto de modulos
- Property tests validam invariantes universais usando a biblioteca eris/eris
- Testes unitarios validam exemplos concretos e casos de borda
- Cobertura minima: Reviews 90%, Ads 85%, UGC 85%, Social 80%, Importer 80%, Content 75%, Auth 90%, i18n 80%

## Task Dependency Graph

```json
{
  "waves": [
    {
      "id": 0,
      "tasks": ["2.1", "2.2"]
    },
    {
      "id": 1,
      "tasks": ["3.1", "5.1", "6.1", "8.1", "9.1", "12.1", "13.1", "15.1"]
    },
    {
      "id": 2,
      "tasks": ["3.2", "3.3", "3.4", "5.2", "5.3", "6.2", "6.3", "6.4", "8.2", "9.2", "10.1", "12.2", "13.2", "13.3", "15.2", "15.3", "16.1", "17.1", "17.2"]
    },
    {
      "id": 3,
      "tasks": ["3.5", "5.4", "6.5", "8.3", "9.3", "9.4", "12.3", "12.4", "13.4", "15.4", "15.5", "16.2", "16.3", "17.3"]
    },
    {
      "id": 4,
      "tasks": ["3.6", "3.7", "3.8", "5.5", "6.6", "8.4", "9.5", "12.5", "12.6", "13.5", "19.1", "20.1"]
    },
    {
      "id": 5,
      "tasks": ["3.9", "5.6", "5.7", "5.8", "5.9", "5.10", "6.7", "6.8", "6.9", "8.5", "9.6", "9.7", "10.2", "12.7", "12.8", "13.6", "13.7", "13.8", "15.6", "15.7", "15.8", "16.4", "17.4", "19.2", "20.2"]
    },
    {
      "id": 6,
      "tasks": ["5.11", "6.10", "8.6", "9.8", "10.3", "12.9", "13.9", "15.9", "16.5", "17.5", "20.3", "20.4"]
    },
    {
      "id": 7,
      "tasks": ["21.1", "21.2", "21.3"]
    },
    {
      "id": 8,
      "tasks": ["21.4"]
    }
  ]
}
```

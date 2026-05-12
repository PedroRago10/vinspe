# Design Document — Music Video Platform

## Overview

A plataforma de reviews de videoclipes musicais é um sistema social construído sobre WordPress como framework administrativo, com PHP 8.2+, MySQL 8.0 e um tema totalmente customizado. A arquitetura segue o padrão de separação estrita entre o núcleo WordPress (autenticação, admin, CPTs, taxonomias) e a lógica de negócio da plataforma (módulos PSR-4 com Repository, Service e Controller layers).

### Princípios Arquiteturais

- **WordPress como framework, não como CMS**: O WordPress provê autenticação, admin UI, hooks/filters, REST API base e gerenciamento de assets. Toda lógica de negócio vive em módulos PHP independentes.
- **Custom Tables para dados relacionais**: Entidades com relacionamentos complexos, alta frequência de escrita ou necessidade de queries SQL otimizadas usam tabelas customizadas, não `wp_postmeta`.
- **CPTs para entidades com necessidade de admin UI**: Music_Videos, Artists, Directors e Studios usam CPT para aproveitar o admin do WordPress (listagem, busca, edição, media library).
- **Repository Pattern**: Toda query SQL passa por uma classe Repository, nunca diretamente em Controllers ou Services.
- **Service Layer**: Regras de negócio vivem em Services, que orquestram Repositories e disparam eventos/hooks.
- **Dependency Injection via Container**: Um container simples resolve dependências sem framework externo pesado.
- **Cache-first reads**: Leituras de listagens e rankings passam pelo Cache_Layer antes de atingir o banco.

### Stack Tecnológica

| Camada | Tecnologia |
|---|---|
| Framework base | WordPress 6.5+ |
| Linguagem backend | PHP 8.2+ |
| Banco de dados | MySQL 8.0+ |
| Cache | Redis 7+ via wp-redis (object cache drop-in) |
| Autoloading | Composer PSR-4 |
| Testes | PHPUnit 11 + WP_Mock |
| Assets | Vite 5 (build) + vanilla JS ES2022 |
| CSS | Custom Properties + PostCSS |
| Controle de filas | WP-Cron + tabela customizada de jobs |


## Architecture

### Diagrama de Camadas

```mermaid
graph TB
    subgraph "Presentation Layer"
        TH[Theme Templates<br/>PHP + Twig-like partials]
        JS[Vanilla JS ES2022<br/>History API / SPA-like]
        CSS[CSS Custom Properties<br/>Dark Mode / Mobile-first]
    end

    subgraph "WordPress Core Layer"
        WP_AUTH[WP Authentication<br/>Sessions / Nonces / Caps]
        WP_CPT[CPT & Taxonomies<br/>music_video / artist / director / studio]
        WP_REST[WP REST API Base<br/>register_rest_route]
        WP_CRON[WP-Cron<br/>Scheduled Jobs]
        WP_CACHE[Object Cache API<br/>wp_cache_get/set]
    end

    subgraph "Application Layer — src/Modules/"
        MOD_CONTENT[Content Module<br/>MusicVideoService / ArtistService]
        MOD_IMPORT[Importer Module<br/>IMVDbClient / ImportJobService]
        MOD_REVIEWS[Reviews Module<br/>ReviewService / RatingCalculator]
        MOD_SOCIAL[Social Module<br/>FeedService / FollowService]
        MOD_UGC[UGC Module<br/>ContributionService / ModerationService]
        MOD_ADS[Ads Module<br/>AdSelectionService / ImpressionService]
        MOD_API[API Module<br/>REST Controllers v1]
        MOD_I18N[i18n Module<br/>LocaleDetector / TranslationService]
        MOD_AUTH[Auth Module<br/>LoginRateLimiter / AuditLogger]
    end

    subgraph "Data Layer"
        REPO[Repositories<br/>*Repository classes]
        CACHE_L[Cache Layer<br/>CacheManager + Redis]
        DB[(MySQL 8.0<br/>wp_* + mv_* tables)]
    end

    subgraph "External"
        IMVDB[IMVDb API<br/>https://imvdb.com/api/v1]
        YT[YouTube Embed]
        VIMEO[Vimeo Embed]
    end

    TH --> MOD_CONTENT
    TH --> MOD_REVIEWS
    TH --> MOD_SOCIAL
    JS --> WP_REST
    WP_REST --> MOD_API
    MOD_API --> MOD_CONTENT
    MOD_API --> MOD_REVIEWS
    MOD_API --> MOD_SOCIAL
    MOD_CONTENT --> REPO
    MOD_REVIEWS --> REPO
    MOD_SOCIAL --> REPO
    MOD_UGC --> REPO
    MOD_ADS --> REPO
    MOD_IMPORT --> IMVDB
    MOD_IMPORT --> REPO
    REPO --> CACHE_L
    CACHE_L --> DB
    WP_CRON --> MOD_IMPORT
    WP_AUTH --> MOD_AUTH
    WP_CACHE --> CACHE_L
    TH --> YT
    TH --> VIMEO
```

### Diagrama de Módulos e Dependências

```mermaid
graph LR
    API --> Content
    API --> Reviews
    API --> Social
    API --> Playlists
    Reviews --> Content
    Social --> Content
    Social --> Reviews
    UGC --> Content
    UGC --> Auth
    Ads --> Content
    Importer --> Content
    i18n --> Content
    Auth --> Core["WP Core"]
    Content --> Core
```

### Fluxo de Requisição HTTP (Página de Detalhe)

```mermaid
sequenceDiagram
    participant Browser
    participant WP as WordPress Router
    participant Ctrl as PageController
    participant Svc as MusicVideoService
    participant Cache as CacheManager
    participant DB as MySQL

    Browser->>WP: GET /pt-br/videoclipe/{slug}
    WP->>Ctrl: dispatch(slug)
    Ctrl->>Svc: getBySlug(slug, locale)
    Svc->>Cache: get("mv:detail:{slug}:{locale}")
    alt Cache HIT
        Cache-->>Svc: MusicVideoDTO
    else Cache MISS
        Svc->>DB: SELECT mv + relationships + avg_rating
        DB-->>Svc: raw rows
        Svc->>Cache: set("mv:detail:{slug}:{locale}", dto, 3600)
        Cache-->>Svc: MusicVideoDTO
    end
    Svc-->>Ctrl: MusicVideoDTO
    Ctrl->>Browser: render template + HTTP 200
```


## Components and Interfaces

### Estrutura de Módulos — `src/Modules/`

Cada módulo segue a estrutura interna:

```
src/Modules/{ModuleName}/
├── Bootstrap.php          # Registra hooks, CPTs, REST routes do módulo
├── Controllers/           # Recebem request (REST ou page), delegam ao Service
├── Services/              # Regras de negócio, orquestram Repositories
├── Repositories/          # Única camada de acesso ao banco
└── Models/                # DTOs e Value Objects (sem lógica de persistência)
```

#### Container de Injeção de Dependência

```php
// src/Container.php
class Container {
    private array $bindings = [];
    private array $instances = [];

    public function bind(string $abstract, callable $factory): void {
        $this->bindings[$abstract] = $factory;
    }

    public function singleton(string $abstract, callable $factory): void {
        $this->bind($abstract, function() use ($abstract, $factory) {
            if (!isset($this->instances[$abstract])) {
                $this->instances[$abstract] = $factory($this);
            }
            return $this->instances[$abstract];
        });
    }

    public function make(string $abstract): mixed {
        if (isset($this->bindings[$abstract])) {
            return ($this->bindings[$abstract])($this);
        }
        throw new \RuntimeException("No binding for {$abstract}");
    }
}
```

#### Bootstrap Principal

```php
// functions.php (tema)
$container = new Container();

// Registra módulos
$modules = [
    Modules\Content\Bootstrap::class,
    Modules\Importer\Bootstrap::class,
    Modules\Reviews\Bootstrap::class,
    Modules\Social\Bootstrap::class,
    Modules\UGC\Bootstrap::class,
    Modules\Ads\Bootstrap::class,
    Modules\API\Bootstrap::class,
    Modules\i18n\Bootstrap::class,
    Modules\Auth\Bootstrap::class,
];

foreach ($modules as $moduleClass) {
    (new $moduleClass($container))->register();
}

add_action('init', function() use ($container) {
    foreach ($modules as $moduleClass) {
        (new $moduleClass($container))->boot();
    }
});
```

### Interfaces Principais

```php
// src/Contracts/RepositoryInterface.php
interface RepositoryInterface {
    public function findById(int $id): ?object;
    public function findAll(array $criteria = [], int $page = 1, int $perPage = 20): PaginatedResult;
    public function save(object $model): int;
    public function delete(int $id): bool;
}

// src/Contracts/CacheableInterface.php
interface CacheableInterface {
    public function getCacheKey(): string;
    public function getCacheTtl(): int;
    public function getCacheGroup(): string;
}

// src/Contracts/ImportClientInterface.php
interface ImportClientInterface {
    public function fetchVideo(int|string $externalId): ?array;
    public function searchVideos(string $query, int $page = 1): array;
    public function fetchEntity(int|string $externalId): ?array;
}
```

### Módulo Content

```
src/Modules/Content/
├── Bootstrap.php
├── Controllers/
│   ├── MusicVideoPageController.php
│   ├── ArtistPageController.php
│   └── DirectorPageController.php
├── Services/
│   ├── MusicVideoService.php
│   ├── ArtistService.php
│   ├── DirectorService.php
│   └── StudioService.php
├── Repositories/
│   ├── MusicVideoRepository.php
│   ├── ArtistRepository.php
│   ├── DirectorRepository.php
│   ├── RelationshipRepository.php
│   └── CountryRepository.php
└── Models/
    ├── MusicVideoDTO.php
    ├── ArtistDTO.php
    └── RelationshipDTO.php
```

**MusicVideoService — interface pública:**

```php
class MusicVideoService {
    public function __construct(
        private MusicVideoRepository $mvRepo,
        private RelationshipRepository $relRepo,
        private CacheManager $cache,
        private AuditLogger $audit
    ) {}

    public function getBySlug(string $slug, string $locale = 'pt-BR'): ?MusicVideoDTO;
    public function getListings(ListingCriteria $criteria): PaginatedResult;
    public function getRankings(RankingCriteria $criteria): PaginatedResult;
    public function create(MusicVideoInput $input, int $userId): int;
    public function update(int $id, MusicVideoInput $input, int $userId): void;
    public function delete(int $id, int $userId): void;
    public function associateArtist(int $mvId, int $artistId, string $role): void;
    public function dissociateEntity(int $mvId, int $entityId, string $role, int $userId): void;
}
```

### Módulo Reviews

```
src/Modules/Reviews/
├── Bootstrap.php
├── Controllers/
│   └── ReviewRestController.php
├── Services/
│   ├── ReviewService.php
│   └── RatingCalculator.php
├── Repositories/
│   ├── ReviewRepository.php
│   └── ReviewHistoryRepository.php
└── Models/
    ├── ReviewDTO.php
    ├── SubRatings.php
    └── RatingStats.php
```

**ReviewService — interface pública:**

```php
class ReviewService {
    public function submit(ReviewInput $input, int $userId): ReviewDTO;
    public function update(int $reviewId, ReviewInput $input, int $userId): ReviewDTO;
    public function delete(int $reviewId, int $userId): void;
    public function getForMusicVideo(int $mvId, int $page = 1): PaginatedResult;
    public function getUserReview(int $mvId, int $userId): ?ReviewDTO;
    public function recalculateAverages(int $mvId): RatingStats;
}
```

### Módulo Importer

```
src/Modules/Importer/
├── Bootstrap.php
├── Controllers/
│   └── ImportAdminController.php
├── Services/
│   ├── ImportJobService.php
│   ├── DeduplicationService.php
│   └── FieldMapper.php
├── Repositories/
│   ├── ImportJobRepository.php
│   ├── ImportLogRepository.php
│   └── IMVDbMapRepository.php
└── Models/
    ├── ImportJob.php
    ├── ImportLog.php
    └── IMVDbVideoPayload.php
```

### Módulo Ads

```
src/Modules/Ads/
├── Bootstrap.php
├── Controllers/
│   ├── AdAdminController.php
│   └── AdTrackingRestController.php
├── Services/
│   ├── AdSelectionService.php
│   ├── ImpressionService.php
│   └── AdReportService.php
├── Repositories/
│   ├── AdCampaignRepository.php
│   ├── AdCreativeRepository.php
│   ├── AdImpressionRepository.php
│   └── AdClickRepository.php
└── Models/
    ├── AdCampaignDTO.php
    ├── AdCreativeDTO.php
    └── AdPosition.php (enum)
```


## Data Models

### Decisão CPT vs Custom Table

| Entidade | Armazenamento | Justificativa |
|---|---|---|
| Music_Video | CPT `music_video` + `mv_music_videos` | Admin UI (listagem, busca, media), metadados relacionais em custom table |
| Artist | CPT `mv_artist` | Admin UI, slugs únicos gerenciados pelo WP, imagem via media library |
| Director | CPT `mv_director` | Idem Artist |
| Studio | CPT `mv_studio` | Idem Artist |
| Genre | Taxonomia `mv_genre` | Hierarquia nativa do WP, integração com CPT queries |
| Tag | Taxonomia `mv_tag` | Tags livres, integração nativa |
| Country | `mv_countries` | Dados estáticos ISO 3166-1, sem necessidade de admin UI complexo |
| Review | `mv_reviews` | Alta frequência de escrita, queries complexas de agregação, sem necessidade de admin WP |
| Relationship | `mv_relationships` | Dados relacionais M:N, queries JOIN frequentes |
| Follow | `mv_follows` | Alta frequência de escrita/leitura, queries de feed |
| Activity | `mv_activity` | Append-only, alto volume, queries por follower |
| Like | `mv_likes` | Alta frequência, queries de contagem |
| Comment | `mv_comments` | Estrutura aninhada, moderação, sem necessidade de WP comments |
| Playlist | `mv_playlists` + `mv_playlist_items` | Dados do usuário, reordenação, sem necessidade de admin WP |
| Favorite | `mv_favorites` | Simples, alta frequência |
| UGC Contribution | `mv_contributions` | Workflow de moderação, payload JSON |
| Video Embed | `mv_video_embeds` | Múltiplos por MV, validação de provider |
| Ad Campaign | `mv_ad_campaigns` | Gerenciado via admin customizado |
| Ad Creative | `mv_ad_creatives` | Relacionado a campaign, limites de impressão |
| Ad Impression | `mv_ad_impressions` | Append-only, alto volume |
| Ad Click | `mv_ad_clicks` | Append-only |
| Import Job | `mv_import_jobs` | Controle de fila e status |
| Import Log | `mv_import_logs` | Append-only, auditoria |
| IMVDb Map | `mv_imvdb_map` | Mapeamento de IDs externos |

---

### DDL Completo — Custom Tables

#### `mv_music_videos` — Metadados estendidos do CPT

```sql
CREATE TABLE mv_music_videos (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id         BIGINT UNSIGNED NOT NULL,          -- FK para wp_posts.ID
    imvdb_id        BIGINT UNSIGNED NULL,              -- ID externo IMVDb
    slug            VARCHAR(200) NOT NULL,
    release_year    SMALLINT UNSIGNED NULL,
    duration_sec    SMALLINT UNSIGNED NULL,
    aspect_ratio    VARCHAR(10) NULL,                  -- ex: "16:9"
    -- Campos desnormalizados para leitura eficiente
    avg_rating      DECIMAL(4,2) NOT NULL DEFAULT 0.00,
    rating_count    INT UNSIGNED NOT NULL DEFAULT 0,
    avg_direction   DECIMAL(4,2) NULL,
    avg_photography DECIMAL(4,2) NULL,
    avg_music       DECIMAL(4,2) NULL,
    avg_editing     DECIMAL(4,2) NULL,
    avg_creativity  DECIMAL(4,2) NULL,
    like_count      INT UNSIGNED NOT NULL DEFAULT 0,
    -- Thumbnails (URLs do IMVDb ou media library)
    thumb_original  VARCHAR(500) NULL,
    thumb_large     VARCHAR(500) NULL,
    thumb_banner    VARCHAR(500) NULL,
    thumb_thumb     VARCHAR(500) NULL,
    -- i18n: títulos e descrições por locale
    title_pt_br     VARCHAR(500) NULL,
    title_en_us     VARCHAR(500) NULL,
    description_pt_br TEXT NULL,
    description_en_us TEXT NULL,
    -- Controle
    is_verified     TINYINT(1) NOT NULL DEFAULT 0,
    status          ENUM('published','draft','pending') NOT NULL DEFAULT 'draft',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_post_id (post_id),
    UNIQUE KEY uq_slug (slug),
    KEY idx_imvdb_id (imvdb_id),
    KEY idx_release_year (release_year),
    KEY idx_avg_rating (avg_rating),
    KEY idx_status_rating (status, avg_rating),
    CONSTRAINT fk_mv_post FOREIGN KEY (post_id) REFERENCES wp_posts (ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_relationships` — Relacionamentos M:N entre entidades

```sql
CREATE TABLE mv_relationships (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    music_video_id  BIGINT UNSIGNED NOT NULL,
    entity_post_id  BIGINT UNSIGNED NOT NULL,          -- post_id do Artist/Director/Studio
    entity_type     ENUM('artist','director','studio','featured_artist') NOT NULL,
    role_notes      VARCHAR(255) NULL,                 -- ex: "feat.", "co-director"
    sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mv_entity_type (music_video_id, entity_post_id, entity_type),
    KEY idx_entity_post (entity_post_id),
    KEY idx_mv_type (music_video_id, entity_type),
    CONSTRAINT fk_rel_mv FOREIGN KEY (music_video_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE,
    CONSTRAINT fk_rel_entity FOREIGN KEY (entity_post_id) REFERENCES wp_posts (ID) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_countries` — Países ISO 3166-1

```sql
CREATE TABLE mv_countries (
    code            CHAR(2) NOT NULL,                  -- ISO 3166-1 alpha-2
    name_pt_br      VARCHAR(100) NOT NULL,
    name_en_us      VARCHAR(100) NOT NULL,
    flag_emoji      CHAR(4) NULL,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de relacionamento MV <-> Country
CREATE TABLE mv_music_video_countries (
    music_video_id  BIGINT UNSIGNED NOT NULL,
    country_code    CHAR(2) NOT NULL,
    PRIMARY KEY (music_video_id, country_code),
    CONSTRAINT fk_mvc_mv FOREIGN KEY (music_video_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE,
    CONSTRAINT fk_mvc_country FOREIGN KEY (country_code) REFERENCES mv_countries (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_reviews` — Avaliações de usuários

```sql
CREATE TABLE mv_reviews (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    music_video_id  BIGINT UNSIGNED NOT NULL,
    rating          DECIMAL(3,1) NOT NULL,             -- 0.0 a 10.0
    -- Sub-ratings opcionais
    rating_direction    DECIMAL(3,1) NULL,
    rating_photography  DECIMAL(3,1) NULL,
    rating_music        DECIMAL(3,1) NULL,
    rating_editing      DECIMAL(3,1) NULL,
    rating_creativity   DECIMAL(3,1) NULL,
    review_text     TEXT NULL,
    like_count      INT UNSIGNED NOT NULL DEFAULT 0,
    status          ENUM('published','hidden','pending') NOT NULL DEFAULT 'published',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_mv (user_id, music_video_id),
    KEY idx_mv_rating (music_video_id, rating),
    KEY idx_mv_created (music_video_id, created_at),
    KEY idx_user_id (user_id),
    CONSTRAINT fk_rev_user FOREIGN KEY (user_id) REFERENCES wp_users (ID) ON DELETE CASCADE,
    CONSTRAINT fk_rev_mv FOREIGN KEY (music_video_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE,
    CONSTRAINT chk_rating CHECK (rating >= 0.0 AND rating <= 10.0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_reviews_history` — Histórico de edições de reviews

```sql
CREATE TABLE mv_reviews_history (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    review_id       BIGINT UNSIGNED NOT NULL,
    user_id         BIGINT UNSIGNED NOT NULL,
    music_video_id  BIGINT UNSIGNED NOT NULL,
    rating          DECIMAL(3,1) NOT NULL,
    rating_direction    DECIMAL(3,1) NULL,
    rating_photography  DECIMAL(3,1) NULL,
    rating_music        DECIMAL(3,1) NULL,
    rating_editing      DECIMAL(3,1) NULL,
    rating_creativity   DECIMAL(3,1) NULL,
    review_text     TEXT NULL,
    snapshot_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_review_id (review_id),
    CONSTRAINT fk_revh_review FOREIGN KEY (review_id) REFERENCES mv_reviews (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_follows` — Relacionamentos de seguir

```sql
CREATE TABLE mv_follows (
    follower_id     BIGINT UNSIGNED NOT NULL,
    followed_id     BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (follower_id, followed_id),
    KEY idx_followed (followed_id),
    CONSTRAINT fk_fol_follower FOREIGN KEY (follower_id) REFERENCES wp_users (ID) ON DELETE CASCADE,
    CONSTRAINT fk_fol_followed FOREIGN KEY (followed_id) REFERENCES wp_users (ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_activity` — Feed de atividade

```sql
CREATE TABLE mv_activity (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id        BIGINT UNSIGNED NOT NULL,
    action_type     ENUM('review_published','playlist_add','favorited','followed_user') NOT NULL,
    object_type     ENUM('music_video','review','playlist','user') NOT NULL,
    object_id       BIGINT UNSIGNED NOT NULL,
    target_id       BIGINT UNSIGNED NULL,              -- ex: user seguido
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_actor_created (actor_id, created_at),
    KEY idx_object (object_type, object_id),
    CONSTRAINT fk_act_actor FOREIGN KEY (actor_id) REFERENCES wp_users (ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_likes` — Curtidas

```sql
CREATE TABLE mv_likes (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    object_type     ENUM('music_video','review','playlist') NOT NULL,
    object_id       BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_object (user_id, object_type, object_id),
    KEY idx_object (object_type, object_id),
    CONSTRAINT fk_like_user FOREIGN KEY (user_id) REFERENCES wp_users (ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_comments` — Comentários aninhados

```sql
CREATE TABLE mv_comments (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    object_type     ENUM('music_video','review') NOT NULL,
    object_id       BIGINT UNSIGNED NOT NULL,
    parent_id       BIGINT UNSIGNED NULL,              -- NULL = raiz; profundidade máx 2
    comment_text    TEXT NOT NULL,
    status          ENUM('published','hidden','spam','pending') NOT NULL DEFAULT 'published',
    like_count      INT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_object (object_type, object_id, status),
    KEY idx_parent (parent_id),
    KEY idx_user (user_id),
    CONSTRAINT fk_cmt_user FOREIGN KEY (user_id) REFERENCES wp_users (ID) ON DELETE CASCADE,
    CONSTRAINT fk_cmt_parent FOREIGN KEY (parent_id) REFERENCES mv_comments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_playlists` e `mv_playlist_items`

```sql
CREATE TABLE mv_playlists (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    title           VARCHAR(255) NOT NULL,
    description     TEXT NULL,
    visibility      ENUM('public','private') NOT NULL DEFAULT 'public',
    thumbnail_url   VARCHAR(500) NULL,
    like_count      INT UNSIGNED NOT NULL DEFAULT 0,
    item_count      INT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_visibility (user_id, visibility),
    KEY idx_visibility_created (visibility, created_at),
    CONSTRAINT fk_pl_user FOREIGN KEY (user_id) REFERENCES wp_users (ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mv_playlist_items (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    playlist_id     BIGINT UNSIGNED NOT NULL,
    music_video_id  BIGINT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    added_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_playlist_mv (playlist_id, music_video_id),
    KEY idx_playlist_position (playlist_id, position),
    CONSTRAINT fk_pli_playlist FOREIGN KEY (playlist_id) REFERENCES mv_playlists (id) ON DELETE CASCADE,
    CONSTRAINT fk_pli_mv FOREIGN KEY (music_video_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_favorites`

```sql
CREATE TABLE mv_favorites (
    user_id         BIGINT UNSIGNED NOT NULL,
    music_video_id  BIGINT UNSIGNED NOT NULL,
    added_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, music_video_id),
    KEY idx_user_added (user_id, added_at),
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES wp_users (ID) ON DELETE CASCADE,
    CONSTRAINT fk_fav_mv FOREIGN KEY (music_video_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_video_embeds`

```sql
CREATE TABLE mv_video_embeds (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    music_video_id  BIGINT UNSIGNED NOT NULL,
    provider        ENUM('youtube','vimeo') NOT NULL,
    external_id     VARCHAR(50) NOT NULL,
    embed_type      ENUM('official','trailer','backstage','interview','live') NOT NULL DEFAULT 'official',
    language        CHAR(5) NULL,                      -- ex: 'pt-BR', 'en-US'
    is_primary      TINYINT(1) NOT NULL DEFAULT 0,
    status          ENUM('active','inactive','pending_verification') NOT NULL DEFAULT 'active',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mv_provider_ext (music_video_id, provider, external_id),
    KEY idx_mv_status (music_video_id, status),
    CONSTRAINT fk_emb_mv FOREIGN KEY (music_video_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_contributions` — UGC

```sql
CREATE TABLE mv_contributions (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    object_type     ENUM('music_video','artist','director','studio') NOT NULL,
    object_id       BIGINT UNSIGNED NULL,              -- NULL para criações novas
    payload         JSON NOT NULL,
    status          ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    moderator_id    BIGINT UNSIGNED NULL,
    rejection_reason TEXT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at     DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_status_created (status, created_at),
    KEY idx_user (user_id),
    CONSTRAINT fk_contrib_user FOREIGN KEY (user_id) REFERENCES wp_users (ID) ON DELETE CASCADE,
    CONSTRAINT fk_contrib_mod FOREIGN KEY (moderator_id) REFERENCES wp_users (ID) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_entity_history` — Histórico de entidades editadas via UGC

```sql
CREATE TABLE mv_entity_history (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    object_type     ENUM('music_video','artist','director','studio') NOT NULL,
    object_id       BIGINT UNSIGNED NOT NULL,
    contribution_id BIGINT UNSIGNED NULL,
    snapshot        JSON NOT NULL,
    created_by      BIGINT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_object (object_type, object_id),
    CONSTRAINT fk_eh_contrib FOREIGN KEY (contribution_id) REFERENCES mv_contributions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### Tabelas de Anúncios

```sql
CREATE TABLE mv_ad_campaigns (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title           VARCHAR(255) NOT NULL,
    advertiser      VARCHAR(255) NOT NULL,
    start_date      DATE NOT NULL,
    end_date        DATE NOT NULL,
    status          ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
    budget          DECIMAL(10,2) NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_status_dates (status, start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mv_ad_creatives (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    campaign_id     BIGINT UNSIGNED NOT NULL,
    position        ENUM('home_top','home_mid','sidebar','feed_inline','between_lists',
                         'mobile_sticky','header','footer') NOT NULL,
    creative_type   ENUM('image','html') NOT NULL,
    content         TEXT NOT NULL,                     -- URL da imagem ou HTML snippet
    destination_url VARCHAR(500) NULL,
    impression_limit INT UNSIGNED NULL,                -- NULL = sem limite
    click_limit     INT UNSIGNED NULL,
    impression_count INT UNSIGNED NOT NULL DEFAULT 0,
    click_count     INT UNSIGNED NOT NULL DEFAULT 0,
    status          ENUM('active','paused','exhausted') NOT NULL DEFAULT 'active',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_position_status (position, status),
    KEY idx_campaign (campaign_id),
    CONSTRAINT fk_cre_campaign FOREIGN KEY (campaign_id) REFERENCES mv_ad_campaigns (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mv_ad_impressions (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    creative_id     BIGINT UNSIGNED NOT NULL,
    user_id         BIGINT UNSIGNED NULL,
    session_id      VARCHAR(64) NOT NULL,
    page_url        VARCHAR(500) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_creative_created (creative_id, created_at),
    KEY idx_session (session_id),
    CONSTRAINT fk_imp_creative FOREIGN KEY (creative_id) REFERENCES mv_ad_creatives (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mv_ad_clicks (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    creative_id     BIGINT UNSIGNED NOT NULL,
    user_id         BIGINT UNSIGNED NULL,
    session_id      VARCHAR(64) NOT NULL,
    destination_url VARCHAR(500) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_creative_created (creative_id, created_at),
    CONSTRAINT fk_clk_creative FOREIGN KEY (creative_id) REFERENCES mv_ad_creatives (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### Tabelas de Importação IMVDb

```sql
CREATE TABLE mv_import_jobs (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_type        ENUM('manual','scheduled_full','scheduled_incremental') NOT NULL,
    status          ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
    query_params    JSON NULL,                         -- parâmetros da busca
    last_sync_ts    DATETIME NULL,                     -- para sincronização incremental
    total_queued    INT UNSIGNED NOT NULL DEFAULT 0,
    total_inserted  INT UNSIGNED NOT NULL DEFAULT 0,
    total_updated   INT UNSIGNED NOT NULL DEFAULT 0,
    total_skipped   INT UNSIGNED NOT NULL DEFAULT 0,
    total_errors    INT UNSIGNED NOT NULL DEFAULT 0,
    started_at      DATETIME NULL,
    completed_at    DATETIME NULL,
    created_by      BIGINT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_status (status),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mv_import_logs (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id          BIGINT UNSIGNED NOT NULL,
    imvdb_id        BIGINT UNSIGNED NOT NULL,
    action          ENUM('inserted','updated','skipped','error') NOT NULL,
    detail          TEXT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_job_action (job_id, action),
    CONSTRAINT fk_log_job FOREIGN KEY (job_id) REFERENCES mv_import_jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mv_imvdb_map (
    imvdb_id        BIGINT UNSIGNED NOT NULL,
    internal_mv_id  BIGINT UNSIGNED NOT NULL,
    last_synced_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (imvdb_id),
    UNIQUE KEY uq_internal (internal_mv_id),
    CONSTRAINT fk_map_mv FOREIGN KEY (internal_mv_id) REFERENCES mv_music_videos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_login_attempts` — Rate limiting de login

```sql
CREATE TABLE mv_login_attempts (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address      VARCHAR(45) NOT NULL,              -- suporta IPv6
    attempt_count   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    blocked_until   DATETIME NULL,
    last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ip (ip_address),
    KEY idx_blocked (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### `mv_audit_log` — Log de auditoria administrativa

```sql
CREATE TABLE mv_audit_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    action          VARCHAR(100) NOT NULL,             -- ex: 'ugc.approved', 'entity.deleted'
    object_type     VARCHAR(50) NULL,
    object_id       BIGINT UNSIGNED NULL,
    context         JSON NULL,                         -- dados adicionais
    ip_address      VARCHAR(45) NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_action (user_id, action),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```


## Integração IMVDb

### Visão Geral da Integração

A IMVDb API (https://imvdb.com/api/v1) é a fonte primária de dados para importação de videoclipes. O rate limit é de **1.000 chamadas/minuto**. A autenticação é feita via header `IMVDB-APP-KEY`.

### Fluxo de Importação

```mermaid
sequenceDiagram
    participant Admin
    participant ImportCtrl as ImportAdminController
    participant JobSvc as ImportJobService
    participant Queue as mv_import_jobs
    participant Cron as WP-Cron
    participant IMVDb as IMVDb API
    participant Dedup as DeduplicationService
    participant Mapper as FieldMapper
    participant DB as MySQL

    Admin->>ImportCtrl: POST /wp-admin/admin-ajax.php (start_import)
    ImportCtrl->>JobSvc: createJob(params)
    JobSvc->>Queue: INSERT job (status=queued)
    JobSvc-->>Admin: job_id

    Cron->>JobSvc: processNextJob() [a cada 1 min]
    JobSvc->>Queue: SELECT job WHERE status=queued LIMIT 1 FOR UPDATE
    JobSvc->>Queue: UPDATE status=running, started_at=NOW()

    loop Para cada página de resultados
        JobSvc->>IMVDb: GET /api/v1/search/videos?q=...&page=N
        IMVDb-->>JobSvc: {results: [...]}
        loop Para cada vídeo
            JobSvc->>Dedup: isDuplicate(imvdb_id)
            Dedup->>DB: SELECT FROM mv_imvdb_map WHERE imvdb_id=?
            alt Novo registro
                JobSvc->>IMVDb: GET /api/v1/video/{id}?include=credits,sources,countries
                IMVDb-->>JobSvc: video detail
                JobSvc->>Mapper: mapToInternal(payload)
                Mapper-->>JobSvc: MusicVideoInput
                JobSvc->>DB: INSERT mv_music_videos + relationships + embeds
                JobSvc->>DB: INSERT mv_imvdb_map
                JobSvc->>DB: INSERT mv_import_logs (action=inserted)
            else Registro existente (update)
                JobSvc->>IMVDb: GET /api/v1/video/{id}?include=credits,sources
                JobSvc->>Mapper: mapSyncableFields(payload)
                JobSvc->>DB: UPDATE mv_music_videos (campos sincronizáveis)
                JobSvc->>DB: INSERT mv_import_logs (action=updated)
            end
        end
        Note over JobSvc: sleep(60ms) para respeitar rate limit
    end

    JobSvc->>Queue: UPDATE status=completed, completed_at=NOW(), totals
```

### IMVDbClient

```php
// src/Modules/Importer/Services/IMVDbClient.php
class IMVDbClient implements ImportClientInterface {
    private const BASE_URL = 'https://imvdb.com/api/v1';
    private const MIN_INTERVAL_MS = 60;   // 1000 req/min = 60ms entre requests

    public function __construct(
        private string $appKey,
        private RateLimiter $rateLimiter,
        private LoggerInterface $logger
    ) {}

    public function fetchVideo(int|string $externalId): ?array {
        $this->rateLimiter->throttle(self::MIN_INTERVAL_MS);
        $url = self::BASE_URL . "/video/{$externalId}?include=credits,sources,countries,featured";
        $response = $this->request('GET', $url);
        return $response;
    }

    public function searchVideos(string $query, int $page = 1): array {
        $this->rateLimiter->throttle(self::MIN_INTERVAL_MS);
        $url = self::BASE_URL . '/search/videos?' . http_build_query([
            'q'        => $query,
            'page'     => $page,
            'per_page' => 50,
        ]);
        return $this->request('GET', $url) ?? [];
    }

    private function request(string $method, string $url): ?array {
        $response = wp_remote_request($url, [
            'method'  => $method,
            'headers' => ['IMVDB-APP-KEY' => $this->appKey],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('IMVDb request failed', ['url' => $url, 'error' => $response->get_error_message()]);
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code >= 400) {
            $this->logger->warning('IMVDb HTTP error', ['url' => $url, 'code' => $code]);
            return null;
        }

        return json_decode(wp_remote_retrieve_body($response), true);
    }
}
```

### Mapeamento de Campos IMVDb → Interno

| Campo IMVDb | Campo Interno | Sincronizável | Notas |
|---|---|---|---|
| `id` | `mv_imvdb_map.imvdb_id` | — | Chave de deduplicação |
| `song_title` | `mv_music_videos.title_en_us` | ✓ | Fallback para pt-BR se não houver tradução |
| `year` | `mv_music_videos.release_year` | ✓ | |
| `image.o` | `mv_music_videos.thumb_original` | ✓ | |
| `image.l` | `mv_music_videos.thumb_large` | ✓ | |
| `image.b` | `mv_music_videos.thumb_banner` | ✓ | |
| `image.t` | `mv_music_videos.thumb_thumb` | ✓ | |
| `artists[].slug` | `mv_relationships` (type=artist) | ✓ | Cria CPT Artist se não existir |
| `credits.crew[dir]` | `mv_relationships` (type=director) | ✓ | Cria CPT Director se não existir |
| `credits.crew[prod]` | `mv_relationships` (type=studio) | ✓ | Cria CPT Studio se não existir |
| `sources[youtube]` | `mv_video_embeds` (provider=youtube) | ✓ | |
| `sources[vimeo]` | `mv_video_embeds` (provider=vimeo) | ✓ | |
| `countries[].code` | `mv_music_video_countries` | ✓ | |
| `aspect_ratio` | `mv_music_videos.aspect_ratio` | ✓ | |
| `song_slug` | `mv_music_videos.slug` | ✗ | Slug imutável após criação |

### Deduplicação

```php
class DeduplicationService {
    public function isDuplicate(int $imvdbId): bool {
        return $this->imvdbMapRepo->existsByImvdbId($imvdbId);
    }

    public function getInternalId(int $imvdbId): ?int {
        return $this->imvdbMapRepo->findInternalId($imvdbId);
    }

    // Verifica duplicação por slug para entidades (Artist, Director)
    public function findEntityBySlug(string $slug, string $postType): ?int {
        return $this->entityRepo->findPostIdBySlug($slug, $postType);
    }
}
```

### Rate Limiter

```php
class RateLimiter {
    private float $lastRequestTime = 0.0;

    public function throttle(int $minIntervalMs): void {
        $now = microtime(true) * 1000;
        $elapsed = $now - $this->lastRequestTime;
        if ($elapsed < $minIntervalMs) {
            usleep((int)(($minIntervalMs - $elapsed) * 1000));
        }
        $this->lastRequestTime = microtime(true) * 1000;
    }
}
```


## Sistema de Avaliações

### Fluxo de Submissão de Review

```mermaid
sequenceDiagram
    participant User
    participant ReviewCtrl as ReviewRestController
    participant ReviewSvc as ReviewService
    participant Validator
    participant ReviewRepo as ReviewRepository
    participant HistRepo as ReviewHistoryRepository
    participant Calculator as RatingCalculator
    participant MVRepo as MusicVideoRepository
    participant Cache as CacheManager

    User->>ReviewCtrl: POST /wp-json/mvp/v1/reviews
    ReviewCtrl->>Validator: validate(input)
    alt Validação falha
        Validator-->>ReviewCtrl: ValidationException
        ReviewCtrl-->>User: HTTP 422 + errors
    end
    ReviewCtrl->>ReviewSvc: submit(input, userId)
    ReviewSvc->>ReviewRepo: findByUserAndMV(userId, mvId)
    alt Review já existe
        ReviewSvc-->>ReviewCtrl: DuplicateReviewException
        ReviewCtrl-->>User: HTTP 409 + error
    end
    ReviewSvc->>ReviewRepo: insert(review)
    ReviewSvc->>Calculator: recalculate(mvId)
    Calculator->>ReviewRepo: getAggregates(mvId)
    ReviewRepo-->>Calculator: {avg, count, sub_avgs}
    Calculator->>MVRepo: updateDenormalized(mvId, stats)
    ReviewSvc->>Cache: invalidateGroup("mv:ratings:{mvId}")
    ReviewSvc->>Cache: invalidateGroup("mv:detail:{slug}")
    ReviewSvc-->>ReviewCtrl: ReviewDTO
    ReviewCtrl-->>User: HTTP 201 + ReviewDTO
```

### RatingCalculator

```php
class RatingCalculator {
    public function recalculate(int $mvId): RatingStats {
        $aggregates = $this->reviewRepo->getAggregates($mvId);

        // Query SQL executada pelo Repository:
        // SELECT
        //   COUNT(*) as count,
        //   AVG(rating) as avg_rating,
        //   AVG(rating_direction) as avg_direction,
        //   AVG(rating_photography) as avg_photography,
        //   AVG(rating_music) as avg_music,
        //   AVG(rating_editing) as avg_editing,
        //   AVG(rating_creativity) as avg_creativity
        // FROM mv_reviews
        // WHERE music_video_id = ? AND status = 'published'

        $stats = new RatingStats(
            count:          $aggregates['count'],
            avgRating:      round((float)$aggregates['avg_rating'], 2),
            avgDirection:   $aggregates['avg_direction'] ? round((float)$aggregates['avg_direction'], 2) : null,
            avgPhotography: $aggregates['avg_photography'] ? round((float)$aggregates['avg_photography'], 2) : null,
            avgMusic:       $aggregates['avg_music'] ? round((float)$aggregates['avg_music'], 2) : null,
            avgEditing:     $aggregates['avg_editing'] ? round((float)$aggregates['avg_editing'], 2) : null,
            avgCreativity:  $aggregates['avg_creativity'] ? round((float)$aggregates['avg_creativity'], 2) : null,
        );

        $this->mvRepo->updateDenormalized($mvId, $stats);
        return $stats;
    }
}
```

### Lógica de Ranking

Rankings são calculados via query SQL com índices compostos. Não há tabela de ranking materializada — os índices em `(status, avg_rating)` e `(status, release_year)` tornam as queries suficientemente rápidas para até ~1M de registros.

```sql
-- Ranking geral
SELECT mv.id, mv.slug, mv.title_pt_br, mv.avg_rating, mv.rating_count
FROM mv_music_videos mv
WHERE mv.status = 'published' AND mv.rating_count >= 5
ORDER BY mv.avg_rating DESC, mv.rating_count DESC
LIMIT 20 OFFSET 0;

-- Ranking por gênero (via taxonomia WP)
SELECT mv.id, mv.slug, mv.avg_rating, mv.rating_count
FROM mv_music_videos mv
INNER JOIN wp_term_relationships tr ON tr.object_id = mv.post_id
INNER JOIN wp_term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
    AND tt.taxonomy = 'mv_genre'
INNER JOIN wp_terms t ON t.term_id = tt.term_id AND t.slug = ?
WHERE mv.status = 'published' AND mv.rating_count >= 5
ORDER BY mv.avg_rating DESC
LIMIT 20;

-- Ranking por artista
SELECT mv.id, mv.slug, mv.avg_rating, mv.rating_count
FROM mv_music_videos mv
INNER JOIN mv_relationships rel ON rel.music_video_id = mv.id
    AND rel.entity_type = 'artist'
INNER JOIN wp_posts p ON p.ID = rel.entity_post_id AND p.post_name = ?
WHERE mv.status = 'published'
ORDER BY mv.avg_rating DESC
LIMIT 20;
```

### Validação de Rating

```php
class ReviewValidator {
    public function validate(array $input): void {
        $errors = [];

        $rating = $input['rating'] ?? null;
        if ($rating === null || !is_numeric($rating)) {
            $errors['rating'] = 'Rating é obrigatório e deve ser numérico.';
        } elseif ((float)$rating < 0.0 || (float)$rating > 10.0) {
            $errors['rating'] = 'Rating deve estar entre 0.0 e 10.0.';
        }

        $subFields = ['rating_direction','rating_photography','rating_music','rating_editing','rating_creativity'];
        foreach ($subFields as $field) {
            if (isset($input[$field])) {
                $val = (float)$input[$field];
                if ($val < 0.0 || $val > 10.0) {
                    $errors[$field] = "{$field} deve estar entre 0.0 e 10.0.";
                }
            }
        }

        if (!empty($errors)) {
            throw new ValidationException($errors);
        }
    }
}
```


## Sistema Social

### Feed de Atividade

O feed é gerado por query direta na tabela `mv_activity`, filtrando pelos `followed_id` do usuário. Para usuários com muitos follows (>500), o resultado é cacheado por 5 minutos.

```sql
-- Feed de atividade paginado
SELECT
    a.id, a.actor_id, a.action_type, a.object_type, a.object_id, a.target_id, a.created_at,
    u.display_name AS actor_name, u.user_email AS actor_email
FROM mv_activity a
INNER JOIN mv_follows f ON f.followed_id = a.actor_id AND f.follower_id = ?
INNER JOIN wp_users u ON u.ID = a.actor_id
ORDER BY a.created_at DESC
LIMIT 20 OFFSET ?;
```

**Índice composto necessário:** `KEY idx_actor_created (actor_id, created_at)` — já definido no DDL.

### Publicação de Eventos no Feed

```php
class FeedService {
    public function publish(int $actorId, string $actionType, string $objectType, int $objectId, ?int $targetId = null): void {
        $this->activityRepo->insert([
            'actor_id'    => $actorId,
            'action_type' => $actionType,
            'object_type' => $objectType,
            'object_id'   => $objectId,
            'target_id'   => $targetId,
        ]);
        // Invalida cache de feed de todos os followers do actor
        // (lazy invalidation: TTL curto de 5min é suficiente)
    }
}
```

Eventos são publicados via hooks do WordPress:

```php
// No ReviewService::submit()
do_action('mvp/review_published', $userId, $reviewId, $mvId);

// No FeedService (listener)
add_action('mvp/review_published', function($userId, $reviewId, $mvId) use ($feedService) {
    $feedService->publish($userId, 'review_published', 'review', $reviewId, $mvId);
}, 10, 3);
```

### Likes — Contagem Desnormalizada

```php
class LikeService {
    public function like(int $userId, string $objectType, int $objectId): void {
        // Verifica se já curtiu (UNIQUE KEY garante idempotência no DB)
        try {
            $this->likeRepo->insert($userId, $objectType, $objectId);
            $this->incrementLikeCount($objectType, $objectId);
        } catch (DuplicateKeyException) {
            // Já curtiu — silencioso
        }
    }

    public function unlike(int $userId, string $objectType, int $objectId): void {
        $deleted = $this->likeRepo->delete($userId, $objectType, $objectId);
        if ($deleted) {
            $this->decrementLikeCount($objectType, $objectId);
        }
    }

    private function incrementLikeCount(string $objectType, int $objectId): void {
        match($objectType) {
            'music_video' => $this->mvRepo->incrementLikeCount($objectId),
            'review'      => $this->reviewRepo->incrementLikeCount($objectId),
            'playlist'    => $this->playlistRepo->incrementLikeCount($objectId),
        };
    }
}
```

### Comentários Aninhados (Profundidade Máx. 2)

```php
class CommentService {
    public function post(CommentInput $input, int $userId): CommentDTO {
        // Valida profundidade máxima
        if ($input->parentId !== null) {
            $parent = $this->commentRepo->findById($input->parentId);
            if ($parent === null) {
                throw new NotFoundException('Comentário pai não encontrado.');
            }
            if ($parent->parentId !== null) {
                throw new ValidationException(['parent_id' => 'Profundidade máxima de 2 níveis atingida.']);
            }
        }

        $commentId = $this->commentRepo->insert([
            'user_id'     => $userId,
            'object_type' => $input->objectType,
            'object_id'   => $input->objectId,
            'parent_id'   => $input->parentId,
            'comment_text'=> wp_kses_post($input->text),
            'status'      => 'published',
        ]);

        // Verifica spam (integração com Akismet ou regra simples de palavras)
        if ($this->spamDetector->isSpam($input->text)) {
            $this->commentRepo->updateStatus($commentId, 'spam');
            $this->notifyModerators($commentId);
        }

        return $this->commentRepo->findById($commentId);
    }
}
```

### Perfil Público do Usuário

```php
class UserProfileService {
    public function getProfile(int $userId): UserProfileDTO {
        return new UserProfileDTO(
            user:           $this->userRepo->findById($userId),
            reviewCount:    $this->reviewRepo->countByUser($userId),
            followerCount:  $this->followRepo->countFollowers($userId),
            followingCount: $this->followRepo->countFollowing($userId),
            publicPlaylists:$this->playlistRepo->findPublicByUser($userId, limit: 5),
            recentActivity: $this->activityRepo->findByActor($userId, limit: 10),
        );
    }
}
```


## Sistema de Anúncios

### Seleção de Criativos

A seleção prioriza campanhas com **menor percentual de entrega** (impression_count / impression_limit), garantindo distribuição uniforme entre campanhas ativas.

```php
class AdSelectionService {
    public function selectForPosition(AdPosition $position, ?int $userId, string $sessionId): ?AdCreativeDTO {
        $cacheKey = "ads:position:{$position->value}";

        return $this->cache->remember($cacheKey, 60, function() use ($position) {
            return $this->adCreativeRepo->findActiveForPosition($position);
        });
    }
}
```

**Query de seleção com priorização por menor entrega:**

```sql
SELECT
    c.id, c.campaign_id, c.position, c.creative_type, c.content, c.destination_url,
    c.impression_count, c.impression_limit,
    CASE
        WHEN c.impression_limit IS NULL THEN 0
        ELSE c.impression_count / c.impression_limit
    END AS delivery_ratio
FROM mv_ad_creatives c
INNER JOIN mv_ad_campaigns camp ON camp.id = c.campaign_id
    AND camp.status = 'active'
    AND camp.start_date <= CURDATE()
    AND camp.end_date >= CURDATE()
WHERE c.position = ?
  AND c.status = 'active'
  AND (c.impression_limit IS NULL OR c.impression_count < c.impression_limit)
  AND (c.click_limit IS NULL OR c.click_count < c.click_limit)
ORDER BY delivery_ratio ASC
LIMIT 1;
```

### Registro de Impressões e Cliques

```php
class ImpressionService {
    public function recordImpression(int $creativeId, ?int $userId, string $sessionId, string $pageUrl): void {
        // Registro assíncrono via WP-Cron para não bloquear o render
        wp_schedule_single_event(time(), 'mvp/record_impression', [
            $creativeId, $userId, $sessionId, $pageUrl
        ]);

        // Incrementa contador desnormalizado imediatamente (via Redis INCR se disponível)
        $this->adCreativeRepo->incrementImpressionCount($creativeId);

        // Verifica se atingiu o limite
        $creative = $this->adCreativeRepo->findById($creativeId);
        if ($creative->impressionLimit !== null && $creative->impressionCount >= $creative->impressionLimit) {
            $this->adCreativeRepo->updateStatus($creativeId, 'exhausted');
            $this->cache->delete("ads:position:{$creative->position}");
        }
    }

    public function recordClick(int $creativeId, ?int $userId, string $sessionId, string $destinationUrl): void {
        $this->adClickRepo->insert($creativeId, $userId, $sessionId, $destinationUrl);
        $this->adCreativeRepo->incrementClickCount($creativeId);
    }
}
```

### Encerramento Automático de Campanhas

```php
// Registrado no Bootstrap do módulo Ads
add_action('mvp/daily_maintenance', function() use ($adCampaignRepo, $adCreativeRepo) {
    // Encerra campanhas com data_fim < hoje
    $expiredCampaigns = $adCampaignRepo->findExpired();
    foreach ($expiredCampaigns as $campaign) {
        $adCampaignRepo->updateStatus($campaign->id, 'ended');
        $adCreativeRepo->pauseAllForCampaign($campaign->id);
    }
});

// Agendado diariamente
if (!wp_next_scheduled('mvp/daily_maintenance')) {
    wp_schedule_event(strtotime('tomorrow midnight'), 'daily', 'mvp/daily_maintenance');
}
```

### Relatório de Campanha

```sql
SELECT
    camp.id, camp.title, camp.advertiser,
    SUM(c.impression_count) AS total_impressions,
    SUM(c.click_count) AS total_clicks,
    ROUND(SUM(c.click_count) / NULLIF(SUM(c.impression_count), 0) * 100, 2) AS ctr,
    MAX(c.impression_limit) AS impression_limit,
    ROUND(SUM(c.impression_count) / NULLIF(MAX(c.impression_limit), 0) * 100, 2) AS delivery_pct
FROM mv_ad_campaigns camp
LEFT JOIN mv_ad_creatives c ON c.campaign_id = camp.id
WHERE camp.id = ?
GROUP BY camp.id;
```


## REST API

### Estrutura de Endpoints v1

Todos os endpoints são registrados via `register_rest_route('mvp/v1', ...)` no Bootstrap do módulo API.

#### Music Videos

| Método | Endpoint | Descrição | Auth |
|---|---|---|---|
| GET | `/mvp/v1/music-videos` | Listagem com filtros e paginação | Pública |
| GET | `/mvp/v1/music-videos/{id}` | Detalhe de um videoclipe | Pública |
| GET | `/mvp/v1/music-videos/{id}/reviews` | Reviews de um videoclipe | Pública |
| GET | `/mvp/v1/music-videos/{id}/embeds` | Embeds de um videoclipe | Pública |
| POST | `/mvp/v1/music-videos/{id}/reviews` | Submeter review | Autenticado |
| POST | `/mvp/v1/music-videos/{id}/likes` | Curtir | Autenticado |
| DELETE | `/mvp/v1/music-videos/{id}/likes` | Descurtir | Autenticado |

#### Artists, Directors, Studios

| Método | Endpoint | Descrição |
|---|---|---|
| GET | `/mvp/v1/artists` | Listagem de artistas |
| GET | `/mvp/v1/artists/{id}` | Detalhe de artista |
| GET | `/mvp/v1/artists/{id}/music-videos` | Videoclipes do artista |
| GET | `/mvp/v1/directors/{id}` | Detalhe de diretor |
| GET | `/mvp/v1/studios/{id}` | Detalhe de produtora |

#### Social

| Método | Endpoint | Descrição | Auth |
|---|---|---|---|
| GET | `/mvp/v1/users/{id}/profile` | Perfil público | Pública |
| GET | `/mvp/v1/users/{id}/feed` | Feed de atividade | Autenticado |
| POST | `/mvp/v1/users/{id}/follow` | Seguir usuário | Autenticado |
| DELETE | `/mvp/v1/users/{id}/follow` | Deixar de seguir | Autenticado |
| GET | `/mvp/v1/playlists` | Listagem de playlists públicas | Pública |
| GET | `/mvp/v1/playlists/{id}` | Detalhe de playlist | Pública/Autenticado |
| POST | `/mvp/v1/playlists` | Criar playlist | Autenticado |
| PUT | `/mvp/v1/playlists/{id}` | Editar playlist | Autenticado |

#### Taxonomias

| Método | Endpoint | Descrição |
|---|---|---|
| GET | `/mvp/v1/genres` | Lista de gêneros |
| GET | `/mvp/v1/tags` | Lista de tags |
| GET | `/mvp/v1/countries` | Lista de países |

### Formato de Resposta Padrão

```json
{
  "data": { ... },
  "meta": {
    "page": 1,
    "per_page": 20,
    "total": 450,
    "total_pages": 23
  },
  "errors": null
}
```

**Resposta de erro:**

```json
{
  "data": null,
  "meta": null,
  "errors": [
    {
      "code": "VALIDATION_ERROR",
      "field": "rating",
      "message": "Rating deve estar entre 0.0 e 10.0."
    }
  ]
}
```

### Parâmetros de Filtragem — `/mvp/v1/music-videos`

| Parâmetro | Tipo | Descrição |
|---|---|---|
| `page` | int | Página (default: 1) |
| `per_page` | int | Itens por página (max: 100, default: 20) |
| `genre` | string | Slug do gênero |
| `country` | string | Código ISO do país (ex: `BR`) |
| `artist` | int | ID do artista |
| `director` | int | ID do diretor |
| `year` | int | Ano de lançamento |
| `year_from` | int | Ano mínimo |
| `year_to` | int | Ano máximo |
| `min_rating` | float | Rating mínimo (0.0–10.0) |
| `orderby` | string | `release_year`, `avg_rating`, `rating_count`, `title` |
| `order` | string | `asc`, `desc` (default: `desc`) |
| `locale` | string | `pt-BR`, `en-US` (default: detectado) |

### Rate Limiting

```php
class RateLimitMiddleware {
    private const LIMIT = 60;       // requisições
    private const WINDOW = 60;      // segundos

    public function check(WP_REST_Request $request): WP_Error|true {
        $ip = $this->getClientIp($request);
        $key = "rate_limit:{$ip}";

        $count = (int) wp_cache_get($key, 'rate_limit');
        if ($count >= self::LIMIT) {
            return new WP_Error(
                'rate_limit_exceeded',
                'Too Many Requests',
                ['status' => 429, 'retry_after' => self::WINDOW]
            );
        }

        if ($count === 0) {
            wp_cache_set($key, 1, 'rate_limit', self::WINDOW);
        } else {
            wp_cache_incr($key, 1, 'rate_limit');
        }

        return true;
    }
}
```

O header `Retry-After` é injetado via filtro `rest_post_dispatch`:

```php
add_filter('rest_post_dispatch', function(WP_REST_Response $response, WP_REST_Server $server, WP_REST_Request $request) {
    if ($response->get_status() === 429) {
        $response->header('Retry-After', '60');
    }
    return $response;
}, 10, 3);
```

### Headers de Cache nas Respostas

```php
add_filter('rest_post_dispatch', function(WP_REST_Response $response) {
    if (in_array($response->get_matched_route(), $this->cacheableRoutes)) {
        $etag = md5(json_encode($response->get_data()));
        $response->header('Cache-Control', 'public, max-age=300, s-maxage=600');
        $response->header('ETag', '"' . $etag . '"');
        $response->header('Vary', 'Accept-Language, Accept-Encoding');
    }
    return $response;
});
```

### Versionamento

Breaking changes incrementam o namespace: `/mvp/v2/`. A versão anterior permanece ativa por no mínimo 6 meses com header de deprecação:

```
Deprecation: true
Sunset: Sat, 01 Jan 2026 00:00:00 GMT
Link: </wp-json/mvp/v2/music-videos>; rel="successor-version"
```


## Cache Layer

### Estratégia de Cache

O Cache_Layer usa o WordPress Object Cache API (`wp_cache_get/set/delete`), que é transparente para o backend de cache (Redis via wp-redis drop-in, ou APCu, ou fallback para WP_Object_Cache em memória).

### Grupos de Cache por Domínio

| Grupo | Chaves | TTL | Invalidado quando |
|---|---|---|---|
| `mv:detail` | `mv:detail:{slug}:{locale}` | 3600s | MV editado, review submetida, like |
| `mv:listings` | `mv:list:{hash_of_criteria}` | 300s | MV criado/editado, review submetida |
| `mv:ratings` | `mv:ratings:{mvId}` | 600s | Review submetida/editada/deletada |
| `mv:rankings` | `mv:rank:{genre}:{period}` | 900s | Review submetida (via cron a cada 15min) |
| `artist:detail` | `artist:detail:{slug}` | 3600s | Artist editado |
| `feed` | `feed:{userId}:{page}` | 300s | Nova atividade de followed user |
| `ads:position` | `ads:position:{position}` | 60s | Creative pausado/expirado |
| `rate_limit` | `rate_limit:{ip}` | 60s | Janela de rate limit |

### CacheManager

```php
class CacheManager {
    public function get(string $key, string $group = 'default'): mixed {
        return wp_cache_get($key, $group);
    }

    public function set(string $key, mixed $value, string $group, int $ttl = 3600): void {
        wp_cache_set($key, $value, $group, $ttl);
    }

    public function delete(string $key, string $group = 'default'): void {
        wp_cache_delete($key, $group);
    }

    public function remember(string $key, int $ttl, callable $callback, string $group = 'default'): mixed {
        $cached = $this->get($key, $group);
        if ($cached !== false) {
            return $cached;
        }
        $value = $callback();
        $this->set($key, $value, $group, $ttl);
        return $value;
    }

    public function invalidateGroup(string $group): void {
        // Redis: usa SCAN + DEL por prefixo de grupo
        // Fallback: wp_cache_flush_group() se disponível (WP 6.1+)
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group($group);
        }
    }
}
```

### Degradação Graciosa

```php
// No MusicVideoRepository::findBySlug()
public function findBySlug(string $slug, string $locale): ?MusicVideoDTO {
    $cacheKey = "mv:detail:{$slug}:{$locale}";

    try {
        return $this->cache->remember($cacheKey, 3600, function() use ($slug, $locale) {
            return $this->queryFromDatabase($slug, $locale);
        }, 'mv:detail');
    } catch (\Exception $e) {
        // Cache indisponível — query direta ao banco
        $this->logger->warning('Cache unavailable, falling back to DB', ['error' => $e->getMessage()]);
        return $this->queryFromDatabase($slug, $locale);
    }
}
```

### Invalidação em Cascata

```php
// Quando uma review é submetida:
class ReviewService {
    private function invalidateCaches(int $mvId, string $mvSlug): void {
        $this->cache->delete("mv:ratings:{$mvId}", 'mv:ratings');
        $this->cache->invalidateGroup('mv:listings');
        $this->cache->invalidateGroup('mv:rankings');
        // Invalida detalhe em todos os locales
        foreach (['pt-BR', 'en-US'] as $locale) {
            $this->cache->delete("mv:detail:{$mvSlug}:{$locale}", 'mv:detail');
        }
    }
}
```


## Front-end

### Arquitetura de Assets

O build é gerenciado pelo **Vite 5** com entrada em `assets/src/`. O output vai para `assets/dist/` com hash de conteúdo no nome do arquivo para cache busting.

```
assets/
├── src/
│   ├── js/
│   │   ├── main.js              # Entry point global
│   │   ├── router.js            # History API SPA-like
│   │   ├── modules/
│   │   │   ├── reviews.js       # Formulário e listagem de reviews
│   │   │   ├── social.js        # Follow, like, feed
│   │   │   ├── player.js        # Embed player (YouTube/Vimeo)
│   │   │   ├── search.js        # Busca com debounce
│   │   │   ├── theme.js         # Dark/light mode toggle
│   │   │   └── ads.js           # Registro de impressões/cliques
│   │   └── utils/
│   │       ├── api.js           # Wrapper fetch para REST API
│   │       ├── nonce.js         # Gerenciamento de WP nonces
│   │       └── i18n.js          # Strings traduzidas via wp_localize_script
│   └── css/
│       ├── main.css             # Entry point CSS
│       ├── tokens.css           # CSS Custom Properties (design tokens)
│       ├── dark.css             # Overrides para dark mode
│       ├── components/          # Componentes reutilizáveis
│       └── pages/               # Estilos específicos por página
└── dist/                        # Output do Vite (gitignored)
```

### CSS Custom Properties — Design Tokens

```css
/* assets/src/css/tokens.css */
:root {
    /* Cores — Light Mode */
    --color-bg-primary:     #ffffff;
    --color-bg-secondary:   #f5f5f5;
    --color-bg-card:        #ffffff;
    --color-text-primary:   #1a1a1a;
    --color-text-secondary: #666666;
    --color-accent:         #e63946;
    --color-accent-hover:   #c1121f;
    --color-border:         #e0e0e0;
    --color-star-filled:    #f4a261;
    --color-star-empty:     #d0d0d0;

    /* Tipografia */
    --font-family-base:     'Inter', system-ui, sans-serif;
    --font-size-xs:         0.75rem;
    --font-size-sm:         0.875rem;
    --font-size-base:       1rem;
    --font-size-lg:         1.125rem;
    --font-size-xl:         1.25rem;
    --font-size-2xl:        1.5rem;
    --font-size-3xl:        2rem;

    /* Espaçamento */
    --space-1: 0.25rem;
    --space-2: 0.5rem;
    --space-3: 0.75rem;
    --space-4: 1rem;
    --space-6: 1.5rem;
    --space-8: 2rem;
    --space-12: 3rem;

    /* Breakpoints (usados em JS também via getComputedStyle) */
    --bp-mobile:  768px;
    --bp-tablet:  1200px;

    /* Bordas e sombras */
    --radius-sm:  4px;
    --radius-md:  8px;
    --radius-lg:  16px;
    --shadow-sm:  0 1px 3px rgba(0,0,0,0.08);
    --shadow-md:  0 4px 12px rgba(0,0,0,0.12);
}

/* Dark Mode — via media query (padrão) */
@media (prefers-color-scheme: dark) {
    :root {
        --color-bg-primary:     #0f0f0f;
        --color-bg-secondary:   #1a1a1a;
        --color-bg-card:        #1e1e1e;
        --color-text-primary:   #f0f0f0;
        --color-text-secondary: #a0a0a0;
        --color-border:         #2a2a2a;
    }
}

/* Dark Mode — toggle manual (classe no <html>) */
html[data-theme="dark"] {
    --color-bg-primary:     #0f0f0f;
    /* ... mesmos valores ... */
}

html[data-theme="light"] {
    --color-bg-primary:     #ffffff;
    /* ... mesmos valores ... */
}
```

### Breakpoints Mobile-First

```css
/* Mobile-first: estilos base para < 768px */
.mv-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: var(--space-4);
}

/* Tablet: 768px–1199px */
@media (min-width: 768px) {
    .mv-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

/* Desktop: ≥ 1200px */
@media (min-width: 1200px) {
    .mv-grid {
        grid-template-columns: repeat(4, 1fr);
    }
}
```

### History API — Navegação SPA-like

```javascript
// assets/src/js/router.js
class Router {
    constructor() {
        this.routes = new Map();
        window.addEventListener('popstate', (e) => this.handlePopState(e));
        document.addEventListener('click', (e) => this.handleLinkClick(e));
    }

    register(pattern, handler) {
        this.routes.set(pattern, handler);
    }

    navigate(url, pushState = true) {
        if (pushState) {
            history.pushState({ url }, '', url);
        }
        this.dispatch(url);
    }

    async dispatch(url) {
        const path = new URL(url, location.origin).pathname;
        for (const [pattern, handler] of this.routes) {
            const match = path.match(pattern);
            if (match) {
                const content = await handler(match, path);
                document.getElementById('main-content').innerHTML = content;
                window.scrollTo(0, 0);
                return;
            }
        }
        // Fallback: navegação tradicional
        location.href = url;
    }

    handleLinkClick(e) {
        const link = e.target.closest('a[data-spa]');
        if (!link) return;
        e.preventDefault();
        this.navigate(link.href);
    }

    handlePopState(e) {
        this.dispatch(location.href);
    }
}

export const router = new Router();
```

### Dark Mode Toggle

```javascript
// assets/src/js/modules/theme.js
class ThemeManager {
    constructor() {
        this.storageKey = 'mvp_theme';
        this.init();
    }

    init() {
        const saved = localStorage.getItem(this.storageKey);
        if (saved) {
            document.documentElement.setAttribute('data-theme', saved);
        }
        // Sincroniza com preferência do sistema se não houver preferência salva
        if (!saved) {
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.setAttribute('data-theme', prefersDark ? 'dark' : 'light');
        }
    }

    toggle() {
        const current = document.documentElement.getAttribute('data-theme');
        const next = current === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem(this.storageKey, next);

        // Persiste no perfil do usuário se autenticado
        if (window.mvpConfig?.userId) {
            fetch('/wp-json/mvp/v1/users/me/preferences', {
                method: 'PATCH',
                headers: { 'X-WP-Nonce': window.mvpConfig.nonce, 'Content-Type': 'application/json' },
                body: JSON.stringify({ theme: next }),
            });
        }
    }
}
```

### Imagens WebP com Fallback

```html
<!-- Template PHP -->
<picture>
    <source
        srcset="<?= esc_url($mv->thumbWebp) ?>"
        type="image/webp"
    >
    <img
        src="<?= esc_url($mv->thumbJpeg) ?>"
        alt="<?= esc_attr($mv->title) ?>"
        loading="lazy"
        width="320"
        height="180"
        class="mv-thumbnail"
    >
</picture>
```


## Segurança

### CSRF — Proteção via Nonces do WordPress

Todos os formulários e endpoints de escrita usam nonces do WordPress:

```php
// No template PHP (formulário de review)
<form id="review-form" data-nonce="<?= wp_create_nonce('mvp_submit_review') ?>">

// No REST Controller
class ReviewRestController {
    public function register(): void {
        register_rest_route('mvp/v1', '/music-videos/(?P<id>\d+)/reviews', [
            'methods'             => 'POST',
            'callback'            => [$this, 'submit'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
    }

    public function checkPermission(WP_REST_Request $request): bool|WP_Error {
        // WP REST API valida nonce via cookie + header X-WP-Nonce automaticamente
        // para usuários autenticados via cookie de sessão WP
        if (!is_user_logged_in()) {
            return new WP_Error('unauthorized', 'Login necessário.', ['status' => 401]);
        }
        return true;
    }
}
```

### Sanitização e Prepared Statements

```php
// Exemplo no MusicVideoRepository
class MusicVideoRepository {
    public function findBySlug(string $slug): ?array {
        global $wpdb;
        // SEMPRE usar prepare() para queries com input externo
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}mv_music_videos WHERE slug = %s AND status = 'published'",
                $slug
            ),
            ARRAY_A
        );
        return $row ?: null;
    }

    public function insert(array $data): int {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'mv_music_videos',
            [
                'post_id'      => (int) $data['post_id'],
                'slug'         => sanitize_title($data['slug']),
                'release_year' => $data['release_year'] ? (int) $data['release_year'] : null,
                'title_pt_br'  => sanitize_text_field($data['title_pt_br'] ?? ''),
                'title_en_us'  => sanitize_text_field($data['title_en_us'] ?? ''),
                'description_pt_br' => wp_kses_post($data['description_pt_br'] ?? ''),
            ],
            ['%d', '%s', '%d', '%s', '%s', '%s']
        );
        return (int) $wpdb->insert_id;
    }
}
```

### Rate Limiting de Login

```php
class LoginRateLimiter {
    private const MAX_ATTEMPTS = 5;
    private const BLOCK_DURATION = 900; // 15 minutos em segundos

    public function check(string $ip): WP_Error|true {
        global $wpdb;
        $table = $wpdb->prefix . 'mv_login_attempts';

        $record = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE ip_address = %s", $ip)
        );

        if ($record && $record->blocked_until && strtotime($record->blocked_until) > time()) {
            $remaining = strtotime($record->blocked_until) - time();
            return new WP_Error(
                'login_blocked',
                sprintf('Muitas tentativas. Tente novamente em %d minutos.', ceil($remaining / 60)),
                ['status' => 429]
            );
        }

        return true;
    }

    public function recordFailure(string $ip): void {
        global $wpdb;
        $table = $wpdb->prefix . 'mv_login_attempts';

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE ip_address = %s", $ip));

        if (!$existing) {
            $wpdb->insert($table, ['ip_address' => $ip, 'attempt_count' => 1]);
        } else {
            $newCount = (int)$existing->attempt_count + 1;
            $blockedUntil = $newCount >= self::MAX_ATTEMPTS
                ? date('Y-m-d H:i:s', time() + self::BLOCK_DURATION)
                : null;

            $wpdb->update(
                $table,
                ['attempt_count' => $newCount, 'blocked_until' => $blockedUntil],
                ['ip_address' => $ip]
            );
        }
    }

    public function clearFailures(string $ip): void {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'mv_login_attempts', ['ip_address' => $ip]);
    }
}

// Hook no processo de login do WordPress
add_filter('authenticate', function($user, $username, $password) use ($rateLimiter) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $check = $rateLimiter->check($ip);
    if (is_wp_error($check)) {
        return $check;
    }
    return $user;
}, 1, 3);

add_action('wp_login_failed', function($username) use ($rateLimiter) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $rateLimiter->recordFailure($ip);
});

add_action('wp_login', function($username) use ($rateLimiter) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $rateLimiter->clearFailures($ip);
});
```

### Validação de Tamanho de Payload na REST API

```php
add_filter('rest_pre_dispatch', function($result, $server, $request) {
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > 1_048_576) { // 1MB
        return new WP_Error('payload_too_large', 'Payload excede 1MB.', ['status' => 413]);
    }
    return $result;
}, 10, 3);
```

### Cookies de Sessão Seguros

```php
// wp-config.php (configuração recomendada)
define('COOKIE_DOMAIN', '.example.com');
define('COOKIEPATH', '/');
define('SECURE_AUTH_COOKIE', true); // Força HTTPS para auth cookie

// Filtro para adicionar flags HttpOnly e Secure
add_filter('auth_cookie_expiration', fn($length) => $length); // sem alteração
add_action('set_auth_cookie', function($auth_cookie, $expire, $expiration, $user_id, $scheme) {
    // WP já define HttpOnly por padrão; Secure é controlado por FORCE_SSL_ADMIN
}, 10, 5);
```


## Internacionalização (i18n)

### Estrutura de URLs

| Idioma | Prefixo | Exemplo |
|---|---|---|
| Português (pt-BR) | `/pt-br/` | `/pt-br/videoclipe/thriller-michael-jackson` |
| Inglês (en-US) | `/en/` | `/en/music-video/thriller-michael-jackson` |

A detecção de locale é feita na primeira visita via `Accept-Language` header, com fallback para `pt-BR`.

### LocaleDetector

```php
class LocaleDetector {
    private const SUPPORTED = ['pt-BR', 'en-US'];
    private const DEFAULT   = 'pt-BR';
    private const URL_MAP   = ['pt-br' => 'pt-BR', 'en' => 'en-US'];

    public function detect(WP_REST_Request|null $request = null): string {
        // 1. Preferência do usuário registrado
        if (is_user_logged_in()) {
            $pref = get_user_meta(get_current_user_id(), 'mvp_locale', true);
            if ($pref && in_array($pref, self::SUPPORTED)) {
                return $pref;
            }
        }

        // 2. Prefixo na URL
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $segment = explode('/', trim($path, '/'))[0] ?? '';
        if (isset(self::URL_MAP[$segment])) {
            return self::URL_MAP[$segment];
        }

        // 3. Accept-Language header
        $acceptLang = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        if (str_starts_with($acceptLang, 'pt')) return 'pt-BR';
        if (str_starts_with($acceptLang, 'en')) return 'en-US';

        return self::DEFAULT;
    }
}
```

### Rewrite Rules para Prefixo de Locale

```php
// No Bootstrap do módulo i18n
add_action('init', function() {
    add_rewrite_rule('^pt-br/videoclipe/([^/]+)/?$', 'index.php?post_type=music_video&name=$matches[1]&locale=pt-BR', 'top');
    add_rewrite_rule('^en/music-video/([^/]+)/?$',   'index.php?post_type=music_video&name=$matches[1]&locale=en-US', 'top');
    add_rewrite_tag('%locale%', '([a-z-]+)');
});
```

### Tags hreflang

```php
// No <head> de todas as páginas públicas
add_action('wp_head', function() {
    global $post;
    if (!$post) return;

    $locales = [
        'pt-BR' => home_url('/pt-br/videoclipe/' . $post->post_name),
        'en-US' => home_url('/en/music-video/' . $post->post_name),
    ];

    foreach ($locales as $lang => $url) {
        $hreflang = strtolower(str_replace('_', '-', $lang));
        echo '<link rel="alternate" hreflang="' . esc_attr($hreflang) . '" href="' . esc_url($url) . '">' . "\n";
    }
    // x-default aponta para pt-BR
    echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($locales['pt-BR']) . '">' . "\n";
});
```

### Colunas de Locale nas Tabelas

As tabelas `mv_music_videos` já possuem colunas `title_pt_br`, `title_en_us`, `description_pt_br`, `description_en_us`. O `TranslationService` seleciona a coluna correta:

```php
class TranslationService {
    public function getTitle(array $row, string $locale): string {
        $col = match($locale) {
            'en-US' => 'title_en_us',
            default => 'title_pt_br',
        };
        // Fallback para pt-BR se a tradução não existir
        return $row[$col] ?: $row['title_pt_br'] ?: '';
    }

    public function getDescription(array $row, string $locale): string {
        $col = match($locale) {
            'en-US' => 'description_en_us',
            default => 'description_pt_br',
        };
        return $row[$col] ?: $row['description_pt_br'] ?: '';
    }
}
```

### Strings de Interface

Strings de interface usam o sistema nativo do WordPress com domínio `music-video-platform`:

```php
// PHP
__('Avaliações', 'music-video-platform');
_n('%d avaliação', '%d avaliações', $count, 'music-video-platform');

// JavaScript (via wp_localize_script)
wp_localize_script('mvp-main', 'mvpI18n', [
    'reviews'     => __('Avaliações', 'music-video-platform'),
    'addReview'   => __('Adicionar Avaliação', 'music-video-platform'),
    'loginRequired' => __('Faça login para avaliar.', 'music-video-platform'),
]);
```

Arquivos `.po`/`.mo` ficam em `languages/music-video-platform-{locale}.po`.


## Organização de Diretórios

```
wp-content/themes/music-video-platform/
├── composer.json                    # PSR-4 autoloading + dependências PHP
├── package.json                     # Dependências JS (Vite, PostCSS)
├── vite.config.js                   # Configuração do Vite
├── functions.php                    # Bootstrap principal do tema
├── style.css                        # Header do tema WordPress (sem estilos reais)
├── index.php                        # Template fallback
│
├── src/                             # Código PHP da aplicação
│   ├── Container.php                # DI Container
│   ├── Contracts/                   # Interfaces
│   │   ├── RepositoryInterface.php
│   │   ├── CacheableInterface.php
│   │   └── ImportClientInterface.php
│   ├── Support/                     # Classes utilitárias compartilhadas
│   │   ├── CacheManager.php
│   │   ├── PaginatedResult.php
│   │   ├── AuditLogger.php
│   │   ├── RateLimiter.php
│   │   └── ValidationException.php
│   └── Modules/
│       ├── Content/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   ├── MusicVideoPageController.php
│       │   │   ├── ArtistPageController.php
│       │   │   └── DirectorPageController.php
│       │   ├── Services/
│       │   │   ├── MusicVideoService.php
│       │   │   ├── ArtistService.php
│       │   │   ├── DirectorService.php
│       │   │   └── StudioService.php
│       │   ├── Repositories/
│       │   │   ├── MusicVideoRepository.php
│       │   │   ├── ArtistRepository.php
│       │   │   ├── DirectorRepository.php
│       │   │   ├── RelationshipRepository.php
│       │   │   └── CountryRepository.php
│       │   └── Models/
│       │       ├── MusicVideoDTO.php
│       │       ├── ArtistDTO.php
│       │       └── RelationshipDTO.php
│       ├── Importer/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   └── ImportAdminController.php
│       │   ├── Services/
│       │   │   ├── ImportJobService.php
│       │   │   ├── IMVDbClient.php
│       │   │   ├── DeduplicationService.php
│       │   │   └── FieldMapper.php
│       │   ├── Repositories/
│       │   │   ├── ImportJobRepository.php
│       │   │   ├── ImportLogRepository.php
│       │   │   └── IMVDbMapRepository.php
│       │   └── Models/
│       │       ├── ImportJob.php
│       │       ├── ImportLog.php
│       │       └── IMVDbVideoPayload.php
│       ├── Reviews/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   └── ReviewRestController.php
│       │   ├── Services/
│       │   │   ├── ReviewService.php
│       │   │   ├── ReviewValidator.php
│       │   │   └── RatingCalculator.php
│       │   ├── Repositories/
│       │   │   ├── ReviewRepository.php
│       │   │   └── ReviewHistoryRepository.php
│       │   └── Models/
│       │       ├── ReviewDTO.php
│       │       ├── SubRatings.php
│       │       └── RatingStats.php
│       ├── Social/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   ├── FeedRestController.php
│       │   │   └── UserProfileRestController.php
│       │   ├── Services/
│       │   │   ├── FeedService.php
│       │   │   ├── FollowService.php
│       │   │   ├── LikeService.php
│       │   │   ├── CommentService.php
│       │   │   └── UserProfileService.php
│       │   ├── Repositories/
│       │   │   ├── ActivityRepository.php
│       │   │   ├── FollowRepository.php
│       │   │   ├── LikeRepository.php
│       │   │   └── CommentRepository.php
│       │   └── Models/
│       │       ├── ActivityDTO.php
│       │       ├── CommentDTO.php
│       │       └── UserProfileDTO.php
│       ├── Playlists/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   └── PlaylistRestController.php
│       │   ├── Services/
│       │   │   └── PlaylistService.php
│       │   ├── Repositories/
│       │   │   ├── PlaylistRepository.php
│       │   │   └── PlaylistItemRepository.php
│       │   └── Models/
│       │       └── PlaylistDTO.php
│       ├── UGC/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   └── ContributionRestController.php
│       │   ├── Services/
│       │   │   ├── ContributionService.php
│       │   │   ├── ModerationService.php
│       │   │   └── ReputationService.php
│       │   ├── Repositories/
│       │   │   ├── ContributionRepository.php
│       │   │   └── EntityHistoryRepository.php
│       │   └── Models/
│       │       └── ContributionDTO.php
│       ├── Ads/
│       │   ├── Bootstrap.php
│       │   ├── Controllers/
│       │   │   ├── AdAdminController.php
│       │   │   └── AdTrackingRestController.php
│       │   ├── Services/
│       │   │   ├── AdSelectionService.php
│       │   │   ├── ImpressionService.php
│       │   │   └── AdReportService.php
│       │   ├── Repositories/
│       │   │   ├── AdCampaignRepository.php
│       │   │   ├── AdCreativeRepository.php
│       │   │   ├── AdImpressionRepository.php
│       │   │   └── AdClickRepository.php
│       │   └── Models/
│       │       ├── AdCampaignDTO.php
│       │       ├── AdCreativeDTO.php
│       │       └── AdPosition.php
│       ├── API/
│       │   ├── Bootstrap.php
│       │   ├── Middleware/
│       │   │   ├── RateLimitMiddleware.php
│       │   │   └── AuthMiddleware.php
│       │   └── ResponseFactory.php
│       ├── i18n/
│       │   ├── Bootstrap.php
│       │   ├── Services/
│       │   │   ├── LocaleDetector.php
│       │   │   └── TranslationService.php
│       │   └── HreflangHelper.php
│       └── Auth/
│           ├── Bootstrap.php
│           ├── Services/
│           │   ├── LoginRateLimiter.php
│           │   └── AuditLogger.php
│           └── Repositories/
│               └── LoginAttemptRepository.php
│
├── templates/                       # Templates PHP do tema
│   ├── partials/
│   │   ├── header.php
│   │   ├── footer.php
│   │   ├── nav.php
│   │   ├── music-video-card.php
│   │   ├── artist-card.php
│   │   ├── review-card.php
│   │   ├── rating-stars.php
│   │   └── ad-slot.php
│   ├── pages/
│   │   ├── home.php
│   │   ├── music-video-detail.php
│   │   ├── artist-detail.php
│   │   ├── director-detail.php
│   │   ├── listings.php
│   │   ├── rankings.php
│   │   ├── user-profile.php
│   │   ├── playlist-detail.php
│   │   └── search-results.php
│   └── admin/
│       ├── import-dashboard.php
│       └── ad-campaigns.php
│
├── assets/
│   ├── src/
│   │   ├── js/                      # (ver seção Front-end)
│   │   └── css/
│   └── dist/                        # Output Vite (gitignored)
│
├── languages/                       # Arquivos .po/.mo
│   ├── music-video-platform-pt_BR.po
│   ├── music-video-platform-pt_BR.mo
│   ├── music-video-platform-en_US.po
│   └── music-video-platform-en_US.mo
│
├── tests/                           # PHPUnit
│   ├── Unit/
│   │   ├── Reviews/
│   │   │   ├── ReviewServiceTest.php
│   │   │   ├── RatingCalculatorTest.php
│   │   │   └── ReviewValidatorTest.php
│   │   ├── Ads/
│   │   │   ├── AdSelectionServiceTest.php
│   │   │   └── ImpressionServiceTest.php
│   │   ├── UGC/
│   │   │   ├── ContributionServiceTest.php
│   │   │   └── ReputationServiceTest.php
│   │   ├── Social/
│   │   │   ├── LikeServiceTest.php
│   │   │   └── CommentServiceTest.php
│   │   └── Importer/
│   │       ├── DeduplicationServiceTest.php
│   │       └── FieldMapperTest.php
│   ├── Integration/
│   │   └── API/
│   │       └── MusicVideoEndpointTest.php
│   └── bootstrap.php
│
└── db/
    ├── migrations/
    │   ├── 001_create_mv_music_videos.sql
    │   ├── 002_create_mv_relationships.sql
    │   └── ... (uma migration por tabela)
    └── seeds/
        └── countries.sql
```

### composer.json

```json
{
    "name": "music-video-platform/theme",
    "autoload": {
        "psr-4": {
            "MusicVideoPlatform\\": "src/"
        }
    },
    "require": {
        "php": ">=8.2"
    },
    "require-dev": {
        "phpunit/phpunit": "^11.0",
        "10up/wp-mock": "^0.5"
    }
}
```


## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system — essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Reflexão sobre Redundâncias

Antes de listar as propriedades finais, identificamos e consolidamos redundâncias:

- **3.5 e 3.6** (médias desnormalizadas de rating geral e sub-ratings) são consolidadas em uma única propriedade de invariante de desnormalização.
- **3.1 e 3.9** (validação de rating dentro do intervalo) são consolidadas — 3.9 é um edge case coberto pela propriedade de 3.1.
- **4.1 e 4.2** (follow/unfollow) formam um par de round-trip e são consolidadas em uma propriedade de round-trip.
- **4.6 e 4.7** (like/unlike) idem — consolidadas em round-trip.
- **1.2 e 1.9** (unicidade de slug) são a mesma propriedade — consolidadas.

---

### Property 1: Unicidade de Slug de Entidades

*Para qualquer* par de entidades do mesmo tipo (Artist, Director ou Studio) com o mesmo slug, a tentativa de criar a segunda entidade deve ser rejeitada, e apenas uma entidade com aquele slug deve existir no sistema.

**Validates: Requirements 1.2, 1.9**

---

### Property 2: Validação de Artista Obrigatório na Publicação

*Para qualquer* Music_Video sem pelo menos um Artist associado, a tentativa de publicar deve ser rejeitada. *Para qualquer* Music_Video com pelo menos um Artist associado, a publicação deve ser aceita (assumindo demais campos válidos).

**Validates: Requirements 1.3**

---

### Property 3: Round-trip de Locale em Títulos

*Para qualquer* Music_Video com `title_pt_br` e `title_en_us` definidos, recuperar o título com locale `pt-BR` deve retornar `title_pt_br`, e recuperar com locale `en-US` deve retornar `title_en_us`. *Para qualquer* Music_Video com `title_en_us` nulo, recuperar com locale `en-US` deve retornar `title_pt_br` (fallback).

**Validates: Requirements 1.10, 10.6**

---

### Property 4: Deduplicação de Importação IMVDb

*Para qualquer* `imvdb_id` já presente em `mv_imvdb_map`, executar uma importação com esse mesmo `imvdb_id` deve resultar em ação `updated` ou `skipped`, nunca `inserted`. O total de registros em `mv_music_videos` não deve aumentar para IDs já mapeados.

**Validates: Requirements 2.2**

---

### Property 5: Preservação de Campos Editoriais na Sincronização

*Para qualquer* Music_Video com dados editoriais locais (descrição em pt-BR, tags locais), após uma sincronização incremental com a IMVDb API, os campos não-sincronizáveis devem permanecer inalterados. Apenas os campos marcados como sincronizáveis (título, thumbnail, ano, artistas, diretores) podem ser modificados.

**Validates: Requirements 2.3**

---

### Property 6: Continuidade de Importação em Caso de Erro Parcial

*Para qualquer* lote de importação onde um subconjunto de itens retorna erro HTTP da IMVDb API, o job deve completar o processamento de todos os demais itens, registrar erros apenas para os itens falhos, e o `total_errors` deve ser igual ao número de itens que falharam.

**Validates: Requirements 2.5**

---

### Property 7: Validação de Intervalo de Rating

*Para qualquer* valor numérico `r` no intervalo `[0.0, 10.0]`, a submissão de uma Review com `rating = r` deve ser aceita. *Para qualquer* valor `r` fora desse intervalo (r < 0.0 ou r > 10.0), a submissão deve ser rejeitada com erro de validação identificando o campo `rating`.

**Validates: Requirements 3.1, 3.9**

---

### Property 8: Unicidade de Review por Usuário e Videoclipe

*Para qualquer* par `(user_id, music_video_id)`, após uma Review ser submetida com sucesso, qualquer tentativa subsequente de submeter outra Review para o mesmo par deve ser rejeitada com erro indicando duplicidade.

**Validates: Requirements 3.4**

---

### Property 9: Invariante de Desnormalização de Médias

*Para qualquer* conjunto de Reviews publicadas de um Music_Video, após qualquer operação de criação, edição ou exclusão de Review, o campo `avg_rating` em `mv_music_videos` deve ser igual a `AVG(rating)` calculado diretamente de `mv_reviews` para aquele `music_video_id`. O mesmo invariante deve valer para cada sub-rating (`avg_direction`, `avg_photography`, `avg_music`, `avg_editing`, `avg_creativity`).

**Validates: Requirements 3.5, 3.6**

---

### Property 10: Auditoria de Edição de Review

*Para qualquer* Review com valores iniciais `V`, após uma edição que altera qualquer campo, a tabela `mv_reviews_history` deve conter um registro com os valores `V` anteriores à edição, com `review_id` correto e `snapshot_at` anterior ao `updated_at` da Review editada.

**Validates: Requirements 3.8**

---

### Property 11: Round-trip de Follow/Unfollow

*Para qualquer* par `(follower_id, followed_id)` de usuários distintos, após um follow, o relacionamento deve existir em `mv_follows`. Após um unfollow subsequente, o relacionamento não deve mais existir em `mv_follows`. O estado final após follow→unfollow deve ser idêntico ao estado inicial (sem o relacionamento).

**Validates: Requirements 4.1, 4.2**

---

### Property 12: Invariante de Contagem Desnormalizada de Likes

*Para qualquer* objeto (Music_Video, Review ou Playlist), após qualquer sequência de operações de like e unlike por diferentes usuários, o campo `like_count` desnormalizado deve ser sempre igual a `COUNT(*)` em `mv_likes` para aquele `(object_type, object_id)`.

**Validates: Requirements 4.6, 4.7, 4.8**

---

### Property 13: Restrição de Profundidade de Comentários

*Para qualquer* comentário `C` que já possui um `parent_id` não-nulo (profundidade = 1), a tentativa de criar um comentário com `parent_id = C.id` deve ser rejeitada com erro de validação. Nenhum comentário com profundidade > 2 deve existir no sistema.

**Validates: Requirements 4.10**

---

### Property 14: Unicidade de Item em Playlist

*Para qualquer* par `(playlist_id, music_video_id)` já presente em `mv_playlist_items`, a tentativa de adicionar o mesmo `music_video_id` à mesma playlist deve ser rejeitada com mensagem de erro.

**Validates: Requirements 5.3**

---

### Property 15: Status Inicial de Contribuição UGC

*Para qualquer* contribuição UGC submetida por um usuário registrado, o registro criado em `mv_contributions` deve ter `status = 'pending'` e `moderator_id = NULL` imediatamente após a submissão.

**Validates: Requirements 6.1**

---

### Property 16: Aplicação de Payload UGC na Aprovação

*Para qualquer* contribuição com payload `P` referente a uma entidade `E`, após aprovação por um Moderator, os campos da entidade `E` correspondentes às chaves em `P` devem ter os valores definidos em `P`.

**Validates: Requirements 6.3**

---

### Property 17: Validação de Formato de External ID de Embed

*Para qualquer* string de exatamente 11 caracteres alfanuméricos, a validação de `external_id` para provider `youtube` deve passar. *Para qualquer* string que não seja exatamente 11 caracteres alfanuméricos, a validação deve falhar. *Para qualquer* string numérica não-vazia, a validação para provider `vimeo` deve passar.

**Validates: Requirements 7.2**

---

### Property 18: Seleção de Anúncio por Menor Entrega

*Para qualquer* conjunto de Ad_Creatives ativos para uma mesma Ad_Position, o criativo selecionado pelo `AdSelectionService` deve ser aquele com o menor `delivery_ratio` (impression_count / impression_limit). Em caso de empate, qualquer um dos empatados é válido.

**Validates: Requirements 8.4**

---

### Property 19: Exaustão Automática de Criativo ao Atingir Limite

*Para qualquer* Ad_Creative com `impression_limit` definido, após registrar um número de impressões igual a `impression_limit`, o status do criativo deve ser atualizado para `exhausted` e ele não deve mais ser selecionado para exibição.

**Validates: Requirements 8.7**

---

### Property 20: Limite de Paginação da REST API

*Para qualquer* requisição ao endpoint de listagem com `per_page > 100`, a resposta deve conter no máximo 100 itens. *Para qualquer* `per_page` válido `n ≤ 100`, a resposta deve conter no máximo `n` itens.

**Validates: Requirements 9.3**

---

### Property 21: Rate Limiting da REST API por IP

*Para qualquer* endereço IP, após exatamente 60 requisições dentro de uma janela de 60 segundos, a 61ª requisição deve retornar HTTP 429 com header `Retry-After` presente.

**Validates: Requirements 9.7**

---

### Property 22: Proteção CSRF em Endpoints de Escrita

*Para qualquer* endpoint de escrita da REST API (POST, PUT, PATCH, DELETE), uma requisição sem nonce válido no header `X-WP-Nonce` deve ser rejeitada com HTTP 401 ou 403. Uma requisição com nonce válido deve ser processada normalmente (assumindo demais permissões corretas).

**Validates: Requirements 12.2**

---

### Property 23: Rate Limiting de Login por IP

*Para qualquer* endereço IP, após 5 tentativas de login falhas consecutivas, a próxima tentativa de login deve ser bloqueada com mensagem de erro indicando o tempo de bloqueio. O bloqueio deve durar pelo menos 15 minutos.

**Validates: Requirements 12.5**


## Error Handling

### Hierarquia de Exceções

```
\MusicVideoPlatform\Exception\
├── BaseException (extends \RuntimeException)
├── ValidationException          # Input inválido — HTTP 422
├── NotFoundException            # Recurso não encontrado — HTTP 404
├── DuplicateException           # Conflito de unicidade — HTTP 409
├── UnauthorizedException        # Não autenticado — HTTP 401
├── ForbiddenException           # Sem permissão — HTTP 403
├── RateLimitException           # Rate limit excedido — HTTP 429
├── PayloadTooLargeException     # Payload > 1MB — HTTP 413
└── ExternalServiceException     # Falha em serviço externo (IMVDb) — HTTP 502
```

### Tratamento Global na REST API

```php
// No Bootstrap do módulo API
add_filter('rest_pre_dispatch', function($result, $server, $request) use ($container) {
    // Middleware de rate limit
    $rateLimiter = $container->make(RateLimitMiddleware::class);
    $check = $rateLimiter->check($request);
    if (is_wp_error($check)) {
        return $check;
    }
    return $result;
}, 10, 3);

// Converte exceções PHP em respostas WP_Error
set_exception_handler(function(\Throwable $e) {
    if ($e instanceof ValidationException) {
        wp_send_json(['data' => null, 'errors' => $e->getErrors()], 422);
    } elseif ($e instanceof NotFoundException) {
        wp_send_json(['data' => null, 'errors' => [['code' => 'NOT_FOUND', 'message' => $e->getMessage()]]], 404);
    }
    // ... demais tipos
});
```

### Estratégia por Módulo

| Módulo | Cenário de Erro | Comportamento |
|---|---|---|
| Importer | IMVDb API retorna 4xx/5xx | Log + incrementa `total_errors` + continua processamento |
| Importer | IMVDb API timeout | Retry 1x com backoff de 2s; se falhar, log + continua |
| Reviews | Rating fora do intervalo | ValidationException com campo identificado |
| Reviews | Review duplicada | DuplicateException → HTTP 409 |
| Ads | Nenhum criativo disponível | Retorna `null`; template exibe espaço vazio |
| Cache | Redis indisponível | Log warning + fallback para query direta ao DB |
| UGC | Payload JSON inválido | ValidationException antes de persistir |
| Auth | Login bloqueado | RateLimitException com tempo restante |

### Logging

```php
// Usa o sistema de log do WordPress + arquivo customizado
class AuditLogger {
    public function log(int $userId, string $action, ?string $objectType = null, ?int $objectId = null, array $context = []): void {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'mv_audit_log', [
            'user_id'     => $userId,
            'action'      => $action,
            'object_type' => $objectType,
            'object_id'   => $objectId,
            'context'     => json_encode($context),
            'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }
}
```

Ações auditadas obrigatoriamente:
- `ugc.approved` / `ugc.rejected`
- `entity.deleted` (Artist, Director, Studio, MusicVideo)
- `user.permission_changed`
- `ad_campaign.created` / `ad_campaign.status_changed`
- `import_job.started` / `import_job.completed`


## Testing Strategy

### Abordagem Dual: Testes Unitários + Property-Based Tests

A estratégia combina testes unitários para exemplos concretos e casos de borda, com property-based tests para verificar invariantes universais. Ambos são complementares.

### Biblioteca de Property-Based Testing

**[eris/eris](https://github.com/giorgiosironi/eris)** — biblioteca PHP para property-based testing compatível com PHPUnit.

```json
// composer.json (dev)
{
    "require-dev": {
        "phpunit/phpunit": "^11.0",
        "10up/wp-mock": "^0.5",
        "giorgiosironi/eris": "^0.12"
    }
}
```

Cada property test deve rodar no mínimo **100 iterações** (configurado via `->withMaxSize(100)` ou `->times(100)`).

### Testes Unitários — Foco

Os testes unitários cobrem:
- Exemplos concretos de comportamento correto
- Casos de borda específicos (rating = 0.0, rating = 10.0, string vazia)
- Pontos de integração entre componentes (Service → Repository mockado)
- Condições de erro com mensagens específicas

```php
// tests/Unit/Reviews/ReviewValidatorTest.php
class ReviewValidatorTest extends TestCase {
    private ReviewValidator $validator;

    protected function setUp(): void {
        $this->validator = new ReviewValidator();
    }

    public function testAcceptsMinimumRating(): void {
        $this->validator->validate(['rating' => 0.0, 'music_video_id' => 1]);
        $this->assertTrue(true); // Sem exceção = válido
    }

    public function testAcceptsMaximumRating(): void {
        $this->validator->validate(['rating' => 10.0, 'music_video_id' => 1]);
        $this->assertTrue(true);
    }

    public function testRejectsNegativeRating(): void {
        $this->expectException(ValidationException::class);
        $this->validator->validate(['rating' => -0.1, 'music_video_id' => 1]);
    }

    public function testRejectsRatingAboveTen(): void {
        $this->expectException(ValidationException::class);
        $this->validator->validate(['rating' => 10.1, 'music_video_id' => 1]);
    }
}
```

### Property-Based Tests — Implementação

```php
// tests/Unit/Reviews/ReviewValidatorPropertyTest.php
use Eris\Generator;
use Eris\TestTrait;

class ReviewValidatorPropertyTest extends TestCase {
    use TestTrait;

    private ReviewValidator $validator;

    protected function setUp(): void {
        $this->validator = new ReviewValidator();
    }

    /**
     * Feature: music-video-platform, Property 7: Validação de Intervalo de Rating
     * Para qualquer float em [0.0, 10.0], a validação deve passar.
     */
    public function testValidRatingAlwaysPasses(): void {
        $this->forAll(
            Generator\float(0.0, 10.0)
        )->withMaxSize(100)->then(function(float $rating) {
            $this->validator->validate(['rating' => round($rating, 1), 'music_video_id' => 1]);
            $this->assertTrue(true);
        });
    }

    /**
     * Feature: music-video-platform, Property 7: Validação de Intervalo de Rating
     * Para qualquer float fora de [0.0, 10.0], a validação deve falhar.
     */
    public function testInvalidRatingAlwaysFails(): void {
        $this->forAll(
            Generator\oneOf(
                Generator\float(-100.0, -0.01),
                Generator\float(10.01, 100.0)
            )
        )->withMaxSize(100)->then(function(float $rating) {
            $this->expectException(ValidationException::class);
            $this->validator->validate(['rating' => $rating, 'music_video_id' => 1]);
        });
    }
}
```

```php
// tests/Unit/Reviews/RatingCalculatorPropertyTest.php
use Eris\Generator;
use Eris\TestTrait;

class RatingCalculatorPropertyTest extends TestCase {
    use TestTrait;

    /**
     * Feature: music-video-platform, Property 9: Invariante de Desnormalização de Médias
     * Para qualquer conjunto de ratings, avg_rating deve ser igual a AVG(rating).
     */
    public function testDenormalizedAverageMatchesActualAverage(): void {
        $this->forAll(
            Generator\vector(Generator\choose(1, 20), Generator\float(0.0, 10.0))
        )->withMaxSize(100)->then(function(array $ratings) {
            $mvId = 1;
            $mockRepo = $this->createMock(ReviewRepository::class);
            $mockRepo->method('getAggregates')->willReturn([
                'count'     => count($ratings),
                'avg_rating'=> array_sum($ratings) / count($ratings),
                'avg_direction' => null, 'avg_photography' => null,
                'avg_music' => null, 'avg_editing' => null, 'avg_creativity' => null,
            ]);

            $mockMvRepo = $this->createMock(MusicVideoRepository::class);
            $mockMvRepo->expects($this->once())->method('updateDenormalized');

            $calculator = new RatingCalculator($mockRepo, $mockMvRepo);
            $stats = $calculator->recalculate($mvId);

            $expected = round(array_sum($ratings) / count($ratings), 2);
            $this->assertEquals($expected, $stats->avgRating);
        });
    }
}
```

```php
// tests/Unit/Ads/AdSelectionServicePropertyTest.php
use Eris\Generator;
use Eris\TestTrait;

class AdSelectionServicePropertyTest extends TestCase {
    use TestTrait;

    /**
     * Feature: music-video-platform, Property 18: Seleção de Anúncio por Menor Entrega
     * Para qualquer conjunto de criativos ativos, o selecionado deve ter o menor delivery_ratio.
     */
    public function testSelectsCreativeWithLowestDeliveryRatio(): void {
        $this->forAll(
            Generator\vector(Generator\choose(2, 10), Generator\choose(0, 1000))
        )->withMaxSize(100)->then(function(array $impressionCounts) {
            $limit = 1000;
            $creatives = array_map(fn($count, $id) => [
                'id' => $id + 1,
                'impression_count' => $count,
                'impression_limit' => $limit,
                'delivery_ratio'   => $count / $limit,
            ], $impressionCounts, array_keys($impressionCounts));

            $mockRepo = $this->createMock(AdCreativeRepository::class);
            $mockRepo->method('findActiveForPosition')->willReturn($creatives);

            $service = new AdSelectionService($mockRepo, $this->createMock(CacheManager::class));
            $selected = $service->selectForPosition(AdPosition::SIDEBAR, null, 'session123');

            $minRatio = min(array_column($creatives, 'delivery_ratio'));
            $this->assertEquals($minRatio, $selected['delivery_ratio']);
        });
    }
}
```

### Cobertura Mínima por Módulo

| Módulo | Cobertura Mínima | Foco |
|---|---|---|
| Reviews | 90% | ReviewService, RatingCalculator, ReviewValidator |
| Ads | 85% | AdSelectionService, ImpressionService |
| UGC | 85% | ContributionService, ModerationService, ReputationService |
| Social | 80% | LikeService, CommentService, FollowService |
| Importer | 80% | ImportJobService, DeduplicationService, FieldMapper |
| Content | 75% | MusicVideoService, ArtistService |
| Auth | 90% | LoginRateLimiter |
| i18n | 80% | LocaleDetector, TranslationService |

### Testes de Integração

Testes de integração verificam o comportamento end-to-end dos endpoints REST com banco de dados real (SQLite em memória ou MySQL de teste):

```php
// tests/Integration/API/MusicVideoEndpointTest.php
class MusicVideoEndpointTest extends WP_REST_TestCase {
    public function testListingReturnsCorrectPaginationMeta(): void {
        // Cria 25 MVs no banco de teste
        // Faz GET /wp-json/mvp/v1/music-videos?per_page=10&page=1
        // Verifica meta.total=25, meta.total_pages=3, count(data)=10
    }

    public function testRateLimitReturns429AfterLimit(): void {
        // Faz 61 requisições do mesmo IP
        // Verifica que a 61ª retorna 429 com Retry-After
    }
}
```

### Configuração do PHPUnit

```xml
<!-- phpunit.xml -->
<phpunit bootstrap="tests/bootstrap.php" colors="true">
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Integration">
            <directory>tests/Integration</directory>
        </testsuite>
    </testsuites>
    <coverage>
        <include>
            <directory>src/Modules</directory>
        </include>
        <report>
            <html outputDirectory="coverage"/>
        </report>
    </coverage>
</phpunit>
```


<?php

declare(strict_types=1);

namespace Vinspe\Support;

/**
 * SchemaInstaller
 *
 * Instala todas as custom tables da plataforma usando dbDelta().
 * Deve ser executado no hook de ativação do tema/plugin.
 *
 * Requirements: 1.1, 1.4, 1.5, 3.3, 4.1, 4.5, 4.6, 4.9,
 *               5.1, 5.2, 5.5, 6.1, 7.1, 8.1, 8.2, 8.5, 8.6
 */
class SchemaInstaller
{
    /** Versão atual do schema — incrementar a cada alteração de DDL. */
    private const SCHEMA_VERSION = '1.0.0';

    /**
     * Registra os hooks do WordPress necessários para executar a instalação.
     *
     * Deve ser chamado a partir do functions.php do tema.
     * Usa after_switch_theme (equivalente ao register_activation_hook para temas)
     * e também verifica a versão do schema a cada carregamento para aplicar
     * migrações incrementais.
     */
    public static function registerHooks(): void
    {
        // Executado quando o tema é ativado (equivalente a register_activation_hook para temas).
        add_action('after_switch_theme', [self::class, 'install']);

        // Garante que migrações sejam aplicadas após atualizações do tema.
        add_action('init', [self::class, 'maybeUpgrade'], 1);
    }

    /**
     * Executa install() somente se a versão do schema armazenada for diferente
     * da versão atual, permitindo migrações incrementais sem re-ativação do tema.
     */
    public static function maybeUpgrade(): void
    {
        $installed = get_option('vinspe_db_version', '');

        if ($installed !== self::SCHEMA_VERSION) {
            self::install();
        }
    }

    /**
     * Executa a instalação/atualização de todas as custom tables.
     */
    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();

        $tables = self::getTableDefinitions($wpdb->prefix, $charset);

        foreach ($tables as $sql) {
            dbDelta($sql);
        }

        update_option('vinspe_db_version', self::SCHEMA_VERSION);

        // Populate static reference data after schema is ready.
        CountriesSeeder::seed();
    }

    /**
     * Retorna todas as definições DDL das custom tables.
     *
     * @param  string $prefix   Prefixo de tabelas do WordPress (ex: "wp_")
     * @param  string $charset  Charset/collation do banco (ex: "DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")
     * @return string[]
     */
    private static function getTableDefinitions(string $prefix, string $charset): array
    {
        return [
            // ----------------------------------------------------------------
            // 1. mv_music_videos — Metadados estendidos do CPT
            // Requirement 1.1
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_music_videos (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                post_id         BIGINT UNSIGNED NOT NULL,
                imvdb_id        BIGINT UNSIGNED NULL,
                slug            VARCHAR(200) NOT NULL,
                release_year    SMALLINT UNSIGNED NULL,
                duration_sec    SMALLINT UNSIGNED NULL,
                aspect_ratio    VARCHAR(10) NULL,
                avg_rating      DECIMAL(4,2) NOT NULL DEFAULT 0.00,
                rating_count    INT UNSIGNED NOT NULL DEFAULT 0,
                avg_direction   DECIMAL(4,2) NULL,
                avg_photography DECIMAL(4,2) NULL,
                avg_music       DECIMAL(4,2) NULL,
                avg_editing     DECIMAL(4,2) NULL,
                avg_creativity  DECIMAL(4,2) NULL,
                like_count      INT UNSIGNED NOT NULL DEFAULT 0,
                thumb_original  VARCHAR(500) NULL,
                thumb_large     VARCHAR(500) NULL,
                thumb_banner    VARCHAR(500) NULL,
                thumb_thumb     VARCHAR(500) NULL,
                title_pt_br     VARCHAR(500) NULL,
                title_en_us     VARCHAR(500) NULL,
                description_pt_br TEXT NULL,
                description_en_us TEXT NULL,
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
                KEY idx_status_rating (status, avg_rating)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 2. mv_relationships — Relacionamentos M:N entre entidades
            // Requirement 1.4
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_relationships (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                music_video_id  BIGINT UNSIGNED NOT NULL,
                entity_post_id  BIGINT UNSIGNED NOT NULL,
                entity_type     ENUM('artist','director','studio','featured_artist') NOT NULL,
                role_notes      VARCHAR(255) NULL,
                sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
                created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mv_entity_type (music_video_id, entity_post_id, entity_type),
                KEY idx_entity_post (entity_post_id),
                KEY idx_mv_type (music_video_id, entity_type)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 3. mv_countries — Países ISO 3166-1
            // Requirement 1.5
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_countries (
                code            CHAR(2) NOT NULL,
                name_pt_br      VARCHAR(100) NOT NULL,
                name_en_us      VARCHAR(100) NOT NULL,
                flag_emoji      CHAR(4) NULL,
                PRIMARY KEY (code)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 4. mv_music_video_countries — Relacionamento MV <-> Country
            // Requirement 1.5
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_music_video_countries (
                music_video_id  BIGINT UNSIGNED NOT NULL,
                country_code    CHAR(2) NOT NULL,
                PRIMARY KEY (music_video_id, country_code),
                KEY idx_country_code (country_code)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 5. mv_reviews — Avaliações de usuários
            // Requirement 3.3
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_reviews (
                id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id             BIGINT UNSIGNED NOT NULL,
                music_video_id      BIGINT UNSIGNED NOT NULL,
                rating              DECIMAL(3,1) NOT NULL,
                rating_direction    DECIMAL(3,1) NULL,
                rating_photography  DECIMAL(3,1) NULL,
                rating_music        DECIMAL(3,1) NULL,
                rating_editing      DECIMAL(3,1) NULL,
                rating_creativity   DECIMAL(3,1) NULL,
                review_text         TEXT NULL,
                like_count          INT UNSIGNED NOT NULL DEFAULT 0,
                status              ENUM('published','hidden','pending') NOT NULL DEFAULT 'published',
                created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_user_mv (user_id, music_video_id),
                KEY idx_mv_rating (music_video_id, rating),
                KEY idx_mv_created (music_video_id, created_at),
                KEY idx_user_id (user_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 6. mv_reviews_history — Histórico de edições de reviews
            // Requirement 3.3 (histórico via mv_reviews_history)
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_reviews_history (
                id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                review_id           BIGINT UNSIGNED NOT NULL,
                user_id             BIGINT UNSIGNED NOT NULL,
                music_video_id      BIGINT UNSIGNED NOT NULL,
                rating              DECIMAL(3,1) NOT NULL,
                rating_direction    DECIMAL(3,1) NULL,
                rating_photography  DECIMAL(3,1) NULL,
                rating_music        DECIMAL(3,1) NULL,
                rating_editing      DECIMAL(3,1) NULL,
                rating_creativity   DECIMAL(3,1) NULL,
                review_text         TEXT NULL,
                snapshot_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_review_id (review_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 7. mv_follows — Relacionamentos de seguir
            // Requirement 4.1
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_follows (
                follower_id     BIGINT UNSIGNED NOT NULL,
                followed_id     BIGINT UNSIGNED NOT NULL,
                created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (follower_id, followed_id),
                KEY idx_followed (followed_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 8. mv_activity — Feed de atividade
            // Requirement 4.5
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_activity (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                actor_id    BIGINT UNSIGNED NOT NULL,
                action_type ENUM('review_published','playlist_add','favorited','followed_user') NOT NULL,
                object_type ENUM('music_video','review','playlist','user') NOT NULL,
                object_id   BIGINT UNSIGNED NOT NULL,
                target_id   BIGINT UNSIGNED NULL,
                created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_actor_created (actor_id, created_at),
                KEY idx_object (object_type, object_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 9. mv_likes — Curtidas
            // Requirement 4.6
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_likes (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id     BIGINT UNSIGNED NOT NULL,
                object_type ENUM('music_video','review','playlist') NOT NULL,
                object_id   BIGINT UNSIGNED NOT NULL,
                created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_user_object (user_id, object_type, object_id),
                KEY idx_object (object_type, object_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 10. mv_comments — Comentários aninhados
            // Requirement 4.9
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_comments (
                id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id      BIGINT UNSIGNED NOT NULL,
                object_type  ENUM('music_video','review') NOT NULL,
                object_id    BIGINT UNSIGNED NOT NULL,
                parent_id    BIGINT UNSIGNED NULL,
                comment_text TEXT NOT NULL,
                status       ENUM('published','hidden','spam','pending') NOT NULL DEFAULT 'published',
                like_count   INT UNSIGNED NOT NULL DEFAULT 0,
                created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_object (object_type, object_id, status),
                KEY idx_parent (parent_id),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 11. mv_playlists — Playlists de usuários
            // Requirement 5.1
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_playlists (
                id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id       BIGINT UNSIGNED NOT NULL,
                title         VARCHAR(255) NOT NULL,
                description   TEXT NULL,
                visibility    ENUM('public','private') NOT NULL DEFAULT 'public',
                thumbnail_url VARCHAR(500) NULL,
                like_count    INT UNSIGNED NOT NULL DEFAULT 0,
                item_count    INT UNSIGNED NOT NULL DEFAULT 0,
                created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user_visibility (user_id, visibility),
                KEY idx_visibility_created (visibility, created_at)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 12. mv_playlist_items — Itens de playlists
            // Requirement 5.2
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_playlist_items (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                playlist_id    BIGINT UNSIGNED NOT NULL,
                music_video_id BIGINT UNSIGNED NOT NULL,
                position       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                added_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_playlist_mv (playlist_id, music_video_id),
                KEY idx_playlist_position (playlist_id, position)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 13. mv_favorites — Favoritos
            // Requirement 5.5
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_favorites (
                user_id        BIGINT UNSIGNED NOT NULL,
                music_video_id BIGINT UNSIGNED NOT NULL,
                added_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, music_video_id),
                KEY idx_user_added (user_id, added_at)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 14. mv_video_embeds — Embeds de vídeo
            // Requirement 7.1
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_video_embeds (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                music_video_id BIGINT UNSIGNED NOT NULL,
                provider       ENUM('youtube','vimeo') NOT NULL,
                external_id    VARCHAR(50) NOT NULL,
                embed_type     ENUM('official','trailer','backstage','interview','live') NOT NULL DEFAULT 'official',
                language       CHAR(5) NULL,
                is_primary     TINYINT(1) NOT NULL DEFAULT 0,
                status         ENUM('active','inactive','pending_verification') NOT NULL DEFAULT 'active',
                created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mv_provider_ext (music_video_id, provider, external_id),
                KEY idx_mv_status (music_video_id, status)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 15. mv_contributions — UGC
            // Requirement 6.1
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_contributions (
                id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id          BIGINT UNSIGNED NOT NULL,
                object_type      ENUM('music_video','artist','director','studio') NOT NULL,
                object_id        BIGINT UNSIGNED NULL,
                payload          JSON NOT NULL,
                status           ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                moderator_id     BIGINT UNSIGNED NULL,
                rejection_reason TEXT NULL,
                created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                reviewed_at      DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_status_created (status, created_at),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 16. mv_entity_history — Histórico de entidades editadas via UGC
            // Requirement 6.1 (mv_entity_history)
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_entity_history (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                object_type     ENUM('music_video','artist','director','studio') NOT NULL,
                object_id       BIGINT UNSIGNED NOT NULL,
                contribution_id BIGINT UNSIGNED NULL,
                snapshot        JSON NOT NULL,
                created_by      BIGINT UNSIGNED NULL,
                created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_object (object_type, object_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 17. mv_ad_campaigns — Campanhas publicitárias
            // Requirement 8.1
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_ad_campaigns (
                id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                title      VARCHAR(255) NOT NULL,
                advertiser VARCHAR(255) NOT NULL,
                start_date DATE NOT NULL,
                end_date   DATE NOT NULL,
                status     ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
                budget     DECIMAL(10,2) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_status_dates (status, start_date, end_date)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 18. mv_ad_creatives — Peças publicitárias
            // Requirement 8.2
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_ad_creatives (
                id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                campaign_id      BIGINT UNSIGNED NOT NULL,
                position         ENUM('home_top','home_mid','sidebar','feed_inline','between_lists','mobile_sticky','header','footer') NOT NULL,
                creative_type    ENUM('image','html') NOT NULL,
                content          TEXT NOT NULL,
                destination_url  VARCHAR(500) NULL,
                impression_limit INT UNSIGNED NULL,
                click_limit      INT UNSIGNED NULL,
                impression_count INT UNSIGNED NOT NULL DEFAULT 0,
                click_count      INT UNSIGNED NOT NULL DEFAULT 0,
                status           ENUM('active','paused','exhausted') NOT NULL DEFAULT 'active',
                created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_position_status (position, status),
                KEY idx_campaign (campaign_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 19. mv_ad_impressions — Impressões de anúncios
            // Requirement 8.5
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_ad_impressions (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                creative_id BIGINT UNSIGNED NOT NULL,
                user_id     BIGINT UNSIGNED NULL,
                session_id  VARCHAR(64) NOT NULL,
                page_url    VARCHAR(500) NOT NULL,
                created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_creative_created (creative_id, created_at),
                KEY idx_session (session_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 20. mv_ad_clicks — Cliques em anúncios
            // Requirement 8.6
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_ad_clicks (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                creative_id     BIGINT UNSIGNED NOT NULL,
                user_id         BIGINT UNSIGNED NULL,
                session_id      VARCHAR(64) NOT NULL,
                destination_url VARCHAR(500) NOT NULL,
                created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_creative_created (creative_id, created_at)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 21. mv_import_jobs — Controle de fila de importação IMVDb
            // Requirement 2.1, 2.7
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_import_jobs (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                job_type       ENUM('manual','scheduled_full','scheduled_incremental') NOT NULL,
                status         ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
                query_params   JSON NULL,
                last_sync_ts   DATETIME NULL,
                total_queued   INT UNSIGNED NOT NULL DEFAULT 0,
                total_inserted INT UNSIGNED NOT NULL DEFAULT 0,
                total_updated  INT UNSIGNED NOT NULL DEFAULT 0,
                total_skipped  INT UNSIGNED NOT NULL DEFAULT 0,
                total_errors   INT UNSIGNED NOT NULL DEFAULT 0,
                started_at     DATETIME NULL,
                completed_at   DATETIME NULL,
                created_by     BIGINT UNSIGNED NULL,
                created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_status (status),
                KEY idx_created (created_at)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 22. mv_import_logs — Log de operações de importação
            // Requirement 2.4
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_import_logs (
                id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                job_id     BIGINT UNSIGNED NOT NULL,
                imvdb_id   BIGINT UNSIGNED NOT NULL,
                action     ENUM('inserted','updated','skipped','error') NOT NULL,
                detail     TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_job_action (job_id, action)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 23. mv_imvdb_map — Mapeamento IMVDb ID <-> ID interno
            // Requirement 2.9
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_imvdb_map (
                imvdb_id       BIGINT UNSIGNED NOT NULL,
                internal_mv_id BIGINT UNSIGNED NOT NULL,
                last_synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (imvdb_id),
                UNIQUE KEY uq_internal (internal_mv_id)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 24. mv_login_attempts — Rate limiting de tentativas de login
            // Requirement 12.5
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_login_attempts (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                ip_address      VARCHAR(45) NOT NULL,
                attempt_count   TINYINT UNSIGNED NOT NULL DEFAULT 1,
                blocked_until   DATETIME NULL,
                last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_ip (ip_address),
                KEY idx_blocked (blocked_until)
            ) ENGINE=InnoDB {$charset};",

            // ----------------------------------------------------------------
            // 25. mv_audit_log — Log de auditoria administrativa
            // Requirement 12.7
            // ----------------------------------------------------------------
            "CREATE TABLE {$prefix}mv_audit_log (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id     BIGINT UNSIGNED NULL,
                action      VARCHAR(100) NOT NULL,
                object_type VARCHAR(50) NULL,
                object_id   BIGINT UNSIGNED NULL,
                context     JSON NULL,
                ip_address  VARCHAR(45) NULL,
                created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user_action (user_id, action),
                KEY idx_action (action),
                KEY idx_created (created_at)
            ) ENGINE=InnoDB {$charset};",
        ];
    }
}

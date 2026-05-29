<?php

declare(strict_types=1);

namespace Vinspe\Modules\Settings;

/**
 * Vinspe Theme Settings — admin page + options.
 *
 * Registers a "Vinspe" menu page in wp-admin with controls for:
 *  - Hero video mode  (latest | most_popular | specific)
 *  - Hero video ID    (when mode = specific)
 */
class Bootstrap
{
    private const OPTION_HERO_MODE = 'vinspe_hero_video_mode';
    private const OPTION_HERO_ID   = 'vinspe_hero_video_id';

    public function __construct(private readonly \Vinspe\Container $container) {}

    public function register(): void
    {
        // add_action('admin_menu', ...) removido — menus gerenciados por Admin\Bootstrap
        add_action('admin_init',    [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueScripts']);
    }

    public function boot(): void
    {
        // Settings module has no boot-time work — hooks are registered in register()
    }

    public function addMenuPage(): void
    {
        add_menu_page(
            __('Vinspe', 'vinspe'),
            __('Vinspe', 'vinspe'),
            'manage_options',
            'vinspe-settings',
            [$this, 'renderPage'],
            'dashicons-video-alt2',
            30,
        );
    }

    public function registerSettings(): void
    {
        register_setting('vinspe_settings', self::OPTION_HERO_MODE, [
            'type'              => 'string',
            'sanitize_callback' => static fn ($v) => in_array($v, ['latest', 'most_popular', 'specific'], true) ? $v : 'most_popular',
            'default'           => 'most_popular',
        ]);

        register_setting('vinspe_settings', self::OPTION_HERO_ID, [
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 0,
        ]);

        add_settings_section(
            'vinspe_hero_section',
            __('Hero da Página Inicial', 'vinspe'),
            static fn () => printf('<p>%s</p>', esc_html__('Configure qual videoclipe aparece em destaque na home.', 'vinspe')),
            'vinspe-settings',
        );

        add_settings_field(
            'vinspe_hero_mode_field',
            __('Modo do hero', 'vinspe'),
            [$this, 'renderModeField'],
            'vinspe-settings',
            'vinspe_hero_section',
        );

        add_settings_field(
            'vinspe_hero_id_field',
            __('Videoclipe específico', 'vinspe'),
            [$this, 'renderIdField'],
            'vinspe-settings',
            'vinspe_hero_section',
        );
    }

    public function renderModeField(): void
    {
        $current = (string) get_option(self::OPTION_HERO_MODE, 'most_popular');
        $options = [
            'most_popular' => __('Mais popular (maior média de avaliações)', 'vinspe'),
            'latest'       => __('Mais recente (último adicionado)', 'vinspe'),
            'specific'     => __('Específico (escolher abaixo)', 'vinspe'),
        ];
        echo '<fieldset>';
        foreach ($options as $value => $label) {
            printf(
                '<label style="display:block;margin-bottom:6px"><input type="radio" name="%s" value="%s"%s> %s</label>',
                esc_attr(self::OPTION_HERO_MODE),
                esc_attr($value),
                checked($current, $value, false),
                esc_html($label),
            );
        }
        echo '</fieldset>';
    }

    public function renderIdField(): void
    {
        global $wpdb;

        $currentId   = (int) get_option(self::OPTION_HERO_ID, 0);
        $currentMode = (string) get_option(self::OPTION_HERO_MODE, 'most_popular');
        $prefix      = $wpdb->prefix;

        // Fetch published videos for the select
        $videos = $wpdb->get_results(
            "SELECT mv.id,
                    COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS title,
                    (
                        SELECT ap.post_title
                        FROM {$prefix}mv_relationships ar
                        INNER JOIN {$prefix}posts ap ON ap.ID = ar.entity_post_id
                        WHERE ar.music_video_id = mv.id
                          AND ar.entity_type IN ('artist','featured_artist')
                        ORDER BY ar.sort_order ASC, ar.id ASC
                        LIMIT 1
                    ) AS artist_name
             FROM {$prefix}mv_music_videos mv
             INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
             WHERE mv.status = 'published' AND p.post_status = 'publish'
             ORDER BY title ASC
             LIMIT 200"
        ) ?: [];

        printf(
            '<select name="%s" id="vinspe_hero_video_id"%s>',
            esc_attr(self::OPTION_HERO_ID),
            $currentMode !== 'specific' ? ' disabled' : '',
        );
        echo '<option value="0">' . esc_html__('— escolha um videoclipe —', 'vinspe') . '</option>';
        foreach ($videos as $mv) {
            printf(
                '<option value="%d"%s>%s — %s</option>',
                (int) $mv->id,
                selected($currentId, (int) $mv->id, false),
                esc_html((string) ($mv->artist_name ?? '')),
                esc_html((string) ($mv->title ?? '')),
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('Só aplicável quando o modo for "Específico".', 'vinspe') . '</p>';
    }

    public function enqueueScripts(string $hook): void
    {
        if ($hook !== 'toplevel_page_vinspe-settings') {
            return;
        }
        // Inline JS: enable/disable the specific select based on radio selection
        add_action('admin_footer', static function (): void {
            ?>
            <script>
            (function() {
                function syncSelect() {
                    var mode = document.querySelector('input[name="<?php echo esc_js(self::OPTION_HERO_MODE); ?>"]:checked');
                    var sel  = document.getElementById('vinspe_hero_video_id');
                    if (!mode || !sel) return;
                    sel.disabled = mode.value !== 'specific';
                }
                document.querySelectorAll('input[name="<?php echo esc_js(self::OPTION_HERO_MODE); ?>"]').forEach(function(r) {
                    r.addEventListener('change', syncSelect);
                });
                syncSelect();
            })();
            </script>
            <?php
        });
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Configurações do Vinspe', 'vinspe'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('vinspe_settings');
                do_settings_sections('vinspe-settings');
                submit_button(__('Salvar', 'vinspe'));
                ?>
            </form>
        </div>
        <?php
    }

    // ── Static helpers used by home.php ────────────────────────────────────

    /**
     * Resolve which music video should be the hero, based on the saved option.
     * Returns a full DB row object or null.
     */
    public static function resolveHeroVideo(): ?object
    {
        global $wpdb;

        $mode = (string) get_option(self::OPTION_HERO_MODE, 'most_popular');
        $id   = (int) get_option(self::OPTION_HERO_ID, 0);
        $prefix = $wpdb->prefix;

        $baseSelect = "SELECT
            mv.*,
            COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS title,
            (
                SELECT ap.post_title
                FROM {$prefix}mv_relationships ar
                INNER JOIN {$prefix}posts ap ON ap.ID = ar.entity_post_id
                WHERE ar.music_video_id = mv.id
                  AND ar.entity_type IN ('artist','featured_artist')
                ORDER BY ar.sort_order ASC, ar.id ASC LIMIT 1
            ) AS artist_name,
            (SELECT ve.provider     FROM {$prefix}mv_video_embeds ve WHERE ve.music_video_id = mv.id AND ve.status = 'active' ORDER BY ve.is_primary DESC, ve.id ASC LIMIT 1) AS embed_provider,
            (SELECT ve.external_id  FROM {$prefix}mv_video_embeds ve WHERE ve.music_video_id = mv.id AND ve.status = 'active' ORDER BY ve.is_primary DESC, ve.id ASC LIMIT 1) AS embed_external_id
         FROM {$prefix}mv_music_videos mv
         INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
         WHERE mv.status = 'published' AND p.post_status = 'publish'";

        $row = null;

        if ($mode === 'specific' && $id > 0) {
            $row = $wpdb->get_row($wpdb->prepare($baseSelect . ' AND mv.id = %d LIMIT 1', $id));
        } elseif ($mode === 'latest') {
            $row = $wpdb->get_row($baseSelect . ' ORDER BY mv.created_at DESC LIMIT 1');
        } else {
            // most_popular
            $row = $wpdb->get_row($baseSelect . ' ORDER BY mv.avg_rating DESC, mv.rating_count DESC LIMIT 1');
        }

        return $row ?: null;
    }

    /**
     * Fetch sub-ratings for the hero video (avg_photography, avg_creativity, etc.)
     * Returns an object with keys avg_photography, avg_creativity, avg_music, avg_editing.
     */
    public static function resolveHeroSubRatings(int $mvId): object
    {
        global $wpdb;

        $prefix = $wpdb->prefix;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                AVG(r.rating_photography) AS avg_photography,
                AVG(r.rating_creativity)  AS avg_creativity,
                AVG(r.rating_music)       AS avg_music,
                AVG(r.rating_editing)     AS avg_editing
             FROM {$prefix}mv_reviews r
             WHERE r.music_video_id = %d AND r.status = 'published'",
            $mvId,
        ));

        return $row ?? (object) [
            'avg_photography' => null,
            'avg_creativity'  => null,
            'avg_music'       => null,
            'avg_editing'     => null,
        ];
    }

    /**
     * Fetch the latest published review for the hero video.
     */
    public static function resolveHeroReview(int $mvId): ?object
    {
        global $wpdb;

        $prefix = $wpdb->prefix;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT
                r.*,
                u.display_name AS author_name,
                avatar.meta_value AS author_avatar_url
             FROM {$prefix}mv_reviews r
             INNER JOIN {$prefix}users u ON u.ID = r.user_id
             LEFT JOIN {$prefix}usermeta avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
             WHERE r.music_video_id = %d AND r.status = 'published'
             ORDER BY r.created_at DESC
             LIMIT 1",
            $mvId,
        )) ?: null;
    }

    /**
     * Fetch the most popular public list containing this video.
     * Checks both mv_playlist_items/mv_playlists and mv_list_items/mv_lists.
     */
    public static function resolveHeroList(int $mvId): ?object
    {
        global $wpdb;

        $prefix = $wpdb->prefix;

        // Try mv_list_items / mv_lists
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT l.title, l.item_count
             FROM {$prefix}mv_list_items li
             INNER JOIN {$prefix}mv_lists l ON l.id = li.list_id
             WHERE li.music_video_id = %d AND l.visibility = 'public'
             ORDER BY l.item_count DESC
             LIMIT 1",
            $mvId,
        )) ?: null;

        // Fallback: mv_playlist_items / mv_playlists
        if ($row === null) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT pl.title, pl.item_count
                 FROM {$prefix}mv_playlist_items pli
                 INNER JOIN {$prefix}mv_playlists pl ON pl.id = pli.playlist_id
                 WHERE pli.music_video_id = %d AND pl.visibility = 'public'
                 ORDER BY pl.item_count DESC
                 LIMIT 1",
                $mvId,
            )) ?: null;
        }

        return $row;
    }

    /**
     * Get the ranking position of the hero video.
     */
    public static function resolveHeroRank(int $mvId): int
    {
        global $wpdb;

        $prefix = $wpdb->prefix;
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$prefix}mv_music_videos mv
             INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
             WHERE mv.status = 'published'
               AND p.post_status = 'publish'
               AND (
                   mv.avg_rating > (SELECT avg_rating FROM {$prefix}mv_music_videos WHERE id = %d)
                   OR (
                       mv.avg_rating = (SELECT avg_rating FROM {$prefix}mv_music_videos WHERE id = %d)
                       AND mv.rating_count > (SELECT rating_count FROM {$prefix}mv_music_videos WHERE id = %d)
                   )
               )",
            $mvId,
            $mvId,
            $mvId,
        ));

        return $count + 1;
    }
}

<?php

declare(strict_types=1);

namespace Vinspe\Modules\Admin;

use Vinspe\Container;

/**
 * Admin module bootstrap.
 *
 * Estrutura do sidebar:
 *
 *   [Dashboard]          ← substitui o WP Dashboard (posição 2)
 *
 *   Catálogo             ← top-level (posição 5)
 *   ├── Videoclipes
 *   ├── Artistas         (link → edit.php?post_type=artist)
 *   ├── Diretores        (link → edit.php?post_type=director)
 *   └── Produtoras       (link → edit.php?post_type=studio)
 *
 *   Comunidade           ← top-level (posição 6)
 *   ├── Avaliações
 *   ├── Contribuições
 *   └── Usuários         (link → users.php)
 *
 *   Publicidade          ← top-level (posição 7) — gerenciado por AdCrudAdminController
 *
 *   Ferramentas Vinspe   ← top-level (posição 8)
 *   ├── Importar IMVDb   (link → tools.php?page=mvp-importer)
 *   └── Configurações
 *
 *   [Media, Pages, Appearance, Plugins, Users, Tools — WP padrão]
 */
final class Bootstrap
{
    private const CAP = 'manage_options';

    public function __construct(
        private readonly Container $container,
    ) {}

    public function register(): void {}

    public function boot(): void
    {
        add_action('admin_menu',            [$this, 'registerMenus']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_body_class',      [$this, 'addBodyClass']);
        add_action('admin_init',            [$this, 'handleAdminActions']);
    }

    /**
     * Handle admin actions (approve/reject contributions, publish/draft videos)
     * BEFORE any output is sent, so wp_redirect() works correctly.
     */
    public function handleAdminActions(): void
    {
        // Only process on our admin pages
        $page = sanitize_key($_GET['page'] ?? '');

        // ── Contributions: approve/reject ──
        if ($page === 'vinspe-contributions') {
            $action = sanitize_key($_GET['action'] ?? '');
            $id     = (int) ($_GET['id'] ?? 0);

            if (in_array($action, ['approve', 'reject'], true) && $id > 0) {
                if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);
                check_admin_referer('vinspe_contribution_action');

                global $wpdb;
                $p = $wpdb->prefix;

                $newStatus = $action === 'approve' ? 'approved' : 'rejected';
                $rejection = $action === 'reject' ? sanitize_textarea_field($_GET['reason'] ?? 'Não atende aos critérios.') : null;

                $data = ['status' => $newStatus];
                if ($rejection !== null) $data['rejection_reason'] = $rejection;

                $wpdb->update("{$p}mv_contributions", $data, ['id' => $id]);

                // If approving, also apply the contribution payload
                if ($action === 'approve') {
                    $this->applyContributionPayload($id);
                }

                wp_redirect(add_query_arg(['page' => 'vinspe-contributions', 'status' => 'pending'], admin_url('admin.php')));
                exit;
            }
        }

        // ── Videos: publish/draft/set_featured ──
        if ($page === 'vinspe-catalog') {
            $action = sanitize_key($_GET['action'] ?? '');
            $id     = (int) ($_GET['id'] ?? 0);

            if (in_array($action, ['publish', 'draft', 'set_featured'], true) && $id > 0) {
                if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);
                check_admin_referer('vinspe_video_action');

                global $wpdb;
                $p = $wpdb->prefix;

                if ($action === 'publish') {
                    $wpdb->update("{$p}mv_music_videos", ['status' => 'published'], ['id' => $id]);
                } elseif ($action === 'draft') {
                    $wpdb->update("{$p}mv_music_videos", ['status' => 'draft'], ['id' => $id]);
                } elseif ($action === 'set_featured') {
                    update_option('vinspe_hero_video_mode', 'specific');
                    update_option('vinspe_hero_video_id', $id);
                }

                wp_redirect(remove_query_arg(['action', 'id', '_wpnonce']));
                exit;
            }
        }
    }

    /**
     * Apply an approved contribution's payload to create the entity.
     */
    private function applyContributionPayload(int $contributionId): void
    {
        global $wpdb;
        $p = $wpdb->prefix;

        $contribution = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$p}mv_contributions WHERE id = %d",
            $contributionId
        ));

        if (!$contribution) return;

        $payload = json_decode($contribution->payload ?? '{}', true);
        if (!is_array($payload) || empty($payload)) return;

        $objectType = $contribution->object_type ?? '';

        // Create the entity based on type
        switch ($objectType) {
            case 'artist':
                $name = $payload['name'] ?? '';
                if ($name === '') return;
                $postId = wp_insert_post([
                    'post_type'   => 'mv_artist',
                    'post_title'  => sanitize_text_field($name),
                    'post_status' => 'publish',
                ]);
                if (!is_wp_error($postId) && $postId > 0) {
                    if (!empty($payload['country_code'])) {
                        update_post_meta($postId, 'country_code', sanitize_text_field($payload['country_code']));
                    }
                    if (!empty($payload['bio'])) {
                        wp_update_post(['ID' => $postId, 'post_content' => sanitize_textarea_field($payload['bio'])]);
                    }
                    if (!empty($payload['genre_name_new'])) {
                        wp_set_object_terms($postId, sanitize_text_field($payload['genre_name_new']), 'mv_genre', true);
                    } elseif (!empty($payload['genre_id'])) {
                        wp_set_object_terms($postId, [(int) $payload['genre_id']], 'mv_genre');
                    }
                    $wpdb->update("{$p}mv_contributions", ['object_id' => $postId], ['id' => $contributionId]);
                }
                break;

            case 'director':
                $name = $payload['name'] ?? '';
                if ($name === '') return;
                $postId = wp_insert_post([
                    'post_type'   => 'mv_director',
                    'post_title'  => sanitize_text_field($name),
                    'post_status' => 'publish',
                ]);
                if (!is_wp_error($postId) && $postId > 0) {
                    if (!empty($payload['country_code'])) {
                        update_post_meta($postId, 'country_code', sanitize_text_field($payload['country_code']));
                    }
                    if (!empty($payload['bio'])) {
                        wp_update_post(['ID' => $postId, 'post_content' => sanitize_textarea_field($payload['bio'])]);
                    }
                    $wpdb->update("{$p}mv_contributions", ['object_id' => $postId], ['id' => $contributionId]);
                }
                break;

            case 'studio':
            case 'company':
                $name = $payload['name'] ?? '';
                if ($name === '') return;
                $postId = wp_insert_post([
                    'post_type'   => 'mv_studio',
                    'post_title'  => sanitize_text_field($name),
                    'post_status' => 'publish',
                ]);
                if (!is_wp_error($postId) && $postId > 0) {
                    if (!empty($payload['country_code'])) {
                        update_post_meta($postId, 'country_code', sanitize_text_field($payload['country_code']));
                    }
                    $wpdb->update("{$p}mv_contributions", ['object_id' => $postId], ['id' => $contributionId]);
                }
                break;

            case 'music_video':
                // Music video contributions are more complex — just mark as approved
                // The admin can manually add the video from the catalog
                break;
        }
    }

    // ── Menus ─────────────────────────────────────────────────────────────

    public function registerMenus(): void
    {
        // ── Remove itens nativos do WP que não fazem sentido aqui ─────────
        remove_menu_page('index.php');         // WP Dashboard (substituído pelo nosso)
        remove_menu_page('edit.php');          // Posts
        remove_menu_page('edit-comments.php'); // Comments
        remove_menu_page('upload.php');        // Media
        remove_menu_page('edit.php?post_type=page'); // Pages
        remove_menu_page('edit.php?post_type=music_video');
        // Remove CPTs de entidades do sidebar — gerenciados dentro de Catálogo
        remove_menu_page('edit.php?post_type=mv_artist');
        remove_menu_page('edit.php?post_type=mv_director');
        remove_menu_page('edit.php?post_type=mv_studio');

        // ── Handler do form de adição manual ─────────────────────────────
        add_action('admin_post_vinspe_add_video', [$this, 'handleAddVideo']);

        // ── SVGs inline para os ícones ────────────────────────────────────
        $icon = static fn(string $path): string =>
            'data:image/svg+xml;base64,' . base64_encode(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="1.8">' . $path . '</svg>'
            );

        // ── 1. Dashboard — substitui o WP Dashboard na posição 2 ─────────
        add_menu_page(
            page_title: 'Dashboard — Vinspe',
            menu_title: 'Dashboard',
            capability: self::CAP,
            menu_slug:  'vinspe-dashboard',
            callback:   [$this, 'renderDashboard'],
            icon_url:   $icon('<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>'),
            position:   2,
        );

        // ── 2. Catálogo — posição 5 ───────────────────────────────────────
        add_menu_page(
            page_title: 'Catálogo',
            menu_title: 'Catálogo',
            capability: self::CAP,
            menu_slug:  'vinspe-catalog',
            callback:   [$this, 'renderVideos'],  // cai direto em Videoclipes
            icon_url:   $icon('<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>'),
            position:   5,
        );

        add_submenu_page(
            parent_slug: 'vinspe-catalog',
            page_title:  'Videoclipes',
            menu_title:  'Videoclipes',
            capability:  self::CAP,
            menu_slug:   'vinspe-catalog',       // mesmo slug — é o item pai
            callback:    [$this, 'renderVideos'],
        );

        // Página de adição manual — registrada mas sem aparecer no sidebar
        add_submenu_page(
            parent_slug: 'vinspe-catalog',
            page_title:  'Adicionar Videoclipe',
            menu_title:  '',    // vazio = oculto no sidebar
            capability:  self::CAP,
            menu_slug:   'vinspe-add-video',
            callback:    [$this, 'renderAddVideo'],
        );

        // Artistas, Diretores e Produtoras — páginas customizadas Vinspe
        add_submenu_page(
            parent_slug: 'vinspe-catalog',
            page_title:  'Artistas',
            menu_title:  'Artistas',
            capability:  self::CAP,
            menu_slug:   'vinspe-artists',
            callback:    [$this, 'renderEntities'],
        );

        add_submenu_page(
            parent_slug: 'vinspe-catalog',
            page_title:  'Diretores',
            menu_title:  'Diretores',
            capability:  self::CAP,
            menu_slug:   'vinspe-directors',
            callback:    [$this, 'renderEntities'],
        );

        add_submenu_page(
            parent_slug: 'vinspe-catalog',
            page_title:  'Produtoras',
            menu_title:  'Produtoras',
            capability:  self::CAP,
            menu_slug:   'vinspe-studios',
            callback:    [$this, 'renderEntities'],
        );

        // ── 3. Comunidade — posição 6 ─────────────────────────────────────
        add_menu_page(
            page_title: 'Comunidade',
            menu_title: 'Comunidade',
            capability: self::CAP,
            menu_slug:  'vinspe-community',
            callback:   [$this, 'renderReviews'],  // cai direto em Avaliações
            icon_url:   $icon('<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'),
            position:   6,
        );

        add_submenu_page(
            parent_slug: 'vinspe-community',
            page_title:  'Avaliações',
            menu_title:  'Avaliações',
            capability:  self::CAP,
            menu_slug:   'vinspe-community',
            callback:    [$this, 'renderReviews'],
        );

        add_submenu_page(
            parent_slug: 'vinspe-community',
            page_title:  'Contribuições',
            menu_title:  'Contribuições',
            capability:  self::CAP,
            menu_slug:   'vinspe-contributions',
            callback:    [$this, 'renderContributions'],
        );

        // Usuários — página customizada Vinspe
        add_submenu_page(
            parent_slug: 'vinspe-community',
            page_title:  'Usuários',
            menu_title:  'Usuários',
            capability:  self::CAP,
            menu_slug:   'vinspe-users',
            callback:    [$this, 'renderUsers'],
        );

        // ── 4. Ferramentas Vinspe — posição 8 ────────────────────────────
        add_menu_page(
            page_title: 'Ferramentas Vinspe',
            menu_title: 'Ferramentas',
            capability: self::CAP,
            menu_slug:  'vinspe-tools',
            callback:   [$this, 'renderSettings'],  // cai em Configurações
            icon_url:   $icon('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>'),
            position:   8,
        );

        // Importar IMVDb — link para a página registrada pelo Importer module
        add_submenu_page(
            parent_slug: 'vinspe-tools',
            page_title:  'Importar IMVDb',
            menu_title:  'Importar IMVDb',
            capability:  self::CAP,
            menu_slug:   'tools.php?page=mvp-importer',
            callback:    null,
        );

        add_submenu_page(
            parent_slug: 'vinspe-tools',
            page_title:  'Configurações',
            menu_title:  'Configurações',
            capability:  self::CAP,
            menu_slug:   'vinspe-settings',
            callback:    [$this, 'renderSettings'],
        );

        // ── Redireciona o WP Dashboard para o nosso ───────────────────────
        // Quando alguém acessa /wp-admin/ (index.php), manda para nossa dashboard.
        add_action('load-index.php', static function (): void {
            if (current_user_can('manage_options')) {
                wp_redirect(admin_url('admin.php?page=vinspe-dashboard'));
                exit;
            }
        });
    }

    // ── Assets ────────────────────────────────────────────────────────────

    public function enqueueAssets(string $hook): void
    {
        $isVinspePage = in_array($hook, [
            'toplevel_page_vinspe-dashboard',
            'toplevel_page_vinspe-catalog',
            'toplevel_page_vinspe-community',
            'toplevel_page_vinspe-tools',
            'toplevel_page_vinspe-ads',
            'tools_page_mvp-importer',
        ], true)
        || str_starts_with($hook, 'vinspe-catalog_page')
        || str_starts_with($hook, 'vinspe-community_page')
        || str_starts_with($hook, 'vinspe-tools_page')
        || str_starts_with($hook, 'vinspe-ads_page')
        || str_starts_with($hook, 'catalogo_page')  // WP pode gerar esse slug traduzido
        || str_starts_with($hook, 'comunidade_page');

        if (!$isVinspePage) {
            return;
        }

        wp_enqueue_style(
            'vinspe-admin',
            get_template_directory_uri() . '/assets/src/css/admin.css',
            [],
            filemtime(get_template_directory() . '/assets/src/css/admin.css'),
        );
    }

    public function addBodyClass(string $classes): string
    {
        $screen = get_current_screen();
        if (!$screen) return $classes;

        $isVinspe = str_starts_with($screen->id, 'toplevel_page_vinspe')
            || str_starts_with($screen->id, 'vinspe-catalog_page')
            || str_starts_with($screen->id, 'vinspe-community_page')
            || str_starts_with($screen->id, 'vinspe-tools_page')
            || str_starts_with($screen->id, 'vinspe-ads_page')
            || str_starts_with($screen->id, 'toplevel_page_vinspe-ads')
            || $screen->id === 'tools_page_mvp-importer';

        if ($isVinspe) {
            $classes .= ' vinspe-admin-page';
        }

        return $classes;
    }

    // ── Page renderers ────────────────────────────────────────────────────

    public function renderDashboard(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;
        $p = $wpdb->prefix;

        $stats = [
            'videos'        => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mv_music_videos WHERE status='published'"),
            'reviews'       => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mv_reviews WHERE status='published'"),
            'users'         => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}"),
            'lists'         => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mv_playlists WHERE visibility='public'"),
            'contributions' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mv_contributions"),
            'avg_rating'    => $wpdb->get_var("SELECT AVG(avg_rating) FROM {$p}mv_music_videos WHERE status='published' AND avg_rating IS NOT NULL AND avg_rating > 0"),
        ];

        $pendingContributions = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mv_contributions WHERE status='pending'");

        $recentReviews = $wpdb->get_results(
            "SELECT r.rating, r.created_at,
                    u.display_name AS author_name,
                    COALESCE(NULLIF(mv.title_pt_br,''), po.post_title) AS mv_title,
                    mv.slug AS mv_slug,
                    (SELECT ep.post_title FROM {$p}mv_relationships er
                     INNER JOIN {$wpdb->posts} ep ON ep.ID = er.entity_post_id
                     WHERE er.music_video_id = mv.id AND er.entity_type IN ('artist','featured_artist')
                     ORDER BY er.sort_order ASC LIMIT 1) AS artist_name
             FROM {$p}mv_reviews r
             INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
             INNER JOIN {$p}mv_music_videos mv ON mv.id = r.music_video_id
             INNER JOIN {$wpdb->posts} po ON po.ID = mv.post_id
             WHERE r.status = 'published'
             ORDER BY r.created_at DESC LIMIT 10"
        ) ?: [];

        $recentUsers = $wpdb->get_results(
            "SELECT ID, display_name, user_login, user_registered
             FROM {$wpdb->users}
             ORDER BY user_registered DESC LIMIT 8"
        ) ?: [];

        $topVideos = $wpdb->get_results(
            "SELECT mv.id, mv.slug, mv.avg_rating, mv.thumb_large, mv.thumb_original,
                    COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
                    (SELECT ep.post_title FROM {$p}mv_relationships er
                     INNER JOIN {$wpdb->posts} ep ON ep.ID = er.entity_post_id
                     WHERE er.music_video_id = mv.id AND er.entity_type IN ('artist','featured_artist')
                     ORDER BY er.sort_order ASC LIMIT 1) AS artist_name
             FROM {$p}mv_music_videos mv
             INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
             WHERE mv.status='published' AND mv.avg_rating IS NOT NULL AND mv.avg_rating > 0
             ORDER BY mv.avg_rating DESC, mv.rating_count DESC
             LIMIT 5"
        ) ?: [];

        include get_template_directory() . '/templates/admin/dashboard.php';
    }

    public function renderVideos(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;
        $p = $wpdb->prefix;

        $search   = sanitize_text_field($_GET['s'] ?? '');
        $statusFilter = sanitize_key($_GET['status'] ?? '');
        $page     = max(1, (int) ($_GET['paged'] ?? 1));
        $perPage  = 25;
        $offset   = ($page - 1) * $perPage;

        // ── Query ──
        $where  = "WHERE 1=1";
        $params = [];

        if ($search !== '') {
            $where .= " AND (COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) LIKE %s OR ep.post_title LIKE %s)";
            $params[] = '%' . $wpdb->esc_like($search) . '%';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }

        if ($statusFilter !== '') {
            $where .= " AND mv.status = %s";
            $params[] = $statusFilter;
        }

        $heroId = (int) get_option('vinspe_hero_video_id', 0);

        $baseSql = "FROM {$p}mv_music_videos mv
                    INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
                    LEFT JOIN {$p}mv_relationships er ON er.music_video_id = mv.id
                        AND er.entity_type IN ('artist','featured_artist')
                        AND er.sort_order = (SELECT MIN(sort_order) FROM {$p}mv_relationships
                                             WHERE music_video_id = mv.id
                                             AND entity_type IN ('artist','featured_artist'))
                    LEFT JOIN {$wpdb->posts} ep ON ep.ID = er.entity_post_id
                    {$where}";

        $totalQuery = !empty($params)
            ? $wpdb->prepare("SELECT COUNT(DISTINCT mv.id) {$baseSql}", ...$params)
            : "SELECT COUNT(DISTINCT mv.id) {$baseSql}";

        $total   = (int) $wpdb->get_var($totalQuery);
        $pages   = (int) ceil($total / $perPage);

        $dataQuery = !empty($params)
            ? $wpdb->prepare(
                "SELECT DISTINCT mv.id, mv.slug, mv.status, mv.avg_rating, mv.rating_count,
                        mv.thumb_large, mv.thumb_original, mv.release_year, mv.created_at,
                        COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
                        ep.post_title AS artist_name, ep.post_name AS artist_slug
                 {$baseSql}
                 ORDER BY mv.created_at DESC
                 LIMIT %d OFFSET %d",
                ...[...$params, $perPage, $offset]
              )
            : $wpdb->prepare(
                "SELECT DISTINCT mv.id, mv.slug, mv.status, mv.avg_rating, mv.rating_count,
                        mv.thumb_large, mv.thumb_original, mv.release_year, mv.created_at,
                        COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
                        ep.post_title AS artist_name, ep.post_name AS artist_slug
                 {$baseSql}
                 ORDER BY mv.created_at DESC
                 LIMIT %d OFFSET %d",
                $perPage, $offset
              );

        $videos = $wpdb->get_results($dataQuery) ?: [];

        // Contadores por status
        $statusCounts = [];
        foreach (['published', 'draft', 'pending'] as $s) {
            $statusCounts[$s] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}mv_music_videos WHERE status = %s", $s
            ));
        }
        $statusCounts['all'] = array_sum($statusCounts);

        include get_template_directory() . '/templates/admin/videos.php';
    }

    public function renderContributions(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;
        $p = $wpdb->prefix;

        $statusFilter = sanitize_key($_GET['status'] ?? 'pending');
        $page    = max(1, (int) ($_GET['paged'] ?? 1));
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        $where  = $statusFilter !== 'all' ? "WHERE c.status = %s" : "WHERE 1=1";
        $params = $statusFilter !== 'all' ? [$statusFilter] : [];

        $total = !empty($params)
            ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}mv_contributions c {$where}", ...$params))
            : (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mv_contributions c");

        $pages = (int) ceil($total / $perPage);

        $baseSql = "SELECT c.*, u.display_name AS author_name, u.user_login AS author_login
                    FROM {$p}mv_contributions c
                    INNER JOIN {$wpdb->users} u ON u.ID = c.user_id
                    {$where}
                    ORDER BY c.created_at DESC
                    LIMIT %d OFFSET %d";

        $contributions = !empty($params)
            ? $wpdb->get_results($wpdb->prepare($baseSql, ...[...$params, $perPage, $offset]))
            : $wpdb->get_results($wpdb->prepare($baseSql, $perPage, $offset));
        $contributions = $contributions ?: [];

        // Contadores
        $statusCounts = [];
        foreach (['pending', 'approved', 'rejected'] as $s) {
            $statusCounts[$s] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}mv_contributions WHERE status=%s", $s
            ));
        }
        $statusCounts['all'] = array_sum($statusCounts);

        include get_template_directory() . '/templates/admin/contributions.php';
    }

    public function renderReviews(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;
        $p = $wpdb->prefix;

        // ── Ações ──
        $action = sanitize_key($_GET['action'] ?? '');
        $id     = (int) ($_GET['id'] ?? 0);

        if ($action === 'delete' && $id > 0 && check_admin_referer('vinspe_review_action')) {
            $wpdb->delete("{$p}mv_reviews", ['id' => $id]);
            wp_redirect(remove_query_arg(['action', 'id', '_wpnonce']));
            exit;
        }

        $search  = sanitize_text_field($_GET['s'] ?? '');
        $page    = max(1, (int) ($_GET['paged'] ?? 1));
        $perPage = 25;
        $offset  = ($page - 1) * $perPage;

        $where  = "WHERE r.status = 'published'";
        $params = [];

        if ($search !== '') {
            $where .= " AND (u.display_name LIKE %s OR COALESCE(NULLIF(mv.title_pt_br,''), po.post_title) LIKE %s OR r.review_text LIKE %s)";
            $like   = '%' . $wpdb->esc_like($search) . '%';
            $params = [$like, $like, $like];
        }

        $countSql = !empty($params)
            ? $wpdb->prepare("SELECT COUNT(*) FROM {$p}mv_reviews r
               INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
               INNER JOIN {$p}mv_music_videos mv ON mv.id = r.music_video_id
               INNER JOIN {$wpdb->posts} po ON po.ID = mv.post_id
               {$where}", ...$params)
            : "SELECT COUNT(*) FROM {$p}mv_reviews r
               INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
               INNER JOIN {$p}mv_music_videos mv ON mv.id = r.music_video_id
               INNER JOIN {$wpdb->posts} po ON po.ID = mv.post_id
               {$where}";

        $total  = (int) $wpdb->get_var($countSql);
        $pages  = (int) ceil($total / $perPage);

        $dataSql = "SELECT r.id, r.rating, r.review_text, r.created_at, r.like_count,
                           u.display_name AS author_name, u.user_login AS author_login,
                           COALESCE(NULLIF(mv.title_pt_br,''), po.post_title) AS mv_title,
                           mv.slug AS mv_slug
                    FROM {$p}mv_reviews r
                    INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
                    INNER JOIN {$p}mv_music_videos mv ON mv.id = r.music_video_id
                    INNER JOIN {$wpdb->posts} po ON po.ID = mv.post_id
                    {$where}
                    ORDER BY r.created_at DESC
                    LIMIT %d OFFSET %d";

        $reviews = !empty($params)
            ? $wpdb->get_results($wpdb->prepare($dataSql, ...[...$params, $perPage, $offset]))
            : $wpdb->get_results($wpdb->prepare($dataSql, $perPage, $offset));
        $reviews = $reviews ?: [];

        include get_template_directory() . '/templates/admin/reviews.php';
    }

    public function renderUsers(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;
        $p = $wpdb->prefix;

        $action = sanitize_key($_GET['action'] ?? '');
        $userId = (int) ($_GET['user_id'] ?? 0);

        // ── Ação: Deletar usuário ──
        if ($action === 'delete' && $userId > 0 && check_admin_referer('vinspe_user_action')) {
            if ($userId !== get_current_user_id()) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($userId);
            }
            wp_redirect(add_query_arg(['page' => 'vinspe-users', 'deleted' => '1'], admin_url('admin.php')));
            exit;
        }

        // ── Ação: Alterar role ──
        if ($action === 'change_role' && $userId > 0 && check_admin_referer('vinspe_user_action')) {
            $newRole = sanitize_key($_GET['role'] ?? '');
            if (in_array($newRole, ['subscriber', 'author', 'editor', 'administrator'], true) && $userId !== get_current_user_id()) {
                $user = new \WP_User($userId);
                $user->set_role($newRole);
            }
            wp_redirect(add_query_arg(['page' => 'vinspe-users'], admin_url('admin.php')));
            exit;
        }

        // ── Ação: Criar usuário ──
        if ($action === 'create' && isset($_POST['user_email']) && check_admin_referer('vinspe_user_create')) {
            $email    = sanitize_email($_POST['user_email'] ?? '');
            $name     = sanitize_text_field($_POST['display_name'] ?? '');
            $role     = in_array($_POST['role'] ?? '', ['subscriber', 'author', 'editor', 'administrator'], true)
                ? sanitize_key($_POST['role']) : 'subscriber';
            $password = $_POST['password'] ?? '';

            if ($email !== '' && !email_exists($email)) {
                $username = sanitize_user(strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name ?: explode('@', $email)[0])));
                $base = $username;
                $i = 1;
                while (username_exists($username)) { $username = $base . $i++; }

                $uid = wp_create_user($username, $password ?: wp_generate_password(12), $email);
                if (!is_wp_error($uid)) {
                    wp_update_user(['ID' => $uid, 'display_name' => $name ?: $username]);
                    $u = new \WP_User($uid);
                    $u->set_role($role);
                }
            }
            wp_redirect(add_query_arg(['page' => 'vinspe-users', 'created' => '1'], admin_url('admin.php')));
            exit;
        }

        // ── Ação: Editar usuário (salvar) ──
        if ($action === 'save_edit' && $userId > 0 && check_admin_referer('vinspe_user_edit')) {
            $name  = sanitize_text_field($_POST['display_name'] ?? '');
            $email = sanitize_email($_POST['user_email'] ?? '');
            $role  = in_array($_POST['role'] ?? '', ['subscriber', 'author', 'editor', 'administrator'], true)
                ? sanitize_key($_POST['role']) : null;

            $data = ['ID' => $userId];
            if ($name !== '')  $data['display_name'] = $name;
            if ($email !== '') $data['user_email']   = $email;
            wp_update_user($data);

            if ($role !== null && $userId !== get_current_user_id()) {
                $u = new \WP_User($userId);
                $u->set_role($role);
            }

            // Senha
            $newPwd = $_POST['new_password'] ?? '';
            if ($newPwd !== '') {
                wp_set_password($newPwd, $userId);
            }

            wp_redirect(add_query_arg(['page' => 'vinspe-users', 'updated' => '1'], admin_url('admin.php')));
            exit;
        }

        // ── Página: Editar usuário (form) ──
        if ($action === 'edit' && $userId > 0) {
            $editUser = get_user_by('id', $userId);
            if (!$editUser) wp_die('Usuário não encontrado', 404);

            $reviewCount = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}mv_reviews WHERE user_id = %d AND status = 'published'", $userId));
            $listCount = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}mv_playlists WHERE user_id = %d", $userId));
            $avatarUrl = (string) get_user_meta($userId, 'vinspe_avatar_url', true);

            include get_template_directory() . '/templates/admin/user-edit.php';
            return;
        }

        // ── Página: Adicionar usuário (form) ──
        if ($action === 'new') {
            include get_template_directory() . '/templates/admin/user-new.php';
            return;
        }

        // ── Listagem ──
        $search    = sanitize_text_field($_GET['s'] ?? '');
        $roleFilter = sanitize_key($_GET['role'] ?? '');
        $page      = max(1, (int) ($_GET['paged'] ?? 1));
        $perPage   = 25;
        $offset    = ($page - 1) * $perPage;

        $args = [
            'number'  => $perPage,
            'offset'  => $offset,
            'orderby' => 'registered',
            'order'   => 'DESC',
        ];

        if ($search !== '') $args['search'] = '*' . $search . '*';
        if ($roleFilter !== '') $args['role'] = $roleFilter;

        $userQuery = new \WP_User_Query($args);
        $users     = $userQuery->get_results();
        $total     = (int) $userQuery->get_total();
        $pages     = (int) ceil($total / $perPage);

        // Contagem de reviews por usuário
        $reviewCounts = [];
        if (!empty($users)) {
            $uids = array_map(fn($u) => (int) $u->ID, $users);
            $ph   = implode(',', array_fill(0, count($uids), '%d'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT user_id, COUNT(*) AS cnt FROM {$p}mv_reviews WHERE user_id IN ({$ph}) AND status='published' GROUP BY user_id",
                ...$uids
            )) ?: [];
            foreach ($rows as $r) $reviewCounts[(int) $r->user_id] = (int) $r->cnt;
        }

        // Contagem por role
        $roleCounts = [];
        foreach (['administrator', 'editor', 'author', 'subscriber'] as $r) {
            $rq = new \WP_User_Query(['role' => $r, 'count_total' => true, 'number' => 0]);
            $roleCounts[$r] = (int) $rq->get_total();
        }
        $roleCounts['all'] = array_sum($roleCounts);

        $deleted = !empty($_GET['deleted']);
        $created = !empty($_GET['created']);
        $updated = !empty($_GET['updated']);

        include get_template_directory() . '/templates/admin/users.php';
    }

    public function renderEntities(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;

        // Detecta qual tipo de entidade baseado no slug da página
        $pageSlug = sanitize_key($_GET['page'] ?? '');
        $config   = match ($pageSlug) {
            'vinspe-artists'   => ['post_type' => 'mv_artist',   'label' => 'Artistas',   'singular' => 'Artista',   'icon' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>', 'url_prefix' => '/artista/'],
            'vinspe-directors' => ['post_type' => 'mv_director', 'label' => 'Diretores',  'singular' => 'Diretor',   'icon' => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>', 'url_prefix' => '/diretor/'],
            'vinspe-studios'   => ['post_type' => 'mv_studio',   'label' => 'Produtoras', 'singular' => 'Produtora', 'icon' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>', 'url_prefix' => '/produtora/'],
            default => null,
        };

        if ($config === null) wp_die('Tipo inválido', 400);

        $postType  = $config['post_type'];
        $label     = $config['label'];
        $singular  = $config['singular'];
        $icon      = $config['icon'];
        $urlPrefix = $config['url_prefix'];

        // ── Ações ──
        $action = sanitize_key($_GET['action'] ?? '');
        $id     = (int) ($_GET['id'] ?? 0);

        // Deletar
        if ($action === 'delete' && $id > 0 && check_admin_referer('vinspe_entity_action')) {
            wp_delete_post($id, true);
            wp_redirect(remove_query_arg(['action', 'id', '_wpnonce']));
            exit;
        }

        // Criar novo
        if ($action === 'create' && isset($_POST['entity_name']) && check_admin_referer('vinspe_entity_create')) {
            $name = sanitize_text_field($_POST['entity_name']);
            if ($name !== '') {
                wp_insert_post([
                    'post_type'   => $postType,
                    'post_title'  => $name,
                    'post_status' => 'publish',
                    'post_author' => get_current_user_id(),
                ]);
            }
            wp_redirect(add_query_arg(['page' => $pageSlug, 'created' => '1'], admin_url('admin.php')));
            exit;
        }

        // ── Query ──
        $search  = sanitize_text_field($_GET['s'] ?? '');
        $page    = max(1, (int) ($_GET['paged'] ?? 1));
        $perPage = 30;

        $args = [
            'post_type'      => $postType,
            'posts_per_page' => $perPage,
            'paged'          => $page,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'post_status'    => 'publish',
        ];

        if ($search !== '') {
            $args['s'] = $search;
        }

        $query    = new \WP_Query($args);
        $entities = $query->posts;
        $total    = (int) $query->found_posts;
        $pages    = (int) $query->max_num_pages;

        // Contagem de videoclipes por entidade
        $p = $wpdb->prefix;
        $entityType = match ($postType) {
            'mv_artist'   => 'artist',
            'mv_director' => 'director',
            'mv_studio'   => 'studio',
            default       => 'artist',
        };

        $videoCounts = [];
        if (!empty($entities)) {
            $entityIds = array_map(fn($e) => (int) $e->ID, $entities);
            $ph = implode(',', array_fill(0, count($entityIds), '%d'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT entity_post_id, COUNT(*) AS cnt
                 FROM {$p}mv_relationships
                 WHERE entity_post_id IN ({$ph}) AND entity_type = %s
                 GROUP BY entity_post_id",
                ...[...$entityIds, $entityType]
            )) ?: [];
            foreach ($rows as $r) {
                $videoCounts[(int) $r->entity_post_id] = (int) $r->cnt;
            }
        }

        $created = !empty($_GET['created']);

        include get_template_directory() . '/templates/admin/entities.php';
    }

    public function renderSettings(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        // Delega para o Settings\Bootstrap original mas com layout Vinspe
        /** @var \Vinspe\Modules\Settings\Bootstrap $settings */
        $settings = new \Vinspe\Modules\Settings\Bootstrap($this->container);
        include get_template_directory() . '/templates/admin/settings.php';
    }

    // ── Adicionar vídeo manualmente ──────────────────────────────────────

    public function renderAddVideo(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);

        global $wpdb;
        $p = $wpdb->prefix;

        $error   = sanitize_text_field($_GET['error']   ?? '');
        $success = (int) ($_GET['created'] ?? 0);

        // Carrega listas para os selects
        $artists   = get_posts(['post_type' => 'mv_artist',   'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'post_status' => 'publish']);
        $directors = get_posts(['post_type' => 'mv_director', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'post_status' => 'publish']);
        $studios   = get_posts(['post_type' => 'mv_studio',   'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'post_status' => 'publish']);
        $genres    = get_terms(['taxonomy' => 'mv_genre', 'hide_empty' => false]);

        include get_template_directory() . '/templates/admin/video-form.php';
    }

    public function handleAddVideo(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Acesso negado', 403);
        check_admin_referer('vinspe_add_video');

        global $wpdb;
        $p = $wpdb->prefix;

        // ── Sanitização ───────────────────────────────────────────────────
        $titlePtBr  = sanitize_text_field($_POST['title_pt_br'] ?? '');
        $titleEnUs  = sanitize_text_field($_POST['title_en_us'] ?? '') ?: null;
        $descPtBr   = sanitize_textarea_field($_POST['description_pt_br'] ?? '') ?: null;
        $releaseYear = isset($_POST['release_year']) && $_POST['release_year'] !== ''
            ? (int) $_POST['release_year'] : null;
        $status     = in_array($_POST['status'] ?? '', ['draft', 'pending', 'published'], true)
            ? sanitize_key($_POST['status']) : 'draft';
        $artistId   = (int) ($_POST['artist_id'] ?? 0);
        $directorId = (int) ($_POST['director_id'] ?? 0);
        $studioId   = (int) ($_POST['studio_id'] ?? 0);
        $videoUrl   = sanitize_url($_POST['video_url'] ?? '');
        $thumbUrl   = sanitize_url($_POST['thumb_url'] ?? '') ?: null;
        $genreIds   = array_map('intval', (array) ($_POST['genres'] ?? []));

        $listUrl = admin_url('admin.php?page=vinspe-catalog');
        $addUrl  = admin_url('admin.php?page=vinspe-add-video');

        if ($titlePtBr === '') {
            wp_redirect(add_query_arg('error', 'title_required', $addUrl));
            exit;
        }

        // Validação: published exige artista
        if ($status === 'published' && $artistId === 0) {
            wp_redirect(add_query_arg('error', 'artist_required_for_publish', $addUrl));
            exit;
        }

        // ── Parse do URL do vídeo ─────────────────────────────────────────
        $provider   = null;
        $externalId = null;

        if ($videoUrl !== '') {
            if (preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $videoUrl, $m)) {
                $provider   = 'youtube';
                $externalId = $m[1];
            } elseif (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $videoUrl, $m)) {
                $provider   = 'vimeo';
                $externalId = $m[1];
            } else {
                // URL inválida — trata como ID direto se for curto
                if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoUrl)) {
                    $provider   = 'youtube';
                    $externalId = $videoUrl;
                }
            }
        }

        // ── Transação ─────────────────────────────────────────────────────
        $wpdb->query('START TRANSACTION');

        try {
            // 1. WP post
            $postId = wp_insert_post([
                'post_type'   => 'music_video',
                'post_title'  => $titlePtBr,
                'post_status' => $status === 'published' ? 'publish' : 'draft',
                'post_author' => get_current_user_id(),
            ], true);

            if (is_wp_error($postId)) {
                throw new \RuntimeException($postId->get_error_message());
            }

            // 2. Slug único
            $baseSlug = sanitize_title($titlePtBr);
            $slug     = $baseSlug;
            $i        = 1;
            while ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}mv_music_videos WHERE slug=%s", $slug)) > 0) {
                $slug = $baseSlug . '-' . $i++;
            }

            // 3. Insert em mv_music_videos
            $data = [
                'post_id'          => $postId,
                'slug'             => $slug,
                'title_pt_br'      => $titlePtBr,
                'status'           => $status,
            ];
            if ($titleEnUs !== null) $data['title_en_us']       = $titleEnUs;
            if ($descPtBr  !== null) $data['description_pt_br'] = $descPtBr;
            if ($releaseYear !== null) $data['release_year']    = $releaseYear;
            if ($thumbUrl !== null) {
                $data['thumb_original'] = $thumbUrl;
                $data['thumb_large']    = $thumbUrl;
            }

            $wpdb->insert("{$p}mv_music_videos", $data);
            $mvId = (int) $wpdb->insert_id;

            if ($mvId === 0) {
                wp_delete_post($postId, true);
                throw new \RuntimeException('Falha ao inserir na tabela mv_music_videos.');
            }

            // 4. Relacionamentos
            if ($artistId > 0) {
                $wpdb->insert("{$p}mv_relationships", [
                    'music_video_id'  => $mvId,
                    'entity_post_id'  => $artistId,
                    'entity_type'     => 'artist',
                    'sort_order'      => 0,
                ]);
            }

            if ($directorId > 0) {
                $wpdb->insert("{$p}mv_relationships", [
                    'music_video_id'  => $mvId,
                    'entity_post_id'  => $directorId,
                    'entity_type'     => 'director',
                    'sort_order'      => 0,
                ]);
            }

            if ($studioId > 0) {
                $wpdb->insert("{$p}mv_relationships", [
                    'music_video_id'  => $mvId,
                    'entity_post_id'  => $studioId,
                    'entity_type'     => 'studio',
                    'sort_order'      => 0,
                ]);
            }

            // 5. Embed
            if ($provider !== null && $externalId !== null) {
                $wpdb->insert("{$p}mv_video_embeds", [
                    'music_video_id' => $mvId,
                    'provider'       => $provider,
                    'external_id'    => $externalId,
                    'embed_type'     => 'official',
                    'is_primary'     => 1,
                    'status'         => 'active',
                ]);
            }

            // 6. Gêneros
            if (!empty($genreIds)) {
                wp_set_object_terms($postId, $genreIds, 'mv_genre');
            }

            $wpdb->query('COMMIT');

            wp_redirect(add_query_arg(['created' => $mvId], $listUrl));
            exit;

        } catch (\Throwable $e) {
            $wpdb->query('ROLLBACK');
            wp_redirect(add_query_arg('error', urlencode($e->getMessage()), $addUrl));
            exit;
        }
    }
}

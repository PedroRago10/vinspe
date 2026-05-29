<?php
declare(strict_types=1);
/**
 * Detalhe de entidade: /artista/{slug}, /diretor/{slug}, /produtora/{slug}
 */

global $wpdb;
$prefix     = $wpdb->prefix;
$entityType = sanitize_key((string) get_query_var('vinspe_entity_type', 'artist'));
$entitySlug = sanitize_title((string) get_query_var('vinspe_entity_slug', ''));

$_isEn = vinspe_lang() === 'en';
$config = [
    'artist'   => ['label' => $_isEn ? 'Artist'   : 'Artista',   'plural' => $_isEn ? 'Artists'   : 'Artistas',   'post_type' => 'mv_artist',   'url_prefix' => $_isEn ? 'artist'   : 'artista',   'list_url' => $_isEn ? home_url('/en/artists')   : home_url('/artistas')],
    'director' => ['label' => $_isEn ? 'Director' : 'Diretor',   'plural' => $_isEn ? 'Directors' : 'Diretores',  'post_type' => 'mv_director', 'url_prefix' => $_isEn ? 'director' : 'diretor',   'list_url' => $_isEn ? home_url('/en/directors') : home_url('/diretores')],
    'studio'   => ['label' => $_isEn ? 'Studio'   : 'Produtora', 'plural' => $_isEn ? 'Studios'   : 'Produtoras', 'post_type' => 'mv_studio',   'url_prefix' => $_isEn ? 'studio'   : 'produtora', 'list_url' => $_isEn ? home_url('/en/studios')   : home_url('/produtoras')],
];
$cfg = $config[$entityType] ?? $config['artist'];

// Buscar entidade pelo slug
$entity = get_page_by_path($entitySlug, OBJECT, $cfg['post_type']);

if (!$entity) {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    include get_query_template('404');
    exit;
}

$entityId   = (int) $entity->ID;
$entityName = $entity->post_title;
$bio        = get_post_field('post_content', $entityId) ?: (string) get_post_meta($entityId, 'bio', true);
$country    = (string) get_post_meta($entityId, 'country_code', true);
$website    = (string) get_post_meta($entityId, 'website_url', true);
$thumb      = get_the_post_thumbnail_url($entityId, 'large') ?: '';

// Videoclipes desta entidade
$mvRows = $wpdb->get_results($wpdb->prepare(
    "SELECT mv.*,
            COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
            (SELECT ap.post_title FROM {$prefix}mv_relationships ar2
             INNER JOIN {$wpdb->posts} ap ON ap.ID = ar2.entity_post_id
             WHERE ar2.music_video_id = mv.id AND ar2.entity_type IN ('artist','featured_artist')
             ORDER BY ar2.sort_order ASC LIMIT 1) AS artist_name
     FROM {$prefix}mv_relationships r
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE r.entity_post_id = %d AND mv.status = 'published'
     ORDER BY mv.avg_rating DESC, mv.rating_count DESC, mv.release_year DESC",
    $entityId
)) ?: [];

$mvCount   = count($mvRows);
$avgRating = $mvCount > 0 ? array_sum(array_map(fn($m) => (float)$m->avg_rating, $mvRows)) / $mvCount : null;

// Colaborações (para artistas: diretores que trabalharam com eles; para diretores: artistas)
$collaboratorType = $entityType === 'artist' ? 'director' : 'artist';
$collaboratorPostType = $entityType === 'artist' ? 'mv_director' : 'mv_artist';
$collabs = $wpdb->get_results($wpdb->prepare(
    "SELECT cp.ID, cp.post_title, cp.post_name, COUNT(*) as collab_count
     FROM {$prefix}mv_relationships r1
     INNER JOIN {$prefix}mv_relationships r2 ON r2.music_video_id = r1.music_video_id
     INNER JOIN {$wpdb->posts} cp ON cp.ID = r2.entity_post_id AND cp.post_type = %s
     WHERE r1.entity_post_id = %d AND r2.entity_post_id != %d
     GROUP BY cp.ID ORDER BY collab_count DESC LIMIT 6",
    $collaboratorPostType, $entityId, $entityId
)) ?: [];

// Listas que contêm videoclipes desta entidade
$inLists = $wpdb->get_results($wpdb->prepare(
    "SELECT DISTINCT pl.id, pl.title, pl.slug, pl.item_count,
            u.display_name AS creator_name, u.user_login AS creator_slug
     FROM {$prefix}mv_playlist_items pi
     INNER JOIN {$prefix}mv_relationships r ON r.music_video_id = pi.music_video_id
     INNER JOIN {$prefix}mv_playlists pl ON pl.id = pi.playlist_id
     INNER JOIN {$wpdb->users} u ON u.ID = pl.user_id
     WHERE r.entity_post_id = %d AND pl.visibility = 'public'
     ORDER BY pl.item_count DESC LIMIT 6",
    $entityId
)) ?: [];

include get_template_directory() . '/templates/pages/entity-detail.php';

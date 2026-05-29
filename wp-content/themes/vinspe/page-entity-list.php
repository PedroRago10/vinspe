<?php
declare(strict_types=1);
/**
 * Listagem de entidades: /artistas, /diretores, /produtoras
 */

global $wpdb;
$prefix    = $wpdb->prefix;
$entityType = sanitize_key((string) get_query_var('vinspe_entity_list', 'artist'));
$search     = sanitize_text_field((string) ($_GET['busca'] ?? ''));
$paged      = max(1, (int) ($_GET['paged'] ?? 1));
$perPage    = 24;
$offset     = ($paged - 1) * $perPage;

// Config por tipo
$_isEn = vinspe_lang() === 'en';
$config = [
    'artist'   => ['label' => $_isEn ? 'Artists'   : 'Artistas',   'singular' => $_isEn ? 'Artist'   : 'Artista',   'post_type' => 'mv_artist',   'url_prefix' => $_isEn ? 'artist'   : 'artista',   'eyebrow' => $_isEn ? 'Who makes the music'    : 'Quem faz a música', 'icon' => '🎤'],
    'director' => ['label' => $_isEn ? 'Directors' : 'Diretores',  'singular' => $_isEn ? 'Director' : 'Diretor',   'post_type' => 'mv_director', 'url_prefix' => $_isEn ? 'director' : 'diretor',   'eyebrow' => $_isEn ? 'Who creates the visuals' : 'Quem faz o visual',  'icon' => '🎥'],
    'studio'   => ['label' => $_isEn ? 'Studios'   : 'Produtoras', 'singular' => $_isEn ? 'Studio'   : 'Produtora', 'post_type' => 'mv_studio',   'url_prefix' => $_isEn ? 'studio'   : 'produtora', 'eyebrow' => $_isEn ? 'Who produces everything' : 'Quem produz tudo',   'icon' => '🏢'],
];
$cfg = $config[$entityType] ?? $config['artist'];

// Query args
$args = [
    'post_type'      => $cfg['post_type'],
    'post_status'    => 'publish',
    'posts_per_page' => $perPage,
    'offset'         => $offset,
    'orderby'        => 'title',
    'order'          => 'ASC',
];
if ($search !== '') {
    $args['s'] = $search;
    $args['orderby'] = 'relevance';
}

$query    = new WP_Query($args);
$entities = $query->posts;
$total    = $query->found_posts;
$totalPages = ceil($total / $perPage);

// Para cada entidade, buscar contagem de videoclipes e bio
$entityData = [];
foreach ($entities as $post) {
    $mvCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_relationships r
         INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
         WHERE r.entity_post_id = %d AND mv.status = 'published'",
        $post->ID
    ));

    $bio = get_post_meta($post->ID, 'bio', true) ?: '';
    $country = get_post_meta($post->ID, 'country_code', true) ?: '';
    $thumb = get_the_post_thumbnail_url($post->ID, 'thumbnail') ?: '';

    $entityData[$post->ID] = [
        'mv_count' => $mvCount,
        'bio'      => $bio,
        'country'  => $country,
        'thumb'    => $thumb,
        'url'      => $_isEn
            ? home_url('/en/' . $cfg['url_prefix'] . '/' . $post->post_name)
            : home_url('/' . $cfg['url_prefix'] . '/' . $post->post_name),
    ];
}

// Top entidades (por contagem de videoclipes)
$topEntities = $wpdb->get_results($wpdb->prepare(
    "SELECT p.ID, p.post_title, p.post_name, COUNT(*) as mv_count
     FROM {$wpdb->posts} p
     INNER JOIN {$prefix}mv_relationships r ON r.entity_post_id = p.ID
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
     WHERE p.post_type = %s AND p.post_status = 'publish' AND mv.status = 'published'
     GROUP BY p.ID ORDER BY mv_count DESC LIMIT 5",
    $cfg['post_type']
)) ?: [];

$currentUrl = $_isEn
    ? home_url('/en/' . ($entityType === 'artist' ? 'artists' : ($entityType === 'director' ? 'directors' : 'studios')))
    : home_url('/' . ($entityType === 'artist' ? 'artistas' : ($entityType === 'director' ? 'diretores' : 'produtoras')));

include get_template_directory() . '/templates/pages/entity-list.php';

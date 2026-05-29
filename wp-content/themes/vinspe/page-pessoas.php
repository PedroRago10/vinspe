<?php
declare(strict_types=1);
/**
 * Página unificada: /pessoas
 * Artistas + Diretores + Produtoras com tabs, busca e estatísticas
 */

global $wpdb;
$prefix  = $wpdb->prefix;
$tab     = sanitize_key((string) ($_GET['tab'] ?? 'artistas'));
$search  = sanitize_text_field((string) ($_GET['busca'] ?? ''));
$paged   = max(1, (int) ($_GET['paged'] ?? 1));
$perPage = 24;
$offset  = ($paged - 1) * $perPage;

// Tabs válidas
$validTabs = ['artistas', 'diretores', 'produtoras'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'artistas';
}

// Config por tab
$isLangEn = vinspe_lang() === 'en';
$tabConfig = [
    'artistas'   => [
        'label'      => $isLangEn ? 'Artists'   : 'Artistas',
        'singular'   => $isLangEn ? 'Artist'    : 'Artista',
        'post_type'  => 'mv_artist',
        'url_prefix' => $isLangEn ? 'artist'    : 'artista',
        'eyebrow'    => $isLangEn ? 'Who makes the music'    : 'Quem faz a música',
        'desc'       => $isLangEn ? 'The artists behind the most iconic music videos in the catalog.' : 'Os artistas por trás dos videoclipes mais marcantes do catálogo.',
    ],
    'diretores'  => [
        'label'      => $isLangEn ? 'Directors' : 'Diretores',
        'singular'   => $isLangEn ? 'Director'  : 'Diretor',
        'post_type'  => 'mv_director',
        'url_prefix' => $isLangEn ? 'director'  : 'diretor',
        'eyebrow'    => $isLangEn ? 'Who creates the visuals' : 'Quem cria o visual',
        'desc'       => $isLangEn ? 'Directors who turn music into unique visual experiences.' : 'Diretores que transformam músicas em experiências visuais únicas.',
    ],
    'produtoras' => [
        'label'      => $isLangEn ? 'Studios'   : 'Produtoras',
        'singular'   => $isLangEn ? 'Studio'    : 'Produtora',
        'post_type'  => 'mv_studio',
        'url_prefix' => $isLangEn ? 'studio'    : 'produtora',
        'eyebrow'    => $isLangEn ? 'Who produces everything' : 'Quem produz tudo',
        'desc'       => $isLangEn ? 'Studios and production houses behind the best clips.' : 'Estúdios e produtoras que viabilizam os melhores clipes.',
    ],
];
$cfg = $tabConfig[$tab];

// Contagens totais para cada tab (independente de busca)
$counts = [];
foreach ($tabConfig as $key => $c) {
    $counts[$key] = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'",
        $c['post_type']
    ));
}

// Query da tab ativa
$args = [
    'post_type'      => $cfg['post_type'],
    'post_status'    => 'publish',
    'posts_per_page' => $perPage,
    'offset'         => $offset,
    'orderby'        => 'title',
    'order'          => 'ASC',
];
if ($search !== '') {
    $args['s']       = $search;
    $args['orderby'] = 'relevance';
}

$query      = new WP_Query($args);
$entities   = $query->posts;
$total      = $query->found_posts;
$totalPages = (int) ceil($total / $perPage);

// Enriquecer cada entidade com contagem de clipes + bio + thumb
$entityData = [];
foreach ($entities as $post) {
    $mvCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_relationships r
         INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
         WHERE r.entity_post_id = %d AND mv.status = 'published'",
        $post->ID
    ));

    $entityData[$post->ID] = [
        'mv_count' => $mvCount,
        'bio'      => (string) (get_post_meta($post->ID, 'bio', true) ?: ''),
        'country'  => (string) (get_post_meta($post->ID, 'country_code', true) ?: ''),
        'thumb'    => (string) (get_the_post_thumbnail_url($post->ID, 'thumbnail') ?: ''),
        'url'      => $isLangEn
            ? home_url('/en/' . $cfg['url_prefix'] . '/' . $post->post_name)
            : home_url('/' . $cfg['url_prefix'] . '/' . $post->post_name),
    ];
}

// Top 5 da tab ativa
$topEntities = $wpdb->get_results($wpdb->prepare(
    "SELECT p.ID, p.post_title, p.post_name, COUNT(*) as mv_count
     FROM {$wpdb->posts} p
     INNER JOIN {$prefix}mv_relationships r ON r.entity_post_id = p.ID
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
     WHERE p.post_type = %s AND p.post_status = 'publish' AND mv.status = 'published'
     GROUP BY p.ID ORDER BY mv_count DESC LIMIT 5",
    $cfg['post_type']
)) ?: [];

$currentUrl  = vinspe_lang() === 'en' ? home_url('/en/people') : home_url('/pessoas');
$totalPeople = array_sum($counts);

include get_template_directory() . '/templates/pages/pessoas.php';

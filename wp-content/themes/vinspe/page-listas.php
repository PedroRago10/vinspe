<?php

declare(strict_types=1);

/**
 * Route handler: /listas
 *
 * Página de descoberta de listas da comunidade + feed social.
 * Segue o mesmo padrão de page-videoclipes.php e page-rankings.php.
 */

global $wpdb;
$prefix = $wpdb->prefix;

$currentUserId = get_current_user_id();
$isLoggedIn    = $currentUserId > 0;
$order         = sanitize_key((string) ($_GET['order'] ?? 'recent'));
if (!in_array($order, ['recent', 'popular'], true)) $order = 'recent';

// ── Helper: busca listas públicas da comunidade (server-side, primeira página) ──

$communityLists = $wpdb->get_results($wpdb->prepare(
    "SELECT p.id, p.slug, p.title, p.description, p.visibility, p.item_count,
            p.thumbnail_url, p.created_at, p.updated_at,
            u.display_name AS author_name, u.user_login AS author_slug,
            um.meta_value AS author_avatar_url
     FROM {$prefix}mv_playlists p
     INNER JOIN {$wpdb->users} u ON u.ID = p.user_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
     WHERE p.visibility = 'public'
     ORDER BY " . ($order === 'popular' ? 'p.item_count DESC, p.created_at DESC' : 'p.created_at DESC') . "
     LIMIT %d OFFSET 0",
    20
)) ?: [];

$communityTotal = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_playlists WHERE visibility = 'public'");

// ── Feed social: listas de quem o usuário segue ──

$feedLists = [];
$feedTotal = 0;

if ($isLoggedIn) {
    $feedLists = $wpdb->get_results($wpdb->prepare(
        "SELECT p.id, p.slug, p.title, p.description, p.visibility, p.item_count,
                p.thumbnail_url, p.created_at, p.updated_at,
                u.display_name AS author_name, u.user_login AS author_slug,
                um.meta_value AS author_avatar_url
         FROM {$prefix}mv_playlists p
         INNER JOIN {$prefix}mv_follows f ON f.followed_id = p.user_id AND f.follower_id = %d
         INNER JOIN {$wpdb->users} u ON u.ID = p.user_id
         LEFT JOIN {$wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
         WHERE p.visibility = 'public'
         ORDER BY p.updated_at DESC
         LIMIT 20 OFFSET 0",
        $currentUserId
    )) ?: [];

    $feedTotal = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_playlists p
         INNER JOIN {$prefix}mv_follows f ON f.followed_id = p.user_id AND f.follower_id = %d
         WHERE p.visibility = 'public'",
        $currentUserId
    ));
}

// ── Minhas listas (privadas + públicas do usuário logado) ──

$myLists = [];
if ($isLoggedIn) {
    $myLists = $wpdb->get_results($wpdb->prepare(
        "SELECT id, slug, title, description, visibility, item_count, created_at
         FROM {$prefix}mv_playlists
         WHERE user_id = %d
         ORDER BY updated_at DESC
         LIMIT 50",
        $currentUserId
    )) ?: [];
}

// ── Thumbnails: primeiro item de cada lista ──

function vinspe_list_cover_thumbs(array $lists, \wpdb $wpdb, string $prefix): array
{
    if (empty($lists)) return [];
    $ids = array_column($lists, 'id');
    $ph  = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT pi.playlist_id, mv.thumb_large, mv.thumb_original
         FROM {$prefix}mv_playlist_items pi
         INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id
         WHERE pi.playlist_id IN ({$ph})
         ORDER BY pi.playlist_id, pi.position ASC",
        ...$ids
    )) ?: [];

    $map = [];
    foreach ($rows as $r) {
        $pid = (int) $r->playlist_id;
        if (!isset($map[$pid])) $map[$pid] = [];
        if (count($map[$pid]) < 4) {
            $map[$pid][] = $r->thumb_large ?: $r->thumb_original ?: '';
        }
    }
    return $map;
}

$coverMap = vinspe_list_cover_thumbs(
    array_merge($feedLists, $communityLists, $myLists),
    $wpdb,
    $prefix
);

include get_template_directory() . '/templates/pages/listas.php';

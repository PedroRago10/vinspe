<?php
/**
 * Seed: adiciona atividades para todos os usuários que têm reviews/favoritos
 * mas sem entrada em mv_activity. Garante que o feed funcione.
 */
if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
require_once '/var/www/html/wp-load.php';
global $wpdb;
$prefix = $wpdb->prefix;

// Remove registros corrompidos (action_type vazio)
$deleted = $wpdb->query("DELETE FROM {$prefix}mv_activity WHERE action_type = '' OR action_type IS NULL");
echo "Deleted {$deleted} corrupt activity rows\n";

// Conta atividades existentes
$existing = $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_activity");
echo "Existing activity rows: {$existing}\n";

// Seed: review_published para cada review existente (se não tiver entrada)
$reviews = $wpdb->get_results(
    "SELECT user_id, music_video_id, created_at FROM {$prefix}mv_reviews WHERE status = 'published'"
);
$inserted = 0;
foreach ($reviews as $r) {
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_activity WHERE actor_id = %d AND action_type = 'review_published' AND object_id = %d",
        $r->user_id, $r->music_video_id
    ));
    if (!$exists) {
        $wpdb->insert("{$prefix}mv_activity", [
            'actor_id'    => $r->user_id,
            'action_type' => 'review_published',
            'object_type' => 'review',
            'object_id'   => $r->music_video_id,
            'target_id'   => null,
            'created_at'  => $r->created_at,
        ], ['%d','%s','%s','%d','%d','%s']);
        $inserted++;
    }
}
echo "Inserted review_published: {$inserted}\n";

// Seed: favorited para cada favorito
$favorites = $wpdb->get_results(
    "SELECT user_id, music_video_id, added_at FROM {$prefix}mv_favorites"
);
$inserted2 = 0;
foreach ($favorites as $f) {
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_activity WHERE actor_id = %d AND action_type = 'favorited' AND object_id = %d",
        $f->user_id, $f->music_video_id
    ));
    if (!$exists) {
        $wpdb->insert("{$prefix}mv_activity", [
            'actor_id'    => $f->user_id,
            'action_type' => 'favorited',
            'object_type' => 'music_video',
            'object_id'   => $f->music_video_id,
            'target_id'   => null,
            'created_at'  => $f->added_at,
        ], ['%d','%s','%s','%d','%d','%s']);
        $inserted2++;
    }
}
echo "Inserted favorited: {$inserted2}\n";

// Seed: playlist_add para items de playlists
$items = $wpdb->get_results(
    "SELECT pi.music_video_id, pi.added_at, p.id AS playlist_id, p.user_id
     FROM {$prefix}mv_playlist_items pi
     INNER JOIN {$prefix}mv_playlists p ON p.id = pi.playlist_id"
);
$inserted3 = 0;
foreach ($items as $it) {
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_activity WHERE actor_id = %d AND action_type = 'playlist_add' AND object_id = %d AND target_id = %d",
        $it->user_id, $it->music_video_id, $it->playlist_id
    ));
    if (!$exists) {
        $wpdb->insert("{$prefix}mv_activity", [
            'actor_id'    => $it->user_id,
            'action_type' => 'playlist_add',
            'object_type' => 'music_video',
            'object_id'   => $it->music_video_id,
            'target_id'   => $it->playlist_id,
            'created_at'  => $it->added_at,
        ], ['%d','%s','%s','%d','%d','%s']);
        $inserted3++;
    }
}
echo "Inserted playlist_add: {$inserted3}\n";

$total = $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_activity");
$types = $wpdb->get_results("SELECT action_type, object_type, COUNT(*) as n FROM {$prefix}mv_activity GROUP BY action_type, object_type");
echo "\nFinal totals:\n";
foreach ($types as $t) echo "  {$t->action_type} / {$t->object_type} = {$t->n}\n";
echo "Total: {$total}\nDONE\n";

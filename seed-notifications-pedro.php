<?php
require '/var/www/html/wp-load.php';
global $wpdb;

// Pedro = ID 6. Vamos criar notificações para ele usando atividade real do banco.

$pedroId = 6;

// Pega um review real feito por outro usuário
$review = $wpdb->get_row("SELECT r.id, r.music_video_id, r.user_id FROM wp_mv_reviews r WHERE r.user_id != $pedroId LIMIT 1");
// Pega uma playlist de pedro se existir, senão de outro usuário
$playlist = $wpdb->get_row("SELECT id, user_id, title FROM wp_mv_playlists WHERE user_id != $pedroId AND visibility='public' LIMIT 1");
// Outro usuário para simular follow
$otherUser = $wpdb->get_row("SELECT ID, display_name FROM wp_users WHERE ID != $pedroId AND ID != 1 LIMIT 1");

$now = current_time('mysql');
$inserts = [];

if ($otherUser) {
    $inserts[] = [
        'user_id'    => $pedroId,
        'actor_id'   => $otherUser->ID,
        'type'       => 'followed_you',
        'object_type'=> 'user',
        'object_id'  => $pedroId,
        'is_read'    => 0,
        'created_at' => $now,
    ];
}

if ($review) {
    $inserts[] = [
        'user_id'    => $pedroId,
        'actor_id'   => $review->user_id,
        'type'       => 'liked_review',
        'object_type'=> 'review',
        'object_id'  => $review->id,
        'is_read'    => 0,
        'created_at' => date('Y-m-d H:i:s', strtotime($now) - 300),
    ];
}

if ($playlist) {
    $inserts[] = [
        'user_id'    => $pedroId,
        'actor_id'   => $playlist->user_id,
        'type'       => 'liked_list',
        'object_type'=> 'playlist',
        'object_id'  => $playlist->id,
        'is_read'    => 0,
        'created_at' => date('Y-m-d H:i:s', strtotime($now) - 600),
    ];
}

foreach ($inserts as $row) {
    $wpdb->insert('wp_mv_notifications', $row);
    echo "Inserted: type={$row['type']} actor_id={$row['actor_id']}\n";
}

echo "\nDone. Pedro (ID=$pedroId) now has " . $wpdb->get_var("SELECT COUNT(*) FROM wp_mv_notifications WHERE user_id = $pedroId") . " notifications.\n";

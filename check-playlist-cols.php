<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$cols = $wpdb->get_results("DESCRIBE wp_mv_playlists");
foreach ($cols as $c) echo $c->Field . ' (' . $c->Type . ")\n";
echo "\n-- Sample rows --\n";
$rows = $wpdb->get_results("SELECT id, title, description, user_id, item_count, visibility, slug FROM wp_mv_playlists ORDER BY item_count DESC LIMIT 5");
foreach ($rows as $r) echo json_encode($r) . "\n";

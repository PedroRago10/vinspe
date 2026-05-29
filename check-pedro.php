<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$users = $wpdb->get_results("SELECT ID, user_login, display_name FROM wp_users ORDER BY ID");
foreach ($users as $u) {
    $notifs = $wpdb->get_var("SELECT COUNT(*) FROM wp_mv_notifications WHERE user_id = {$u->ID}");
    $unread = $wpdb->get_var("SELECT COUNT(*) FROM wp_mv_notifications WHERE user_id = {$u->ID} AND is_read = 0");
    echo "ID={$u->ID} login={$u->user_login} display={$u->display_name} | notifs={$notifs} unread={$unread}\n";
}

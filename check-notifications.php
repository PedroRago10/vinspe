<?php
require '/var/www/html/wp-load.php';
global $wpdb;

echo "=== mv_notifications (all) ===\n";
$rows = $wpdb->get_results("SELECT * FROM wp_mv_notifications ORDER BY created_at DESC LIMIT 20");
if (empty($rows)) {
    echo "EMPTY\n";
} else {
    foreach ($rows as $r) {
        echo "id={$r->id} user_id={$r->user_id} actor_id={$r->actor_id} type={$r->type} is_read={$r->is_read} created={$r->created_at}\n";
    }
}

echo "\n=== Unread count per user ===\n";
$counts = $wpdb->get_results("SELECT user_id, COUNT(*) as n, SUM(is_read=0) as unread FROM wp_mv_notifications GROUP BY user_id");
foreach ($counts as $c) {
    $user = get_user_by('id', $c->user_id);
    echo "user={$c->user_id} ({$user->user_login}) total={$c->n} unread={$c->unread}\n";
}

echo "\n=== actors that exist in wp_users ===\n";
$orphans = $wpdb->get_results("SELECT n.id, n.actor_id FROM wp_mv_notifications n LEFT JOIN wp_users u ON u.ID = n.actor_id WHERE u.ID IS NULL");
echo "Orphaned actor_ids (no matching user): " . count($orphans) . "\n";
foreach ($orphans as $o) echo "  notif_id={$o->id} actor_id={$o->actor_id}\n";

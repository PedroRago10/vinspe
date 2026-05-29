<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$types = ['mv_artist','mv_director','mv_studio'];
foreach ($types as $t) {
    $c = $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type='$t' AND post_status='publish'");
    echo "$t: $c\n";
    // Sample
    $rows = $wpdb->get_results("SELECT ID, post_title, post_name FROM $wpdb->posts WHERE post_type='$t' AND post_status='publish' LIMIT 3");
    foreach ($rows as $r) echo "  [{$r->ID}] {$r->post_title} ({$r->post_name})\n";
}
// Check what fields exist in relationships
echo "\n-- mv_relationships sample --\n";
$rels = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}mv_relationships LIMIT 5");
foreach ($rels as $r) echo json_encode($r)."\n";

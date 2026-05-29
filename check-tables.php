<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$tables = $wpdb->get_col("SHOW TABLES LIKE 'wp_mv_%'");
foreach ($tables as $t) {
    $count = $wpdb->get_var("SELECT COUNT(*) FROM `$t`");
    echo "$t: $count\n";
}

<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$cols = $wpdb->get_results("DESCRIBE wp_mv_favorites");
foreach ($cols as $c) echo $c->Field . ' (' . $c->Type . ")\n";

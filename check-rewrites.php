<?php
if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
require_once '/var/www/html/wp-load.php';
global $wp_rewrite;
$wp_rewrite->flush_rules(true);
$rules = get_option('rewrite_rules');
echo "=== Rules with 'lista' or 'vinspe':\n";
foreach ($rules as $k => $v) {
    if (strpos($k, 'lista') !== false || strpos($k, 'vinspe') !== false) {
        echo $k . ' => ' . $v . "\n";
    }
}
echo "DONE\n";

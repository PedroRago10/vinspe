<?php
if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
require_once '/var/www/html/wp-load.php';
global $wp_rewrite;
$wp_rewrite->flush_rules(true);
$rules = get_option('rewrite_rules');
$found = [];
foreach ($rules as $k => $v) {
    if (strpos($k, 'lista') !== false || strpos($k, 'vinspe') !== false || strpos($k, 'perfil') !== false) {
        $found[] = $k . ' => ' . $v;
    }
}
echo implode("\n", $found) . "\nTotal: " . count($rules) . " rules\nDONE\n";

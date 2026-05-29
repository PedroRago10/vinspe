<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
require '/var/www/html/wp-load.php';
echo "WP_DEBUG=" . (WP_DEBUG ? 'true' : 'false') . "\n";
// Check PHP error log location
echo "error_log=" . ini_get('error_log') . "\n";
echo "log_errors=" . ini_get('log_errors') . "\n";

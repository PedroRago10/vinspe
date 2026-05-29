<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
define('ABSPATH', '/var/www/html/');
require '/var/www/html/wp-load.php';

// Simulate what single-music_video.php does
global $wpdb;
$prefix = $wpdb->prefix;

// Get the Envolver post
$post = $wpdb->get_row("SELECT * FROM {$prefix}posts WHERE post_name = 'anitta-envolver' LIMIT 1");
if (!$post) { echo "Post not found\n"; exit; }

wp_set_current_user(6);
$GLOBALS['post'] = $post;
setup_postdata($post);

// Run the template logic to catch any errors
ob_start();
try {
    include '/var/www/html/wp-content/themes/vinspe/single-music_video.php';
} catch (Throwable $e) {
    ob_end_clean();
    echo "EXCEPTION: " . get_class($e) . ": " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo substr($e->getTraceAsString(), 0, 2000) . "\n";
    exit;
}
$output = ob_get_clean();
// Check for WP error in output
if (strpos($output, 'critical error') !== false) {
    echo "Critical error found in output\n";
    // Show last 500 chars before error
    $pos = strpos($output, 'critical error');
    echo substr($output, max(0, $pos - 200), 400) . "\n";
} else {
    echo "OK - output length: " . strlen($output) . "\n";
}

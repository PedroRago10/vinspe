<?php
if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
require_once '/var/www/html/wp-load.php';
global $wpdb;
$prefix = $wpdb->prefix;

// Check current ENUM
$col = $wpdb->get_row("SHOW COLUMNS FROM {$prefix}mv_likes WHERE Field = 'object_type'");
echo "Current: " . ($col->Type ?? 'not found') . "\n";

// Add 'playlist' to ENUM if not present
if ($col && strpos($col->Type, 'playlist') === false) {
    $wpdb->query("ALTER TABLE {$prefix}mv_likes MODIFY COLUMN object_type ENUM('music_video','review','playlist','comment') NOT NULL");
    echo "ENUM updated\n";
} else {
    echo "Already includes playlist\n";
}

// Verify
$col2 = $wpdb->get_row("SHOW COLUMNS FROM {$prefix}mv_likes WHERE Field = 'object_type'");
echo "New: " . ($col2->Type ?? '') . "\n";

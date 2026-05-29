<?php
/**
 * Migration: add slug to mv_playlists + create mv_list_comments
 */
if (!defined('ABSPATH')) {
    define('ABSPATH', '/var/www/html/');
}
require_once '/var/www/html/wp-load.php';

global $wpdb;
$prefix  = $wpdb->prefix;
$charset = $wpdb->get_charset_collate();

// 1. Add slug column to mv_playlists
$cols = $wpdb->get_col("DESCRIBE {$prefix}mv_playlists", 0);
if (!in_array('slug', $cols, true)) {
    $wpdb->query("ALTER TABLE {$prefix}mv_playlists ADD COLUMN slug VARCHAR(200) NOT NULL DEFAULT '' AFTER title");
    $wpdb->query("ALTER TABLE {$prefix}mv_playlists ADD UNIQUE KEY uq_playlist_slug (slug)");
    echo "slug column added\n";
} else {
    echo "slug already exists\n";
}

// 2. Generate slugs for existing rows
$rows = $wpdb->get_results("SELECT id, title FROM {$prefix}mv_playlists WHERE slug = '' OR slug IS NULL");
foreach ($rows as $r) {
    $base = sanitize_title($r->title);
    if ($base === '') $base = 'lista-' . $r->id;
    $slug = $base;
    $i    = 2;
    while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}mv_playlists WHERE slug = %s AND id != %d", $slug, $r->id))) {
        $slug = $base . '-' . $i++;
    }
    $wpdb->update("{$prefix}mv_playlists", ['slug' => $slug], ['id' => $r->id], ['%s'], ['%d']);
    echo "slug set: {$r->id} -> {$slug}\n";
}

// 3. Create mv_list_comments
$wpdb->query("CREATE TABLE IF NOT EXISTS {$prefix}mv_list_comments (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    playlist_id BIGINT UNSIGNED NOT NULL,
    user_id     BIGINT UNSIGNED NOT NULL,
    body        TEXT NOT NULL,
    like_count  INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_playlist_created (playlist_id, created_at),
    KEY idx_user (user_id)
) ENGINE=InnoDB {$charset}");

echo "mv_list_comments ready\n";

// 4. Verify
$cols2 = $wpdb->get_col("DESCRIBE {$prefix}mv_playlists", 0);
echo "mv_playlists columns: " . implode(', ', $cols2) . "\n";
$tables = $wpdb->get_col("SHOW TABLES LIKE '{$prefix}mv_list_comments'");
echo "mv_list_comments exists: " . (count($tables) ? 'YES' : 'NO') . "\n";

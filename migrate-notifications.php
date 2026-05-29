<?php
/**
 * Migration: cria mv_notifications
 */
if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
require_once '/var/www/html/wp-load.php';

global $wpdb;
$prefix  = $wpdb->prefix;
$charset = $wpdb->get_charset_collate();

$wpdb->query("CREATE TABLE IF NOT EXISTS {$prefix}mv_notifications (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,          -- destinatário
    actor_id    BIGINT UNSIGNED NOT NULL,          -- quem gerou
    type        ENUM('followed_you','liked_review','liked_list','commented_list','new_review_followed') NOT NULL,
    object_type ENUM('user','review','playlist','music_video') NOT NULL,
    object_id   BIGINT UNSIGNED NOT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_read  (user_id, is_read, created_at),
    KEY idx_user_created (user_id, created_at)
) ENGINE=InnoDB {$charset}");

$tables = $wpdb->get_col("SHOW TABLES LIKE '{$prefix}mv_notifications'");
echo count($tables) ? "mv_notifications: OK\n" : "mv_notifications: FAILED\n";

// Seed: gera notificações de teste para os usuários existentes
$users = $wpdb->get_results("SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 5");
if (count($users) >= 2) {
    $types = ['followed_you','liked_review','liked_list','commented_list'];
    $i = 0;
    foreach ($users as $u) {
        $actor = $users[($i + 1) % count($users)];
        $type  = $types[$i % 4];
        $wpdb->insert("{$prefix}mv_notifications", [
            'user_id'     => $u->ID,
            'actor_id'    => $actor->ID,
            'type'        => $type,
            'object_type' => 'playlist',
            'object_id'   => 1,
            'is_read'     => 0,
        ], ['%d','%d','%s','%s','%d','%d']);
        $i++;
    }
    echo "Seeded " . count($users) . " test notifications\n";
}
echo "DONE\n";

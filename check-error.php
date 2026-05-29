<?php
define('ABSPATH', '/var/www/html/');
define('WP_DEBUG', true);
ini_set('display_errors', '1');
error_reporting(E_ALL);
require '/var/www/html/wp-load.php';

global $wpdb;
$prefix = $wpdb->prefix;

// Find the Envolver mv
$mv = $wpdb->get_row("SELECT id FROM {$prefix}mv_music_videos WHERE title_pt_br LIKE '%Envolver%' LIMIT 1");
if (!$mv) { echo "MV not found\n"; exit; }

$reviews = $wpdb->get_results($wpdb->prepare(
    "SELECT r.*, u.display_name AS author_name FROM {$prefix}mv_reviews r
     JOIN {$prefix}users u ON u.ID = r.user_id
     WHERE r.music_video_id = %d AND r.status = 'published' LIMIT 5",
    (int) $mv->id
));
echo "Reviews: " . count($reviews) . "\n";

$reviewIds = array_map(fn($r) => (int)$r->id, $reviews);
echo "Review IDs: " . implode(',', $reviewIds) . "\n";

if ($reviewIds) {
    $placeholders = implode(',', array_fill(0, count($reviewIds), '%d'));
    $comments = $wpdb->get_results($wpdb->prepare(
        "SELECT c.id, c.object_id, c.parent_id, c.comment_text,
                u.display_name AS author_name,
                pu.display_name AS parent_author_name
         FROM {$prefix}mv_comments c
         JOIN {$prefix}users u ON u.ID = c.user_id
         LEFT JOIN {$prefix}mv_comments pc ON pc.id = c.parent_id
         LEFT JOIN {$prefix}users pu ON pu.ID = pc.user_id
         WHERE c.object_type = 'review' AND c.object_id IN ({$placeholders}) AND c.status = 'published'
         ORDER BY c.created_at ASC",
        ...$reviewIds
    ));
    echo "Comments: " . count($comments) . "\n";
    foreach ($comments as $c) {
        echo "  id={$c->id} review={$c->object_id} parent={$c->parent_id} text={$c->comment_text}\n";
    }
}

// Test ptbrDate helper
$ptbrDate = static function (string $datetimeStr): string {
    if ($datetimeStr === '') return '';
    $ts = strtotime($datetimeStr);
    if ($ts === false) return '';
    $months = [1=>'jan',2=>'fev',3=>'mar',4=>'abr',5=>'mai',6=>'jun',7=>'jul',8=>'ago',9=>'set',10=>'out',11=>'nov',12=>'dez'];
    $day  = (int) gmdate('j', $ts);
    $mon  = $months[(int) gmdate('n', $ts)];
    $year = gmdate('Y', $ts);
    $h    = gmdate('H', $ts);
    $m    = gmdate('i', $ts);
    return "{$day} de {$mon} de {$year} às {$h}h{$m}";
};
echo "Date test: " . $ptbrDate('2026-05-21 12:20:00') . "\n";
echo "Done\n";

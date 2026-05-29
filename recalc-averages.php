<?php

/**
 * Script de reparo: recalcula avg_rating, avg_photography, avg_creativity,
 * avg_music, avg_editing e rating_count para todos os videoclipes que tenham
 * reviews publicadas mas com médias desatualizadas (ou zeradas).
 *
 * Rodar: docker exec vinspe-wordpress php /tmp/recalc-averages.php
 */

if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
if (!defined('WPINC'))  define('WPINC', 'wp-includes');

// Bootstrap mínimo do WordPress
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require_once '/var/www/html/wp-load.php';

global $wpdb;
$prefix = $wpdb->prefix;

echo "=== Recalculando médias de avaliação ===\n\n";

// 1. Busca todos os music_videos que têm ao menos 1 review publicada
$candidates = $wpdb->get_results(
    "SELECT DISTINCT r.music_video_id
     FROM {$prefix}mv_reviews r
     WHERE r.status = 'published'
     ORDER BY r.music_video_id ASC"
);

if (empty($candidates)) {
    echo "Nenhuma review publicada encontrada. Nada a fazer.\n";
    exit(0);
}

echo "Videoclipes com reviews: " . count($candidates) . "\n\n";

$updated = 0;
$skipped = 0;
$errors  = 0;

foreach ($candidates as $row) {
    $mvId = (int) $row->music_video_id;

    // 2. Calcula as médias direto via SQL (mesmo que o RatingCalculator faz)
    $agg = $wpdb->get_row($wpdb->prepare(
        "SELECT
            COUNT(*)                    AS rating_count,
            AVG(rating)                 AS avg_rating,
            AVG(rating_photography)     AS avg_photography,
            AVG(rating_music)           AS avg_music,
            AVG(rating_editing)         AS avg_editing,
            AVG(rating_creativity)      AS avg_creativity
         FROM {$prefix}mv_reviews
         WHERE music_video_id = %d
           AND status = 'published'",
        $mvId
    ), ARRAY_A);

    if (!$agg) {
        echo "  [SKIP] mv_id={$mvId} — nenhum agregado retornado\n";
        $skipped++;
        continue;
    }

    $ratingCount    = (int) $agg['rating_count'];
    $avgRating      = round((float) ($agg['avg_rating']      ?? 0), 2);
    $avgPhotography = $agg['avg_photography'] !== null ? round((float) $agg['avg_photography'], 2) : null;
    $avgMusic       = $agg['avg_music']       !== null ? round((float) $agg['avg_music'],       2) : null;
    $avgEditing     = $agg['avg_editing']     !== null ? round((float) $agg['avg_editing'],     2) : null;
    $avgCreativity  = $agg['avg_creativity']  !== null ? round((float) $agg['avg_creativity'],  2) : null;

    // 3. Atualiza mv_music_videos
    $result = $wpdb->update(
        "{$prefix}mv_music_videos",
        [
            'avg_rating'      => $avgRating,
            'rating_count'    => $ratingCount,
            'avg_photography' => $avgPhotography,
            'avg_music'       => $avgMusic,
            'avg_editing'     => $avgEditing,
            'avg_creativity'  => $avgCreativity,
        ],
        ['id' => $mvId],
        ['%f', '%d', '%f', '%f', '%f', '%f'],
        ['%d']
    );

    if ($result === false) {
        echo "  [ERRO] mv_id={$mvId} — " . $wpdb->last_error . "\n";
        $errors++;
        continue;
    }

    // Busca o título para log legível
    $title = $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(NULLIF(mv.title_pt_br,''), p.post_title)
         FROM {$prefix}mv_music_videos mv
         INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
         WHERE mv.id = %d",
        $mvId
    ));

    echo sprintf(
        "  [OK] mv_id=%-4d  %-40s  avg=%-5s  count=%d  foto=%s  mus=%s  edit=%s  cria=%s\n",
        $mvId,
        mb_substr((string) ($title ?? '?'), 0, 40),
        $avgRating,
        $ratingCount,
        $avgPhotography ?? 'null',
        $avgMusic       ?? 'null',
        $avgEditing     ?? 'null',
        $avgCreativity  ?? 'null'
    );

    $updated++;
}

echo "\n=== Concluído ===\n";
echo "  Atualizados : {$updated}\n";
echo "  Ignorados   : {$skipped}\n";
echo "  Erros       : {$errors}\n";

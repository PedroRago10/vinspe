<?php

declare(strict_types=1);

/**
 * Route handler: /contribuir
 *
 * Página de contribuição UGC — usuários sugerem criação/edição de videoclipes,
 * artistas, diretores e produtoras.
 */

global $wpdb;
$prefix        = $wpdb->prefix;
$currentUserId = get_current_user_id();
$isLoggedIn    = $currentUserId > 0;

// ── Histórico de contribuições do usuário ─────────────────────────────────────

$myContributions = [];
$totalPending    = 0;
$totalApproved   = 0;
$totalRejected   = 0;
$reputationScore = 0;

if ($isLoggedIn) {
    $myContributions = $wpdb->get_results($wpdb->prepare(
        "SELECT id, object_type, object_id, status, created_at, reviewed_at, rejection_reason
         FROM {$prefix}mv_contributions
         WHERE user_id = %d
         ORDER BY created_at DESC
         LIMIT 10",
        $currentUserId
    )) ?: [];

    $statusCounts = $wpdb->get_results($wpdb->prepare(
        "SELECT status, COUNT(*) as n FROM {$prefix}mv_contributions WHERE user_id = %d GROUP BY status",
        $currentUserId
    )) ?: [];

    foreach ($statusCounts as $sc) {
        if ($sc->status === 'pending')  $totalPending  = (int)$sc->n;
        if ($sc->status === 'approved') $totalApproved = (int)$sc->n;
        if ($sc->status === 'rejected') $totalRejected = (int)$sc->n;
    }

    $reputationScore = max(0, ($totalApproved * 10) - ($totalRejected * 5));
}

// ── Gêneros disponíveis para o formulário ─────────────────────────────────────

$genres = get_terms(['taxonomy' => 'mv_genre', 'hide_empty' => false, 'orderby' => 'name']) ?: [];

// ── Países disponíveis ────────────────────────────────────────────────────────

$countries = $wpdb->get_results(
    "SELECT code, name_pt_br FROM {$prefix}mv_countries ORDER BY name_pt_br ASC LIMIT 100"
) ?: [];

// ── Artistas existentes (para autocomplete) ───────────────────────────────────

$existingArtists = $wpdb->get_results(
    "SELECT ID, post_title AS name, post_name AS slug
     FROM {$wpdb->posts}
     WHERE post_type = 'mv_artist' AND post_status = 'publish'
     ORDER BY post_title ASC LIMIT 200"
) ?: [];

// ── Diretores existentes ──────────────────────────────────────────────────────

$existingDirectors = $wpdb->get_results(
    "SELECT ID, post_title AS name, post_name AS slug
     FROM {$wpdb->posts}
     WHERE post_type = 'mv_director' AND post_status = 'publish'
     ORDER BY post_title ASC LIMIT 200"
) ?: [];

// ── Videoclipes existentes (para corrigir) ────────────────────────────────────

$existingMvs = $wpdb->get_results(
    "SELECT mv.id, COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title, mv.slug
     FROM {$prefix}mv_music_videos mv
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE mv.status = 'published'
     ORDER BY title ASC LIMIT 200"
) ?: [];

// ── Dados JS ──────────────────────────────────────────────────────────────────

$jsData = wp_json_encode([
    'isLoggedIn'       => $isLoggedIn,
    'apiBase'          => rest_url('mvp/v1'),
    'nonce'            => wp_create_nonce('wp_rest'),
    'artists'          => array_map(fn($a) => ['id' => (int)$a->ID, 'name' => $a->name], $existingArtists),
    'directors'        => array_map(fn($d) => ['id' => (int)$d->ID, 'name' => $d->name], $existingDirectors),
    'musicVideos'      => array_map(fn($m) => ['id' => (int)$m->id, 'title' => $m->title, 'slug' => $m->slug], $existingMvs),
]);

include get_template_directory() . '/templates/pages/contribution-form.php';

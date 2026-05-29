<?php

declare(strict_types=1);

/**
 * Route handler: /rankings
 *
 * Fetches 6 dimensional rankings in parallel using direct DB queries
 * (same pattern as page-videoclipes.php — no DI container dependency).
 */

global $wpdb;

$prefix = $wpdb->prefix;

// ── Sanitize query params ─────────────────────────────────────────────────────

$genreSlug   = sanitize_text_field((string) ($_GET['genre']   ?? ''));
$countryRaw  = strtoupper(sanitize_text_field((string) ($_GET['country'] ?? '')));
$period      = sanitize_key((string) ($_GET['period'] ?? 'all'));

$allowedPeriods = ['all', 'week', 'month', 'year'];
if (!in_array($period, $allowedPeriods, true)) $period = 'all';

$countryCode = preg_match('/^[A-Z]{2}$/', $countryRaw) ? $countryRaw : null;

$genreId = null;
if ($genreSlug !== '') {
    $term = get_term_by('slug', $genreSlug, 'mv_genre');
    if ($term instanceof \WP_Term) $genreId = $term->term_id;
}

// ── Ranking dimensions — ícones SVG premium com gradiente ─────────────────────
// Cada dimensão tem um ícone SVG refinado com gradiente linear único

$dimensions = [
    'avg_rating' => [
        'label' => __('Melhor avaliados', 'vinspe'),
        'color' => '#f6b73c',
        'glow'  => 'rgba(246,183,60,0.18)',
        'gradient_from' => '#ffd166',
        'gradient_to'   => '#e08c0a',
        'icon_id' => 'dim-star',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="grad-star" x1="4" y1="2" x2="20" y2="22" gradientUnits="userSpaceOnUse"><stop stop-color="#ffd166"/><stop offset="1" stop-color="#e08c0a"/></linearGradient></defs><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z" fill="url(#grad-star)" stroke="none"/></svg>',
    ],
    'avg_photography' => [
        'label' => __('Fotografia', 'vinspe'),
        'color' => '#7dd3fc',
        'glow'  => 'rgba(125,211,252,0.15)',
        'gradient_from' => '#bae6fd',
        'gradient_to'   => '#0ea5e9',
        'icon_id' => 'dim-camera',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="grad-cam" x1="1" y1="6" x2="23" y2="22" gradientUnits="userSpaceOnUse"><stop stop-color="#bae6fd"/><stop offset="1" stop-color="#0ea5e9"/></linearGradient></defs><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" fill="url(#grad-cam)" stroke="none" opacity=".85"/><circle cx="12" cy="13" r="4" fill="none" stroke="white" stroke-width="1.5" opacity=".9"/><circle cx="12" cy="13" r="1.5" fill="white" opacity=".8"/></svg>',
    ],
    'avg_creativity' => [
        'label' => __('Criatividade', 'vinspe'),
        'color' => '#a78bfa',
        'glow'  => 'rgba(167,139,250,0.15)',
        'gradient_from' => '#ddd6fe',
        'gradient_to'   => '#7c3aed',
        'icon_id' => 'dim-creative',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="grad-creative" x1="2" y1="2" x2="22" y2="22" gradientUnits="userSpaceOnUse"><stop stop-color="#ddd6fe"/><stop offset="1" stop-color="#7c3aed"/></linearGradient></defs><path d="M9.5 2A6.5 6.5 0 0 1 16 8.5c0 2.6-1.5 4.8-3.7 5.9l-.3 4.6H12l-.3-4.6A6.5 6.5 0 0 1 9.5 2z" fill="url(#grad-creative)" opacity=".9"/><rect x="10" y="19" width="4" height="3" rx="1" fill="url(#grad-creative)" opacity=".7"/><path d="M8.5 9a3.5 3.5 0 0 1 3.5-3.5" stroke="white" stroke-width="1.2" stroke-linecap="round" opacity=".6"/></svg>',
    ],
    'avg_music' => [
        'label' => __('Match musical', 'vinspe'),
        'color' => '#34d399',
        'glow'  => 'rgba(52,211,153,0.15)',
        'gradient_from' => '#a7f3d0',
        'gradient_to'   => '#059669',
        'icon_id' => 'dim-music',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="grad-music" x1="3" y1="3" x2="21" y2="21" gradientUnits="userSpaceOnUse"><stop stop-color="#a7f3d0"/><stop offset="1" stop-color="#059669"/></linearGradient></defs><path d="M9 18V5l12-2v13" fill="none" stroke="url(#grad-music)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="6" cy="18" r="3" fill="url(#grad-music)" opacity=".85"/><circle cx="18" cy="16" r="3" fill="url(#grad-music)" opacity=".85"/></svg>',
    ],
    'avg_editing' => [
        'label' => __('Edição', 'vinspe'),
        'color' => '#fb7185',
        'glow'  => 'rgba(251,113,133,0.15)',
        'gradient_from' => '#fecdd3',
        'gradient_to'   => '#e11d48',
        'icon_id' => 'dim-editing',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="grad-edit" x1="1" y1="5" x2="23" y2="19" gradientUnits="userSpaceOnUse"><stop stop-color="#fecdd3"/><stop offset="1" stop-color="#e11d48"/></linearGradient></defs><rect x="1" y="5" width="15" height="14" rx="2" fill="url(#grad-edit)" opacity=".85"/><polygon points="23 7 16 12 23 17 23 7" fill="url(#grad-edit)"/><line x1="5" y1="9" x2="11" y2="9" stroke="white" stroke-width="1.3" stroke-linecap="round" opacity=".7"/><line x1="5" y1="12" x2="9" y2="12" stroke="white" stroke-width="1.3" stroke-linecap="round" opacity=".5"/></svg>',
    ],
    'em_alta' => [
        'label' => __('Em alta', 'vinspe'),
        'color' => '#ff7a45',
        'glow'  => 'rgba(255,122,69,0.15)',
        'gradient_from' => '#fed7aa',
        'gradient_to'   => '#ea580c',
        'icon_id' => 'dim-trending',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="grad-trending" x1="2" y1="3" x2="22" y2="21" gradientUnits="userSpaceOnUse"><stop stop-color="#fed7aa"/><stop offset="1" stop-color="#ea580c"/></linearGradient></defs><polyline points="22 12 18 12 15 21 9 3 6 12 2 12" fill="none" stroke="url(#grad-trending)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="22" cy="12" r="1.8" fill="#ea580c"/><circle cx="2" cy="12" r="1.8" fill="#fed7aa"/></svg>',
    ],
];

// ── Fetch helper ──────────────────────────────────────────────────────────────

function vinspe_fetch_ranking(string $orderBy, ?int $genreId, ?string $countryCode, string $period, int $limit = 10): array
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $allowed = ['avg_rating', 'avg_photography', 'avg_creativity', 'avg_music', 'avg_editing'];
    if (!in_array($orderBy, $allowed, true)) $orderBy = 'avg_rating';

    $joins  = [];
    $wheres = ["mv.status = 'published'", "mv.{$orderBy} IS NOT NULL", "mv.{$orderBy} > 0"];
    $params = [];

    if ($genreId !== null) {
        $joins[]  = "INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = mv.post_id";
        $joins[]  = "INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'mv_genre'";
        $wheres[] = 'tt.term_id = %d';
        $params[] = $genreId;
    }

    if ($countryCode !== null) {
        $joins[]  = "INNER JOIN {$prefix}mv_music_video_countries mvc ON mvc.music_video_id = mv.id";
        $wheres[] = 'mvc.country_code = %s';
        $params[] = $countryCode;
    }

    $periodMap = ['week' => '7 DAY', 'month' => '1 MONTH', 'year' => '1 YEAR'];
    if (isset($periodMap[$period])) {
        $interval = $periodMap[$period];
        $wheres[] = "mv.created_at >= DATE_SUB(NOW(), INTERVAL {$interval})";
    }

    $joinSql  = implode(' ', $joins);
    $whereSql = 'WHERE ' . implode(' AND ', $wheres);

    $sql = "SELECT DISTINCT mv.id, mv.slug,
                COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
                mv.avg_rating, mv.avg_photography, mv.avg_creativity,
                mv.avg_music, mv.avg_editing,
                mv.rating_count, mv.like_count, mv.release_year,
                mv.thumb_large, mv.thumb_original,
                (
                    SELECT ap.post_title
                    FROM {$prefix}mv_relationships ar
                    INNER JOIN {$wpdb->posts} ap ON ap.ID = ar.entity_post_id
                    WHERE ar.music_video_id = mv.id
                      AND ar.entity_type IN ('artist','featured_artist')
                    ORDER BY ar.sort_order ASC LIMIT 1
                ) AS artist_name
            FROM {$prefix}mv_music_videos mv
            INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
            {$joinSql}
            {$whereSql}
            ORDER BY mv.{$orderBy} DESC, mv.rating_count DESC";

    $sql .= $wpdb->prepare(' LIMIT %d', $limit);

    if (!empty($params)) {
        return $wpdb->get_results($wpdb->prepare($sql, ...$params)) ?: [];
    }
    return $wpdb->get_results($sql) ?: [];
}

// ── Fetch all 6 rankings ──────────────────────────────────────────────────────

$rankingData = [];
foreach (array_keys($dimensions) as $dim) {
    $orderBy   = $dim === 'em_alta' ? 'avg_rating' : $dim;
    $dimPeriod = $dim === 'em_alta' ? 'month' : $period;
    $rankingData[$dim] = vinspe_fetch_ranking($orderBy, $genreId, $countryCode, $dimPeriod, 10);
}

// ── Podium — top 3 from main ranking ─────────────────────────────────────────

$podium = array_slice($rankingData['avg_rating'], 0, 3);

// ── Platform stats ────────────────────────────────────────────────────────────

$totalReviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_reviews WHERE status = 'published'");
$totalVideos  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_music_videos WHERE status = 'published'");
$lastActivity = (string) ($wpdb->get_var("SELECT created_at FROM {$prefix}mv_reviews WHERE status = 'published' ORDER BY created_at DESC LIMIT 1") ?? '');

// ── Genres for filter ─────────────────────────────────────────────────────────

$rankingGenres = get_terms(['taxonomy' => 'mv_genre', 'hide_empty' => true]) ?: [];

// ── Countries for filter ──────────────────────────────────────────────────────

$rankingCountries = $wpdb->get_results(
    "SELECT code, name_pt_br FROM {$prefix}mv_countries
     WHERE code IN (
         SELECT DISTINCT country_code FROM {$prefix}mv_music_video_countries
     )
     ORDER BY name_pt_br ASC
     LIMIT 50"
) ?: [];

// ── Active filters ────────────────────────────────────────────────────────────

$activeFilters = [
    'genre'   => $genreSlug,
    'country' => $_GET['country'] ?? '',
    'period'  => $period,
];

// ── Social data: top reviewers (critics) ─────────────────────────────────────

$topCritics = $wpdb->get_results($wpdb->prepare(
    "SELECT
        u.ID AS user_id,
        u.display_name,
        u.user_login,
        avatar.meta_value AS avatar_url,
        COUNT(r.id) AS review_count,
        AVG(r.rating) AS avg_given,
        MAX(r.created_at) AS last_review_at,
        (SELECT COUNT(*) FROM {$prefix}mv_follows f WHERE f.followed_id = u.ID) AS follower_count
     FROM {$prefix}mv_reviews r
     INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
     LEFT JOIN {$wpdb->usermeta} avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
     WHERE r.status = 'published'
     GROUP BY u.ID
     ORDER BY review_count DESC, last_review_at DESC
     LIMIT %d",
    8
)) ?: [];

// ── Social data: recent reviews on ranked videos ─────────────────────────────

$top5ids = array_map(static fn ($v) => (int) $v->id, array_slice($rankingData['avg_rating'], 0, 5));

$recentActivity = [];
if (!empty($top5ids)) {
    $placeholders = implode(',', array_fill(0, count($top5ids), '%d'));
    $recentActivity = $wpdb->get_results($wpdb->prepare(
        "SELECT
            r.id, r.rating, r.review_text, r.created_at,
            u.display_name AS author_name,
            u.user_login AS author_slug,
            avatar.meta_value AS author_avatar_url,
            COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS mv_title,
            mv.slug AS mv_slug
         FROM {$prefix}mv_reviews r
         INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
         LEFT JOIN {$wpdb->usermeta} avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
         INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
         INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
         WHERE r.status = 'published' AND r.music_video_id IN ({$placeholders})
         ORDER BY r.created_at DESC
         LIMIT 6",
        ...$top5ids
    )) ?: [];
}

// ── Dados do usuário logado (posição no ranking + status) ─────────────────────

$currentUserId      = get_current_user_id();
$currentUserRank    = null;      // posição no ranking geral de críticos
$currentUserReviews = 0;
$currentUserAvg     = null;
$currentUserFollowing = [];      // IDs que o usuário já segue

if ($currentUserId > 0) {

    // Posição do usuário na tabela de críticos
    $userRow = $wpdb->get_row($wpdb->prepare(
        "SELECT
            COUNT(*) AS review_count,
            AVG(r.rating) AS avg_given
         FROM {$prefix}mv_reviews r
         WHERE r.user_id = %d AND r.status = 'published'",
        $currentUserId
    ));
    $currentUserReviews = (int) ($userRow->review_count ?? 0);
    $currentUserAvg     = $userRow->avg_given !== null ? (float) $userRow->avg_given : null;

    if ($currentUserReviews > 0) {
        // Quantos usuários têm mais reviews que eu?
        $ahead = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT user_id) FROM {$prefix}mv_reviews
             WHERE status = 'published'
             GROUP BY user_id
             HAVING COUNT(*) > %d",
            $currentUserReviews
        ));
        $currentUserRank = $ahead + 1;
    }

    // Quem o usuário já segue (para marcar o botão "Seguindo" nos críticos)
    $followRows = $wpdb->get_results($wpdb->prepare(
        "SELECT followed_id FROM {$prefix}mv_follows WHERE follower_id = %d",
        $currentUserId
    ));
    foreach ($followRows as $fr) {
        $currentUserFollowing[] = (int) $fr->followed_id;
    }
}

include get_template_directory() . '/templates/pages/rankings.php';

<?php

declare(strict_types=1);

/**
 * Route handler: /videoclipes
 *
 * Instantiates dependencies directly (same pattern as single-music_video.php
 * which uses inline $wpdb queries) and renders templates/pages/listings.php.
 *
 * The DI container is not stored as a global so we resolve dependencies
 * manually here.
 */

global $wpdb;

$prefix = $wpdb->prefix;

// ── Helper: fetch music videos with all needed columns ───────────────────────

function vinspe_listings_fetch(array $args): array
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    // Orderby whitelist
    $allowedOrder = [
        'created_at', 'avg_rating', 'rating_count', 'like_count',
        'release_year', 'title_pt_br', 'title_en_us',
    ];
    $orderBy  = in_array($args['order_by']  ?? '', $allowedOrder, true) ? $args['order_by']  : 'created_at';
    $orderDir = strtoupper($args['order_dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
    $perPage  = max(1, min(100, (int) ($args['per_page'] ?? 24)));
    $page     = max(1, (int) ($args['page'] ?? 1));
    $offset   = ($page - 1) * $perPage;

    // Build WHERE clauses
    $where  = ["mv.status = 'published'", "p.post_status = 'publish'"];
    $params = [];

    // Genre filter via taxonomy
    if (!empty($args['genre_id'])) {
        $where[] = "EXISTS (
            SELECT 1 FROM {$wpdb->term_relationships} tr2
            INNER JOIN {$wpdb->term_taxonomy} tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
            WHERE tr2.object_id = mv.post_id
              AND tt2.taxonomy = 'mv_genre'
              AND tt2.term_id = %d
        )";
        $params[] = (int) $args['genre_id'];
    }

    // Country filter
    if (!empty($args['country_code'])) {
        $where[] = "EXISTS (
            SELECT 1 FROM {$prefix}mv_music_video_countries mvc2
            WHERE mvc2.music_video_id = mv.id AND mvc2.country_code = %s
        )";
        $params[] = strtoupper($args['country_code']);
    }

    // Year filter
    if (!empty($args['year'])) {
        $where[] = "mv.release_year = %d";
        $params[] = (int) $args['year'];
    }

    // Min rating
    if (!empty($args['min_rating']) && (float) $args['min_rating'] > 0) {
        $where[] = "mv.avg_rating >= %f";
        $params[] = (float) $args['min_rating'];
    }

    // Only rated
    if (!empty($args['only_rated'])) {
        $where[] = "mv.rating_count > 0";
    }

    // Favorited by user — join mv_favorites
    if (!empty($args['favorited_by_user'])) {
        $favTable = $prefix . 'mv_favorites';
        $where[]  = "EXISTS (SELECT 1 FROM {$favTable} fav2 WHERE fav2.music_video_id = mv.id AND fav2.user_id = %d)";
        $params[] = (int) $args['favorited_by_user'];
    }

    $whereStr = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) FROM {$prefix}mv_music_videos mv
                 INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
                 WHERE {$whereStr}";

    $dataSql  = "SELECT
                    mv.*,
                    COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS title,
                    (
                        SELECT ap.post_title
                        FROM {$prefix}mv_relationships ar
                        INNER JOIN {$wpdb->posts} ap ON ap.ID = ar.entity_post_id
                        WHERE ar.music_video_id = mv.id
                          AND ar.entity_type IN ('artist','featured_artist')
                        ORDER BY ar.sort_order ASC, ar.id ASC
                        LIMIT 1
                    ) AS artist_name
                 FROM {$prefix}mv_music_videos mv
                 INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
                 WHERE {$whereStr}
                 ORDER BY mv.{$orderBy} {$orderDir}
                 LIMIT %d OFFSET %d";

    if (!empty($params)) {
        $total = (int) $wpdb->get_var($wpdb->prepare($countSql, ...$params));
        $items = $wpdb->get_results($wpdb->prepare($dataSql, ...array_merge($params, [$perPage, $offset]))) ?: [];
    } else {
        $total = (int) $wpdb->get_var($countSql);
        $items = $wpdb->get_results($wpdb->prepare($dataSql, $perPage, $offset)) ?: [];
    }

    return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
}

// ── Sanitize and validate query params ──────────────────────────────────────

$tabMap = [
    'recentes'  => 'created_at',
    'avaliados' => 'avg_rating',
    'revistos'  => 'rating_count',
    'curtidos'  => 'added_at',   // favorites sorted by when they were added
];

$tab       = sanitize_key((string) ($_GET['tab']       ?? 'recentes'));
$genreSlug = sanitize_text_field((string) ($_GET['genre']    ?? ''));
$country   = strtoupper(sanitize_text_field((string) ($_GET['country'] ?? '')));
$yearRaw   = (int) ($_GET['year']       ?? 0);
$minRating = (float) ($_GET['min_rating'] ?? 0.0);
$onlyRated = !empty($_GET['only_rated']) ? '1' : '';
$page      = max(1, (int) ($_GET['paged'] ?? $_GET['page'] ?? 1));

if (!array_key_exists($tab, $tabMap)) $tab = 'recentes';
$year      = ($yearRaw >= 1960 && $yearRaw <= (int) date('Y')) ? $yearRaw : null;
$minRating = ($minRating >= 0.1 && $minRating <= 10.0) ? $minRating : null;
$countryCode = preg_match('/^[A-Z]{2}$/', $country) ? $country : null;

// Resolve genre slug → term ID
$genreId = null;
if ($genreSlug !== '') {
    $term = get_term_by('slug', $genreSlug, 'mv_genre');
    if ($term instanceof \WP_Term) $genreId = $term->term_id;
}

// ── Fetch data ───────────────────────────────────────────────────────────────

// For "Favoritos" tab, join mv_favorites so we only get the user's favorited videos
$favoritedByUserId = null;
if ($tab === 'curtidos' && is_user_logged_in()) {
    $favoritedByUserId = get_current_user_id();
}

$fetchArgs = array_filter([
    'order_by'          => $tabMap[$tab] !== 'added_at' ? $tabMap[$tab] : 'created_at',
    'order_dir'         => 'DESC',
    'page'              => $page,
    'per_page'          => 24,
    'genre_id'          => $genreId,
    'country_code'      => $countryCode,
    'year'              => $year,
    'min_rating'        => $minRating,
    'only_rated'        => $onlyRated ?: null,
    'favorited_by_user' => $favoritedByUserId,
], static fn ($v) => $v !== null && $v !== '');

$result     = vinspe_listings_fetch($fetchArgs);
$musicVideos = $result['items'];
$totalItems  = $result['total'];
$perPageVal  = $result['per_page'];
$totalPages  = $perPageVal > 0 ? (int) ceil($totalItems / $perPageVal) : 0;

$pagination = (object) [
    'total'        => $totalItems,
    'total_pages'  => $totalPages,
    'current_page' => $page,
];

// ── Filter state for template ────────────────────────────────────────────────

$listingFilters = [
    'tab'        => $tab,
    'genre'      => $genreSlug,
    'country'    => $_GET['country'] ?? '',
    'year'       => $year ? (string) $year : '',
    'min_rating' => $minRating ? number_format($minRating, 1) : '',
    'only_rated' => $onlyRated,
];

// ── Genres and countries for filter selects ──────────────────────────────────

$listingGenres    = get_terms(['taxonomy' => 'mv_genre', 'hide_empty' => false]) ?: [];
$listingCountries = $wpdb->get_results(
    "SELECT code, name_pt_br FROM {$prefix}mv_countries ORDER BY name_pt_br ASC"
) ?: [];

// ── User state ───────────────────────────────────────────────────────────────

$userFavoriteIds  = [];
$userLikedObjects = [];

if (is_user_logged_in()) {
    $userId = get_current_user_id();

    $favRows = $wpdb->get_col($wpdb->prepare(
        "SELECT music_video_id FROM {$prefix}mv_favorites WHERE user_id = %d",
        $userId,
    )) ?: [];
    $userFavoriteIds = array_map('intval', $favRows);

    $likeRows = $wpdb->get_results($wpdb->prepare(
        "SELECT object_type, object_id FROM {$prefix}mv_likes WHERE user_id = %d",
        $userId,
    )) ?: [];
    foreach ($likeRows as $likeRow) {
        $userLikedObjects[(string) $likeRow->object_type . ':' . (int) $likeRow->object_id] = true;
    }
}

// ── Render ───────────────────────────────────────────────────────────────────

include get_template_directory() . '/templates/pages/listings.php';

<?php

/**
 * Internal smoke checks for the local Docker WordPress runtime.
 *
 * Usage:
 * docker compose run --rm wpcli wp eval-file /var/www/html/wp-content/themes/vinspe/tools/local-smoke.php --allow-root
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "This script must run inside WordPress.\n");
    exit(1);
}

global $wpdb;

$prefix = $wpdb->prefix;
$GLOBALS['vinspe_smoke_checks'] = [];
$GLOBALS['vinspe_smoke_failures'] = [];

function vinspe_smoke_record(string $name, bool $passed, string $detail = ''): void
{
    $GLOBALS['vinspe_smoke_checks'][] = ['name' => $name, 'passed' => $passed, 'detail' => $detail];

    if (!$passed) {
        $GLOBALS['vinspe_smoke_failures'][] = $name . ($detail !== '' ? ': ' . $detail : '');
    }
}

function vinspe_smoke_require(bool $condition, string $name, string $detail = ''): void
{
    vinspe_smoke_record($name, $condition, $detail);
}

function vinspe_smoke_envelope(mixed $body): bool
{
    return is_array($body)
        && array_key_exists('data', $body)
        && array_key_exists('meta', $body)
        && array_key_exists('errors', $body);
}

function vinspe_smoke_dispatch(string $method, string $route, array $params = [], int $userId = 0, ?string $nonce = null): array
{
    wp_set_current_user($userId);

    $request = new WP_REST_Request($method, $route);

    foreach ($params as $key => $value) {
        $request->set_param($key, $value);
    }

    if ($nonce !== null) {
        $request->set_header('X-WP-Nonce', $nonce);
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode($params));
    }

    $response = rest_do_request($request);

    if (is_wp_error($response)) {
        $code = $response->get_error_code();
        $data = $response->get_error_data($code);

        return [
            'status' => is_array($data) && isset($data['status']) ? (int) $data['status'] : 500,
            'body' => [
                'data' => null,
                'meta' => null,
                'errors' => [[
                    'code' => $code,
                    'message' => $response->get_error_message($code),
                ]],
            ],
        ];
    }

    return [
        'status' => $response->get_status(),
        'body' => $response->get_data(),
        'headers' => $response->get_headers(),
    ];
}

if (!did_action('rest_api_init')) {
    do_action('rest_api_init');
}

$requiredTables = [
    'mv_music_videos',
    'mv_relationships',
    'mv_countries',
    'mv_music_video_countries',
    'mv_reviews',
    'mv_reviews_history',
    'mv_follows',
    'mv_activity',
    'mv_likes',
    'mv_comments',
    'mv_lists',
    'mv_list_items',
    'mv_favorites',
    'mv_video_embeds',
    'mv_contributions',
    'mv_entity_history',
    'mv_ad_campaigns',
    'mv_ad_creatives',
    'mv_ad_impressions',
    'mv_ad_clicks',
    'mv_import_jobs',
    'mv_import_logs',
    'mv_imvdb_map',
    'mv_login_attempts',
    'mv_audit_log',
];

$existingTables = $wpdb->get_col($wpdb->prepare(
    'SHOW TABLES LIKE %s',
    $wpdb->esc_like($prefix . 'mv_') . '%',
));
$missingTables = array_values(array_diff(
    array_map(static fn(string $table): string => $prefix . $table, $requiredTables),
    $existingTables,
));

vinspe_smoke_require($missingTables === [], 'schema_has_25_custom_tables', implode(', ', $missingTables));

$counts = [
    'music_videos' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_music_videos"),
    'relationships' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_relationships"),
    'reviews' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_reviews"),
    'lists' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_lists"),
    'embeds' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_video_embeds"),
    'ads' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_ad_creatives"),
];

vinspe_smoke_require($counts['music_videos'] >= 6, 'seed_has_music_videos', (string) $counts['music_videos']);
vinspe_smoke_require($counts['relationships'] >= 18, 'seed_has_relationships', (string) $counts['relationships']);
vinspe_smoke_require($counts['reviews'] >= 6, 'seed_has_reviews', (string) $counts['reviews']);
vinspe_smoke_require($counts['lists'] >= 2, 'seed_has_lists', (string) $counts['lists']);
vinspe_smoke_require($counts['embeds'] >= 6, 'seed_has_embeds', (string) $counts['embeds']);
vinspe_smoke_require($counts['ads'] >= 2, 'seed_has_ads', (string) $counts['ads']);

$adminFlowTypes = [
    'music_video' => 'Smoke Music Video',
    'mv_artist' => 'Smoke Artist',
    'mv_director' => 'Smoke Director',
    'mv_studio' => 'Smoke Studio',
];

foreach ($adminFlowTypes as $postType => $title) {
    $slug = 'vinspe-smoke-' . str_replace('_', '-', $postType);
    $postId = wp_insert_post([
        'post_type' => $postType,
        'post_status' => 'draft',
        'post_title' => $title,
        'post_name' => $slug,
    ], true);

    $created = !is_wp_error($postId) && (int) $postId > 0;
    vinspe_smoke_require($created, "admin_can_create_{$postType}", is_wp_error($postId) ? $postId->get_error_message() : '');

    if ($created) {
        $updated = wp_update_post([
            'ID' => (int) $postId,
            'post_title' => $title . ' Edited',
        ], true);
        vinspe_smoke_require(!is_wp_error($updated), "admin_can_edit_{$postType}", is_wp_error($updated) ? $updated->get_error_message() : '');
        wp_delete_post((int) $postId, true);
    }
}

$firstMv = $wpdb->get_row("SELECT id, post_id FROM {$prefix}mv_music_videos ORDER BY id ASC LIMIT 1", ARRAY_A);
$firstArtist = (int) $wpdb->get_var("SELECT entity_post_id FROM {$prefix}mv_relationships WHERE entity_type = 'artist' ORDER BY id ASC LIMIT 1");
$publicList = $wpdb->get_row("SELECT id, user_id FROM {$prefix}mv_lists WHERE visibility = 'public' ORDER BY id ASC LIMIT 1", ARRAY_A);
$privateList = $wpdb->get_row("SELECT id, user_id FROM {$prefix}mv_lists WHERE visibility = 'private' ORDER BY id ASC LIMIT 1", ARRAY_A);
$viewerId = (int) username_exists('vinspe_viewer');
$curatorId = (int) username_exists('vinspe_curator');

$publicGets = [
    'rest_music_videos_list' => ['/mvp/v1/music-videos', ['page' => 1, 'per_page' => 3, 'order_by' => 'avg_rating', 'order_dir' => 'DESC']],
    'rest_music_video_detail' => ['/mvp/v1/music-videos/' . (int) $firstMv['id'], []],
    'rest_artists' => ['/mvp/v1/artists', ['per_page' => 5]],
    'rest_directors' => ['/mvp/v1/directors', ['per_page' => 5]],
    'rest_studios' => ['/mvp/v1/studios', ['per_page' => 5]],
    'rest_genres' => ['/mvp/v1/genres', ['per_page' => 5]],
    'rest_tags' => ['/mvp/v1/tags', ['per_page' => 5]],
    'rest_countries' => ['/mvp/v1/countries', []],
    'rest_public_lists' => ['/mvp/v1/lists', ['per_page' => 5]],
    'rest_public_profile' => ['/mvp/v1/users/' . $curatorId . '/profile', []],
    'rest_entity_videos' => ['/mvp/v1/artists/' . $firstArtist . '/music-videos', []],
    'rest_reviews' => ['/mvp/v1/music-videos/' . (int) $firstMv['id'] . '/reviews', []],
];

foreach ($publicGets as $name => [$route, $params]) {
    $result = vinspe_smoke_dispatch('GET', $route, $params);
    vinspe_smoke_require($result['status'] === 200, $name . '_status_200', 'status=' . $result['status']);
    vinspe_smoke_require(vinspe_smoke_envelope($result['body']), $name . '_envelope');
}

$filtered = vinspe_smoke_dispatch('GET', '/mvp/v1/music-videos', [
    'artist_id' => $firstArtist,
    'min_rating' => 8,
    'per_page' => 2,
]);
vinspe_smoke_require($filtered['status'] === 200, 'rest_music_video_filters_status_200', 'status=' . $filtered['status']);
vinspe_smoke_require(vinspe_smoke_envelope($filtered['body']), 'rest_music_video_filters_envelope');

$notFound = vinspe_smoke_dispatch('GET', '/mvp/v1/music-videos/999999999');
vinspe_smoke_require($notFound['status'] === 404, 'rest_404_status', 'status=' . $notFound['status']);
vinspe_smoke_require(vinspe_smoke_envelope($notFound['body']), 'rest_404_envelope');

$unauthenticated = vinspe_smoke_dispatch('GET', '/mvp/v1/users/me/favorites');
vinspe_smoke_require($unauthenticated['status'] === 401, 'rest_unauthenticated_401', 'status=' . $unauthenticated['status']);
vinspe_smoke_require(vinspe_smoke_envelope($unauthenticated['body']), 'rest_unauthenticated_401_envelope');

$privateAnon = vinspe_smoke_dispatch('GET', '/mvp/v1/lists/' . (int) $privateList['id']);
vinspe_smoke_require($privateAnon['status'] === 403, 'rest_private_list_anon_403', 'status=' . $privateAnon['status']);
vinspe_smoke_require(vinspe_smoke_envelope($privateAnon['body']), 'rest_private_list_anon_envelope');

wp_set_current_user((int) $privateList['user_id']);
$ownerNonce = wp_create_nonce('wp_rest');
$privateOwner = vinspe_smoke_dispatch('GET', '/mvp/v1/lists/' . (int) $privateList['id'], [], (int) $privateList['user_id']);
vinspe_smoke_require($privateOwner['status'] === 200, 'rest_private_list_owner_200', 'status=' . $privateOwner['status']);
vinspe_smoke_require(vinspe_smoke_envelope($privateOwner['body']), 'rest_private_list_owner_envelope');

$missingNonce = vinspe_smoke_dispatch('POST', '/mvp/v1/favorites', [
    'music_video_id' => (int) $firstMv['id'],
], $viewerId);
vinspe_smoke_require($missingNonce['status'] === 403, 'rest_write_missing_nonce_403', 'status=' . $missingNonce['status']);
vinspe_smoke_require(vinspe_smoke_envelope($missingNonce['body']), 'rest_write_missing_nonce_envelope');

wp_set_current_user($viewerId);
$viewerNonce = wp_create_nonce('wp_rest');
$favorite = vinspe_smoke_dispatch('POST', '/mvp/v1/favorites', [
    'music_video_id' => (int) $firstMv['id'],
], $viewerId, $viewerNonce);
vinspe_smoke_require(in_array($favorite['status'], [200, 201], true), 'rest_favorite_write_with_nonce', 'status=' . $favorite['status']);
vinspe_smoke_require(vinspe_smoke_envelope($favorite['body']), 'rest_favorite_write_envelope');

$like = vinspe_smoke_dispatch('POST', '/mvp/v1/likes', [
    'object_type' => 'music_video',
    'object_id' => (int) $firstMv['id'],
], $viewerId, $viewerNonce);
vinspe_smoke_require($like['status'] === 200, 'rest_like_write_with_nonce', 'status=' . $like['status']);
vinspe_smoke_require(vinspe_smoke_envelope($like['body']), 'rest_like_write_envelope');

$follow = vinspe_smoke_dispatch('POST', '/mvp/v1/users/' . $curatorId . '/follow', [], $viewerId, $viewerNonce);
vinspe_smoke_require($follow['status'] === 200, 'rest_follow_write_with_nonce', 'status=' . $follow['status']);
vinspe_smoke_require(vinspe_smoke_envelope($follow['body']), 'rest_follow_write_envelope');

$feed = vinspe_smoke_dispatch('GET', '/mvp/v1/users/' . $viewerId . '/feed', ['per_page' => 20], $viewerId);
vinspe_smoke_require($feed['status'] === 200, 'rest_feed_owner_200', 'status=' . $feed['status']);
vinspe_smoke_require(vinspe_smoke_envelope($feed['body']), 'rest_feed_envelope');

$oversized = new WP_REST_Request('POST', '/mvp/v1/favorites');
$oversized->set_header('Content-Length', (string) 1048577);
$oversized->set_header('X-WP-Nonce', $viewerNonce);
wp_set_current_user($viewerId);
$oversizedResponse = rest_do_request($oversized);
$oversizedStatus = is_wp_error($oversizedResponse)
    ? (int) ($oversizedResponse->get_error_data($oversizedResponse->get_error_code())['status'] ?? 500)
    : $oversizedResponse->get_status();
vinspe_smoke_require($oversizedStatus === 413, 'rest_payload_too_large_413', 'status=' . $oversizedStatus);

$oldRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
$oldForwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '198.51.100.250';
unset($_SERVER['HTTP_X_FORWARDED_FOR']);
$rateLimitKey = 'rate_limit:' . md5('198.51.100.250') . ':' . (int) floor(time() / 60);
wp_cache_delete($rateLimitKey, 'mvp_rate_limit');

for ($i = 0; $i < 60; $i++) {
    vinspe_smoke_dispatch('GET', '/mvp/v1/countries');
}

$rateLimited = vinspe_smoke_dispatch('GET', '/mvp/v1/countries');
vinspe_smoke_require($rateLimited['status'] === 429, 'rest_rate_limit_429', 'status=' . $rateLimited['status']);
vinspe_smoke_require(vinspe_smoke_envelope($rateLimited['body']), 'rest_rate_limit_429_envelope');
vinspe_smoke_require(isset($rateLimited['headers']['Retry-After']), 'rest_rate_limit_retry_after_header');

if ($oldRemoteAddr !== null) {
    $_SERVER['REMOTE_ADDR'] = $oldRemoteAddr;
} else {
    unset($_SERVER['REMOTE_ADDR']);
}

if ($oldForwarded !== null) {
    $_SERVER['HTTP_X_FORWARDED_FOR'] = $oldForwarded;
}

$routes = array_keys(rest_get_server()->get_routes());
$mvpRoutes = array_values(array_filter($routes, static fn(string $route): bool => str_starts_with($route, '/mvp/v1')));
sort($mvpRoutes);

$summary = [
    'ok' => $GLOBALS['vinspe_smoke_failures'] === [],
    'checks_total' => count($GLOBALS['vinspe_smoke_checks']),
    'checks_failed' => count($GLOBALS['vinspe_smoke_failures']),
    'failures' => $GLOBALS['vinspe_smoke_failures'],
    'counts' => $counts,
    'mvp_routes' => $mvpRoutes,
    'imvdb_key_configured' => (get_option('mvp_imvdb_api_key', '') !== '') || (getenv('IMVDB_APP_KEY') !== false && getenv('IMVDB_APP_KEY') !== ''),
];

echo wp_json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

if ($GLOBALS['vinspe_smoke_failures'] !== []) {
    exit(1);
}

<?php

declare(strict_types=1);

/**
 * Single template for the music_video CPT.
 * WordPress loads this automatically for /videoclipe/{slug} URLs.
 */

global $wpdb;

$post = get_queried_object();
if (!$post instanceof WP_Post) {
    wp_die(esc_html__('Videoclipe não encontrado.', 'vinspe'), 404);
}

$prefix = $wpdb->prefix;
$postId = (int) $post->ID;

/* ── Fetch mv row ── */
$mv = $wpdb->get_row($wpdb->prepare(
    "SELECT mv.*,
        COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS title,
        (
            SELECT COUNT(*)
            FROM {$prefix}mv_favorites fav
            WHERE fav.music_video_id = mv.id
        ) AS favorite_count,
        (
            SELECT COUNT(*)
            FROM {$prefix}mv_reviews rr
            WHERE rr.music_video_id = mv.id AND rr.status = 'published'
        ) AS review_count,
        (
            SELECT ap.post_title
            FROM {$prefix}mv_relationships ar
            INNER JOIN {$prefix}posts ap ON ap.ID = ar.entity_post_id
            WHERE ar.music_video_id = mv.id
              AND ar.entity_type IN ('artist','featured_artist')
            ORDER BY ar.sort_order ASC, ar.id ASC
            LIMIT 1
        ) AS artist_name,
        (
            SELECT ap.post_name
            FROM {$prefix}mv_relationships ar
            INNER JOIN {$prefix}posts ap ON ap.ID = ar.entity_post_id
            WHERE ar.music_video_id = mv.id
              AND ar.entity_type IN ('artist','featured_artist')
            ORDER BY ar.sort_order ASC, ar.id ASC
            LIMIT 1
        ) AS artist_slug,
        (
            SELECT ap.ID
            FROM {$prefix}mv_relationships ar
            INNER JOIN {$prefix}posts ap ON ap.ID = ar.entity_post_id
            WHERE ar.music_video_id = mv.id
              AND ar.entity_type IN ('artist','featured_artist')
            ORDER BY ar.sort_order ASC, ar.id ASC
            LIMIT 1
        ) AS artist_id,
        (
            SELECT dp.post_title
            FROM {$prefix}mv_relationships dr
            INNER JOIN {$prefix}posts dp ON dp.ID = dr.entity_post_id
            WHERE dr.music_video_id = mv.id
              AND dr.entity_type = 'director'
            ORDER BY dr.sort_order ASC, dr.id ASC
            LIMIT 1
        ) AS director_name,
        (
            SELECT dp.post_name
            FROM {$prefix}mv_relationships dr
            INNER JOIN {$prefix}posts dp ON dp.ID = dr.entity_post_id
            WHERE dr.music_video_id = mv.id
              AND dr.entity_type = 'director'
            ORDER BY dr.sort_order ASC, dr.id ASC
            LIMIT 1
        ) AS director_slug,
        (
            SELECT dp.ID
            FROM {$prefix}mv_relationships dr
            INNER JOIN {$prefix}posts dp ON dp.ID = dr.entity_post_id
            WHERE dr.music_video_id = mv.id
              AND dr.entity_type = 'director'
            ORDER BY dr.sort_order ASC, dr.id ASC
            LIMIT 1
        ) AS director_id
     FROM {$prefix}mv_music_videos mv
     INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
     WHERE mv.post_id = %d",
    $postId,
));

/* ── Fetch embeds ── */
$embeds = [];
if ($mv) {
    $embeds = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$prefix}mv_video_embeds
         WHERE music_video_id = %d AND status = 'active'
         ORDER BY is_primary DESC, id ASC",
        (int) $mv->id,
    )) ?: [];

}

/* ── Fetch reviews ── */
$reviews = [];
$reviewComments = [];
if ($mv) {
    $reviews = $wpdb->get_results($wpdb->prepare(
        "SELECT r.*,
            u.display_name AS author_name,
            u.user_login AS author_slug,
            avatar.meta_value AS author_avatar_url
         FROM {$prefix}mv_reviews r
         INNER JOIN {$prefix}users u ON u.ID = r.user_id
         LEFT JOIN {$prefix}usermeta avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
         WHERE r.music_video_id = %d AND r.status = 'published'
         ORDER BY r.created_at DESC
         LIMIT 20",
        (int) $mv->id,
    )) ?: [];

    $reviewIds = array_values(array_filter(array_map(static fn ($review) => (int) ($review->id ?? 0), $reviews)));

    if ($reviewIds !== []) {
        $placeholders = implode(',', array_fill(0, count($reviewIds), '%d'));
        $commentRows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.*,
                u.display_name  AS author_name,
                u.user_login    AS author_slug,
                avatar.meta_value AS author_avatar_url,
                pu.display_name AS parent_author_name
             FROM {$prefix}mv_comments c
             INNER JOIN {$prefix}users u ON u.ID = c.user_id
             LEFT JOIN {$prefix}usermeta avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
             LEFT JOIN {$prefix}mv_comments pc ON pc.id = c.parent_id
             LEFT JOIN {$prefix}users pu ON pu.ID = pc.user_id
             WHERE c.object_type = 'review'
               AND c.object_id IN ({$placeholders})
               AND c.status = 'published'
             ORDER BY c.created_at ASC",
            ...$reviewIds,
        )) ?: [];

        $seenComments = [];
        foreach ($commentRows as $comment) {
            $reviewId = (int) $comment->object_id;
            $parentId = isset($comment->parent_id) ? (int) $comment->parent_id : 0;
            $dedupeKey = implode('|', [
                (string) ($comment->user_id ?? ''),
                (string) $reviewId,
                (string) $parentId,
                trim((string) ($comment->comment_text ?? '')),
            ]);

            if (isset($seenComments[$dedupeKey])) {
                continue;
            }

            $seenComments[$dedupeKey] = true;

            if (!isset($reviewComments[$reviewId])) {
                $reviewComments[$reviewId] = ['roots' => [], 'replies' => []];
            }

            if ($parentId > 0) {
                $reviewComments[$reviewId]['replies'][$parentId][] = $comment;
            } else {
                $reviewComments[$reviewId]['roots'][] = $comment;
            }
        }
    }
}

/* ── Current user review ── */
$userReview = null;
$userFavoriteIds = [];
$userLikedObjects = [];
$userListedVideoIds = [];
if (is_user_logged_in() && $mv) {
    $userId = get_current_user_id();
    $userReview = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$prefix}mv_reviews WHERE music_video_id = %d AND user_id = %d LIMIT 1",
        (int) $mv->id,
        $userId,
    ));

    $favoriteRows = $wpdb->get_col($wpdb->prepare(
        "SELECT music_video_id FROM {$prefix}mv_favorites WHERE user_id = %d",
        $userId,
    )) ?: [];
    $userFavoriteIds = array_map('intval', $favoriteRows);

    $likeRows = $wpdb->get_results($wpdb->prepare(
        "SELECT object_type, object_id FROM {$prefix}mv_likes WHERE user_id = %d",
        $userId,
    )) ?: [];
    foreach ($likeRows as $likeRow) {
        $userLikedObjects[(string) $likeRow->object_type . ':' . (int) $likeRow->object_id] = true;
    }

    $listedRows = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT pi.music_video_id
         FROM {$prefix}mv_playlist_items pi
         INNER JOIN {$prefix}mv_playlists pl ON pl.id = pi.playlist_id
         WHERE pl.user_id = %d",
        $userId,
    )) ?: [];
    $userListedVideoIds = array_map('intval', $listedRows);
}

/* ── Fetch related videos (same artist) ── */
$relatedVideos = [];
if ($mv && !empty($mv->artist_name)) {
    $related = $wpdb->get_results($wpdb->prepare(
        "SELECT mv2.*,
            COALESCE(NULLIF(mv2.title_pt_br, ''), p2.post_title) AS title,
            (
                SELECT ap.post_title
                FROM {$prefix}mv_relationships ar2
                INNER JOIN {$prefix}posts ap ON ap.ID = ar2.entity_post_id
                WHERE ar2.music_video_id = mv2.id
                  AND ar2.entity_type IN ('artist','featured_artist')
                ORDER BY ar2.sort_order ASC, ar2.id ASC
                LIMIT 1
            ) AS artist_name
         FROM {$prefix}mv_relationships rel
         INNER JOIN {$prefix}mv_music_videos mv2 ON mv2.id = rel.music_video_id
         INNER JOIN {$prefix}posts p2 ON p2.ID = mv2.post_id
         WHERE rel.entity_post_id = (
             SELECT r.entity_post_id FROM {$prefix}mv_relationships r
             WHERE r.music_video_id = %d AND r.entity_type IN ('artist','featured_artist')
             LIMIT 1
         )
           AND mv2.id != %d
           AND mv2.status = 'published'
           AND p2.post_status = 'publish'
         ORDER BY mv2.avg_rating DESC
         LIMIT 4",
        (int) $mv->id,
        (int) $mv->id,
    )) ?: [];
    $relatedVideos = $related;
}

/* ── Fetch public lists containing this video ── */
$inLists = [];
if ($mv) {
    $inLists = $wpdb->get_results($wpdb->prepare(
        "SELECT pl.id, pl.title, pl.user_id, u.display_name AS creator
         FROM {$prefix}mv_playlist_items pi
         INNER JOIN {$prefix}mv_playlists pl ON pl.id = pi.playlist_id
         INNER JOIN {$prefix}users u ON u.ID = pl.user_id
         WHERE pi.music_video_id = %d AND pl.visibility = 'public'
         ORDER BY pi.added_at DESC
         LIMIT 5",
        (int) $mv->id,
    )) ?: [];
}

include get_template_directory() . '/templates/pages/music-video-detail.php';

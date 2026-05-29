<?php

declare(strict_types=1);

/**
 * Route handler: /feed
 *
 * Feed social de atividade — eventos dos usuários seguidos + comunidade global.
 */

global $wpdb;
$prefix        = $wpdb->prefix;
$currentUserId = get_current_user_id();
$isLoggedIn    = $currentUserId > 0;

// ── Helpers temporais pt-BR ───────────────────────────────────────────────────

$ptbrAgo = static function (string $dt): string {
    if (!$dt) return '';
    $ts  = strtotime($dt);
    if (!$ts) return '';
    $ago = time() - $ts;
    $isEn = vinspe_lang() === 'en';
    if ($ago < 60)     return $isEn ? 'just now'               : 'agora mesmo';
    if ($ago < 3600)   return $isEn ? sprintf('%d min ago', intdiv($ago, 60))    : sprintf('há %d min', intdiv($ago, 60));
    if ($ago < 86400)  return $isEn ? sprintf('%dh ago', intdiv($ago, 3600))     : sprintf('há %dh', intdiv($ago, 3600));
    $days = intdiv($ago, 86400);
    if ($ago < 604800) return $isEn ? ($days === 1 ? '1 day ago' : sprintf('%d days ago', $days)) : ($days === 1 ? 'há 1 dia' : sprintf('há %d dias', $days));
    $mPt = [1=>'jan',2=>'fev',3=>'mar',4=>'abr',5=>'mai',6=>'jun',7=>'jul',8=>'ago',9=>'set',10=>'out',11=>'nov',12=>'dez'];
    $mEn = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'];
    $day = (int) gmdate('j', $ts); $mon = (int) gmdate('n', $ts);
    return $isEn ? $day . ' ' . $mEn[$mon] : gmdate('j', $ts) . ' de ' . $mPt[$mon];
};

// ── Labels de ação ────────────────────────────────────────────────────────────

$actionLabels = vinspe_lang() === 'en' ? [
    'review_published' => 'reviewed',
    'playlist_add'     => 'added to list',
    'favorited'        => 'liked',
    'followed_user'    => 'started following',
] : [
    'review_published' => 'avaliou',
    'playlist_add'     => 'adicionou à lista',
    'favorited'        => 'favoritou',
    'followed_user'    => 'começou a seguir',
];

// ── Query enriquecida para o feed ─────────────────────────────────────────────

/**
 * Busca atividades enriquecidas com dados do ator e do objeto.
 */
function vinspe_fetch_feed_items(\wpdb $wpdb, string $prefix, int $userId, bool $followedOnly, int $limit, int $offset): array
{
    $actTable = $prefix . 'mv_activity';
    $folTable = $prefix . 'mv_follows';

    $joinFollow  = $followedOnly ? "INNER JOIN `{$folTable}` f ON f.followed_id = a.actor_id AND f.follower_id = {$userId}" : '';
    $whereClause = "WHERE a.action_type != '' AND a.action_type IS NOT NULL";

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT
            a.id, a.actor_id, a.action_type, a.object_type, a.object_id, a.target_id, a.created_at,
            u.display_name     AS actor_name,
            u.user_login       AS actor_slug,
            um.meta_value      AS actor_avatar_url,
            -- MV quando object_type = 'music_video' ou 'review'
            COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS mv_title,
            mv.slug            AS mv_slug,
            mv.thumb_large     AS mv_thumb,
            mv.avg_rating      AS mv_avg_rating,
            -- Playlist quando action=playlist_add (target_id = playlist)
            pl.title           AS playlist_title,
            pl.slug            AS playlist_slug,
            -- User seguido (followed_user)
            tu.display_name    AS followed_name,
            tu.user_login      AS followed_slug,
            tum.meta_value     AS followed_avatar,
            -- Review rating (review_published: object_id = mv_id, busca review do ator)
            rev.rating         AS review_rating,
            rev.review_text    AS review_text
         FROM `{$actTable}` a
         INNER JOIN `{$wpdb->users}` u ON u.ID = a.actor_id
         LEFT JOIN `{$wpdb->usermeta}` um ON um.user_id = a.actor_id AND um.meta_key = 'vinspe_avatar_url'
         -- Music video (object ou review target)
         LEFT JOIN `{$prefix}mv_music_videos` mv ON mv.id = a.object_id AND a.object_type IN ('music_video','review')
         LEFT JOIN `{$wpdb->posts}` p ON p.ID = mv.post_id
         -- Playlist (target quando playlist_add)
         LEFT JOIN `{$prefix}mv_playlists` pl ON pl.id = a.target_id AND a.action_type = 'playlist_add'
         -- Usuário seguido
         LEFT JOIN `{$wpdb->users}` tu ON tu.ID = a.object_id AND a.object_type = 'user'
         LEFT JOIN `{$wpdb->usermeta}` tum ON tum.user_id = a.object_id AND tum.meta_key = 'vinspe_avatar_url' AND a.object_type = 'user'
         -- Review do ator para o MV (review_published)
         LEFT JOIN `{$prefix}mv_reviews` rev ON rev.user_id = a.actor_id AND rev.music_video_id = a.object_id AND a.action_type = 'review_published'
         {$joinFollow}
         {$whereClause}
         ORDER BY a.created_at DESC
         LIMIT %d OFFSET %d",
        $limit,
        $offset
    )) ?: [];

    return $rows;
}

// ── Feed do usuário (quem ele segue) ─────────────────────────────────────────

$myFeedItems = [];
$myFeedTotal = 0;
$followingCount = 0;

if ($isLoggedIn) {
    $followingCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_follows WHERE follower_id = %d",
        $currentUserId
    ));

    if ($followingCount > 0) {
        $myFeedTotal = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$prefix}mv_activity a
             INNER JOIN {$prefix}mv_follows f ON f.followed_id = a.actor_id AND f.follower_id = %d
             WHERE a.action_type != '' AND a.action_type IS NOT NULL",
            $currentUserId
        ));
        $myFeedItems = vinspe_fetch_feed_items($wpdb, $prefix, $currentUserId, true, 20, 0);
    }
}

// ── Feed global da comunidade ─────────────────────────────────────────────────

$communityItems = vinspe_fetch_feed_items($wpdb, $prefix, $currentUserId, false, 20, 0);
$communityTotal = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$prefix}mv_activity WHERE action_type != '' AND action_type IS NOT NULL"
);

// ── Sugestões: quem seguir ────────────────────────────────────────────────────

$suggestedUsers = $wpdb->get_results($wpdb->prepare(
    "SELECT
        u.ID, u.display_name, u.user_login,
        um.meta_value AS avatar_url,
        COUNT(r.id) AS review_count,
        (SELECT COUNT(*) FROM {$prefix}mv_follows ff WHERE ff.followed_id = u.ID) AS follower_count
     FROM {$wpdb->users} u
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'vinspe_avatar_url'
     LEFT JOIN {$prefix}mv_reviews r ON r.user_id = u.ID AND r.status = 'published'
     WHERE u.ID != %d
       AND u.ID NOT IN (
           SELECT followed_id FROM {$prefix}mv_follows WHERE follower_id = %d
       )
     GROUP BY u.ID
     HAVING review_count > 0
     ORDER BY review_count DESC, follower_count DESC
     LIMIT 6",
    $currentUserId ?: 0,
    $currentUserId ?: 0
)) ?: [];

// ── Quem o usuário já segue ───────────────────────────────────────────────────

$alreadyFollowing = [];
if ($isLoggedIn) {
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT followed_id FROM {$prefix}mv_follows WHERE follower_id = %d",
        $currentUserId
    ));
    foreach ($rows as $r) $alreadyFollowing[] = (int)$r->followed_id;
}

// ── Em alta esta semana (videoclipes) ─────────────────────────────────────────

$trendingMvs = $wpdb->get_results(
    "SELECT mv.id, mv.slug, mv.avg_rating, mv.rating_count,
            COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
            mv.thumb_large, mv.thumb_original,
            (SELECT ap.post_title FROM {$prefix}mv_relationships ar
             INNER JOIN {$wpdb->posts} ap ON ap.ID = ar.entity_post_id
             WHERE ar.music_video_id = mv.id AND ar.entity_type IN ('artist','featured_artist')
             ORDER BY ar.sort_order ASC LIMIT 1) AS artist_name
     FROM {$prefix}mv_music_videos mv
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE mv.status = 'published' AND mv.avg_rating > 0
     ORDER BY mv.avg_rating DESC, mv.rating_count DESC
     LIMIT 5"
) ?: [];

// ── Estatísticas da comunidade ────────────────────────────────────────────────

$communityStats = [
    'reviews'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_reviews WHERE status = 'published'"),
    'videos'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_music_videos WHERE status = 'published'"),
    'users'    => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}"),
    'playlists' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_playlists WHERE visibility = 'public'"),
];

include get_template_directory() . '/templates/pages/feed.php';

<?php

declare(strict_types=1);

/**
 * Route handler: /lista/{slug}
 *
 * Página de detalhe de uma lista de videoclipes.
 */

global $wpdb;
$prefix    = $wpdb->prefix;
$listSlug  = sanitize_text_field((string) get_query_var('vinspe_list_slug', ''));
$currentUserId = get_current_user_id();

if ($listSlug === '') {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    include get_query_template('404');
    exit;
}

// ── Resolve slug → lista ──────────────────────────────────────────────────────

$list = $wpdb->get_row($wpdb->prepare(
    "SELECT p.*, u.display_name AS author_name, u.user_login AS author_slug,
            um.meta_value AS author_avatar_url
     FROM {$prefix}mv_playlists p
     INNER JOIN {$wpdb->users} u ON u.ID = p.user_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
     WHERE p.slug = %s LIMIT 1",
    $listSlug
));

if ($list === null) {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    include get_query_template('404');
    exit;
}

// ── Controle de acesso para listas privadas ───────────────────────────────────

$isOwner = $currentUserId > 0 && $currentUserId === (int) $list->user_id;

if ($list->visibility === 'private' && !$isOwner) {
    if ($currentUserId === 0) {
        wp_redirect(wp_login_url(home_url('/lista/' . $listSlug)));
        exit;
    }
    wp_die(esc_html__('Esta lista é privada.', 'vinspe'), 403);
}

// ── Itens da lista com dados do videoclipe ────────────────────────────────────

$page    = max(1, (int) ($_GET['paged'] ?? 1));
$perPage = 20;
$offset  = ($page - 1) * $perPage;

$totalItems = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_playlist_items WHERE playlist_id = %d",
    (int) $list->id
));

$listItems = $wpdb->get_results($wpdb->prepare(
    "SELECT pi.id AS item_id, pi.position, pi.added_at,
            mv.id, mv.slug, mv.avg_rating, mv.rating_count, mv.like_count,
            mv.release_year, mv.thumb_large, mv.thumb_original,
            COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS title,
            (
                SELECT ap.post_title
                FROM {$prefix}mv_relationships ar
                INNER JOIN {$wpdb->posts} ap ON ap.ID = ar.entity_post_id
                WHERE ar.music_video_id = mv.id
                  AND ar.entity_type IN ('artist','featured_artist')
                ORDER BY ar.sort_order ASC LIMIT 1
            ) AS artist_name
     FROM {$prefix}mv_playlist_items pi
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE pi.playlist_id = %d
     ORDER BY pi.position ASC
     LIMIT %d OFFSET %d",
    (int) $list->id,
    $perPage,
    $offset
)) ?: [];

$totalPages = (int) ceil($totalItems / $perPage);

// ── Comentários (primeira página) ────────────────────────────────────────────

$comments = $wpdb->get_results($wpdb->prepare(
    "SELECT c.*, u.display_name AS author_name, u.user_login AS author_slug,
            um.meta_value AS author_avatar_url
     FROM {$prefix}mv_list_comments c
     INNER JOIN {$wpdb->users} u ON u.ID = c.user_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = c.user_id AND um.meta_key = 'vinspe_avatar_url'
     WHERE c.playlist_id = %d
     ORDER BY c.created_at DESC
     LIMIT 20 OFFSET 0",
    (int) $list->id
)) ?: [];

$totalComments = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_list_comments WHERE playlist_id = %d",
    (int) $list->id
));

// ── Helper pt-BR ──────────────────────────────────────────────────────────────

$ptbrAgo = static function (string $dt): string {
    if (!$dt) return '';
    $ts  = strtotime($dt);
    if (!$ts) return '';
    $ago = time() - $ts;
    $isEn = vinspe_lang() === 'en';
    if ($ago < 60)     return $isEn ? 'just now' : 'agora mesmo';
    if ($ago < 3600)   return $isEn ? sprintf('%d min ago', intdiv($ago, 60))  : sprintf('há %d min', intdiv($ago, 60));
    if ($ago < 86400)  return $isEn ? sprintf('%dh ago', intdiv($ago, 3600))   : sprintf('há %dh', intdiv($ago, 3600));
    if ($ago < 604800) return $isEn ? sprintf('%d days ago', intdiv($ago, 86400)) : sprintf('há %d dias', intdiv($ago, 86400));
    $mPt = [1=>'jan',2=>'fev',3=>'mar',4=>'abr',5=>'mai',6=>'jun',7=>'jul',8=>'ago',9=>'set',10=>'out',11=>'nov',12=>'dez'];
    $mEn = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'];
    $day = (int) gmdate('j', $ts); $mon = (int) gmdate('n', $ts); $year = gmdate('Y', $ts);
    return $isEn
        ? $day . ' ' . $mEn[$mon] . ' ' . $year
        : $day . ' de ' . $mPt[$mon] . ' de ' . $year;
};

$ptbrDate = static function (string $dt): string {
    if (!$dt) return '';
    $ts = strtotime($dt);
    if (!$ts) return '';
    $isEn = vinspe_lang() === 'en';
    $mPt = [1=>'jan',2=>'fev',3=>'mar',4=>'abr',5=>'mai',6=>'jun',7=>'jul',8=>'ago',9=>'set',10=>'out',11=>'nov',12=>'dez'];
    $mEn = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'];
    $day = (int) gmdate('j', $ts); $mon = (int) gmdate('n', $ts); $year = gmdate('Y', $ts);
    return $isEn
        ? $day . ' ' . $mEn[$mon] . ' ' . $year
        : $day . ' de ' . $mPt[$mon] . ' de ' . $year;
};

// ── Cover thumbs ──────────────────────────────────────────────────────────────

$coverThumbs = $wpdb->get_results($wpdb->prepare(
    "SELECT mv.thumb_large, mv.thumb_original
     FROM {$prefix}mv_playlist_items pi
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id
     WHERE pi.playlist_id = %d
     ORDER BY pi.position ASC LIMIT 4",
    (int) $list->id
)) ?: [];

// ── Dados extras para features sociais ───────────────────────────────────────

// Média de rating dos clipes desta lista
$listAvgRating = $wpdb->get_var($wpdb->prepare(
    "SELECT AVG(mv.avg_rating)
     FROM {$prefix}mv_playlist_items pi
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id
     WHERE pi.playlist_id = %d AND mv.avg_rating > 0",
    (int) $list->id
));
$listAvgRating = $listAvgRating !== null ? round((float)$listAvgRating, 1) : null;

// Usuário curtiu esta lista?
$userLikedList = false;
if ($currentUserId > 0) {
    $userLikedList = (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_likes WHERE user_id = %d AND object_type = 'playlist' AND object_id = %d",
        $currentUserId, (int)$list->id
    ));
}

// Outras listas do mesmo curador
$otherLists = $wpdb->get_results($wpdb->prepare(
    "SELECT id, slug, title, item_count FROM {$prefix}mv_playlists
     WHERE user_id = %d AND visibility = 'public' AND id != %d
     ORDER BY item_count DESC LIMIT 4",
    (int)$list->user_id, (int)$list->id
)) ?: [];

// Primeiro thumb da lista para destaque no hero
$heroThumb = $wpdb->get_var($wpdb->prepare(
    "SELECT COALESCE(NULLIF(mv.thumb_large,''), mv.thumb_original)
     FROM {$prefix}mv_playlist_items pi
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id
     WHERE pi.playlist_id = %d AND mv.thumb_large != ''
     ORDER BY pi.position ASC LIMIT 1",
    (int)$list->id
));

// Usuário já tem essa lista salva (forked)?
$userForkedList = false;
if ($currentUserId > 0 && !$isOwner) {
    $forkTitle = 'Cópia: ' . ($list->title ?? '');
    $userForkedList = (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_playlists WHERE user_id = %d AND title = %s",
        $currentUserId, $forkTitle
    ));
}

include get_template_directory() . '/templates/pages/lista-detalhe.php';

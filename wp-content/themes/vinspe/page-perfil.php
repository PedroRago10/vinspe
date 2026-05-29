<?php
declare(strict_types=1);

/**
 * Route handler: /perfil/{slug}
 * Suporta visualização própria (com Configurações) e de terceiros.
 */

global $wpdb;
$prefix     = $wpdb->prefix;
$perfilSlug = sanitize_user((string) get_query_var('vinspe_perfil_slug', ''), true);

if ($perfilSlug === '') {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    include get_query_template('404');
    exit;
}

$profileUser = get_user_by('login', $perfilSlug);
if (!$profileUser) {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    include get_query_template('404');
    exit;
}

$profileUserId = (int) $profileUser->ID;
$currentUserId = get_current_user_id();
$isOwnProfile  = $currentUserId > 0 && $currentUserId === $profileUserId;

// ── Contadores ────────────────────────────────────────────────────────────────

$followerCount  = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_follows WHERE followed_id = %d", $profileUserId));

$followingCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_follows WHERE follower_id = %d", $profileUserId));

$reviewCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_reviews WHERE user_id = %d AND status = 'published'", $profileUserId));

$listCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_playlists WHERE user_id = %d AND visibility = 'public'", $profileUserId));

$favoriteCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_favorites WHERE user_id = %d", $profileUserId));

// ── É seguindo? ───────────────────────────────────────────────────────────────

$isFollowing = false;
if ($currentUserId > 0 && !$isOwnProfile) {
    $isFollowing = (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_follows WHERE follower_id = %d AND followed_id = %d",
        $currentUserId, $profileUserId));
}

// ── Bio, avatar, banner, links ────────────────────────────────────────────────

$bio           = (string) get_user_meta($profileUserId, 'description', true);
$avatarUrl     = (string) get_user_meta($profileUserId, 'vinspe_avatar_url', true);
$bannerUrl     = (string) get_user_meta($profileUserId, 'vinspe_banner_url', true);
$socialLinks   = (array)  get_user_meta($profileUserId, 'vinspe_social_links', true);
$socialLinks   = array_merge(['instagram'=>'','youtube'=>'','twitter'=>'','website'=>''], $socialLinks);
$displayName   = (string) ($profileUser->display_name ?? '');
$userLogin     = (string) ($profileUser->user_login ?? '');
$initial       = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1)) : '?';

// ── Média e tier de reputação ─────────────────────────────────────────────────

$avgRating = $wpdb->get_var($wpdb->prepare(
    "SELECT AVG(rating) FROM {$prefix}mv_reviews WHERE user_id = %d AND status = 'published'", $profileUserId));
$avgRating = $avgRating !== null ? (float) $avgRating : null;

// Reputação baseada em contribuições aprovadas
$totalApproved  = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_contributions WHERE user_id = %d AND status = 'approved'", $profileUserId));
$totalPending   = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_contributions WHERE user_id = %d AND status = 'pending'", $profileUserId));
$totalRejected  = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_contributions WHERE user_id = %d AND status = 'rejected'", $profileUserId));
$reputationScore = max(0, ($totalApproved * 10) - ($totalRejected * 5));

if ($reputationScore >= 500)     $tierLabel = vinspe_lang() === 'en' ? 'Expert'       : 'Especialista';
elseif ($reputationScore >= 200) $tierLabel = vinspe_lang() === 'en' ? 'Collaborator' : 'Colaborador';
elseif ($reputationScore >= 50)  $tierLabel = vinspe_lang() === 'en' ? 'Contributor'  : 'Contribuidor';
else                              $tierLabel = vinspe_lang() === 'en' ? 'Novice'       : 'Novato';

// ── Stats aprimorados ─────────────────────────────────────────────────────────

// Gênero mais avaliado
$topGenre = $wpdb->get_row($wpdb->prepare(
    "SELECT t.name, COUNT(*) as n
     FROM {$prefix}mv_reviews r
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
     INNER JOIN {$prefix}term_relationships tr ON tr.object_id = mv.post_id
     INNER JOIN {$prefix}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'mv_genre'
     INNER JOIN {$prefix}terms t ON t.term_id = tt.term_id
     WHERE r.user_id = %d AND r.status = 'published'
     GROUP BY t.term_id ORDER BY n DESC LIMIT 1", $profileUserId));

// Distribuição de notas (histograma 1-10)
$ratingDist = $wpdb->get_results($wpdb->prepare(
    "SELECT FLOOR(rating) AS score, COUNT(*) as n
     FROM {$prefix}mv_reviews WHERE user_id = %d AND status = 'published'
     GROUP BY score ORDER BY score ASC", $profileUserId)) ?: [];

// ── Reviews recentes ──────────────────────────────────────────────────────────

$recentReviews = $wpdb->get_results($wpdb->prepare(
    "SELECT r.id, r.rating, r.review_text, r.created_at, r.like_count,
            COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS mv_title,
            mv.slug AS mv_slug, mv.thumb_large, mv.thumb_original,
            (SELECT ap.post_title FROM {$prefix}mv_relationships ar
             INNER JOIN {$wpdb->posts} ap ON ap.ID = ar.entity_post_id
             WHERE ar.music_video_id = mv.id AND ar.entity_type IN ('artist','featured_artist')
             ORDER BY ar.sort_order ASC LIMIT 1) AS artist_name
     FROM {$prefix}mv_reviews r
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE r.user_id = %d AND r.status = 'published'
     ORDER BY r.created_at DESC LIMIT 12", $profileUserId)) ?: [];

// ── Listas públicas ───────────────────────────────────────────────────────────

$publicLists = $wpdb->get_results($wpdb->prepare(
    "SELECT p.id, p.slug, p.title, p.description, p.item_count, p.like_count,
            p.created_at, p.updated_at, p.user_id,
            u.display_name AS author_name, u.user_login AS author_slug,
            um.meta_value AS author_avatar_url
     FROM {$prefix}mv_playlists p
     INNER JOIN {$wpdb->users} u ON u.ID = p.user_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = p.user_id AND um.meta_key = 'vinspe_avatar_url'
     WHERE p.user_id = %d AND p.visibility = 'public'
     ORDER BY p.updated_at DESC LIMIT 12", $profileUserId)) ?: [];

// Cover thumbs para listas
$coverMap = [];
if (!empty($publicLists)) {
    $listIds = array_column($publicLists, 'id');
    $ph      = implode(',', array_fill(0, count($listIds), '%d'));
    $rows    = $wpdb->get_results($wpdb->prepare(
        "SELECT pi.playlist_id, mv.thumb_large, mv.thumb_original
         FROM {$prefix}mv_playlist_items pi
         INNER JOIN {$prefix}mv_music_videos mv ON mv.id = pi.music_video_id
         WHERE pi.playlist_id IN ({$ph}) ORDER BY pi.playlist_id, pi.position ASC", ...$listIds)) ?: [];
    foreach ($rows as $r) {
        $pid = (int) $r->playlist_id;
        if (!isset($coverMap[$pid])) $coverMap[$pid] = [];
        if (count($coverMap[$pid]) < 4) $coverMap[$pid][] = $r->thumb_large ?: $r->thumb_original ?: '';
    }
}

// ── Favoritos ─────────────────────────────────────────────────────────────────

$favorites = $wpdb->get_results($wpdb->prepare(
    "SELECT mv.id, COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS mv_title,
            mv.slug AS mv_slug, mv.thumb_large, mv.thumb_original, mv.avg_rating,
            (SELECT ap.post_title FROM {$prefix}mv_relationships ar
             INNER JOIN {$wpdb->posts} ap ON ap.ID = ar.entity_post_id
             WHERE ar.music_video_id = mv.id AND ar.entity_type IN ('artist','featured_artist')
             ORDER BY ar.sort_order ASC LIMIT 1) AS artist_name
     FROM {$prefix}mv_favorites f
     INNER JOIN {$prefix}mv_music_videos mv ON mv.id = f.music_video_id
     INNER JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     WHERE f.user_id = %d ORDER BY f.added_at DESC LIMIT 12", $profileUserId)) ?: [];

// ── Seguindo ──────────────────────────────────────────────────────────────────

$followingList = $wpdb->get_results($wpdb->prepare(
    "SELECT u.ID, u.display_name, u.user_login, um.meta_value AS avatar_url,
            (SELECT COUNT(*) FROM {$prefix}mv_reviews r2 WHERE r2.user_id = u.ID AND r2.status='published') AS review_count
     FROM {$prefix}mv_follows f
     INNER JOIN {$wpdb->users} u ON u.ID = f.followed_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'vinspe_avatar_url'
     WHERE f.follower_id = %d ORDER BY f.created_at DESC LIMIT 24", $profileUserId)) ?: [];

// ── Seguidores ────────────────────────────────────────────────────────────────

$followersSample = $wpdb->get_results($wpdb->prepare(
    "SELECT u.ID, u.display_name, u.user_login, um.meta_value AS avatar_url,
            (SELECT COUNT(*) FROM {$prefix}mv_reviews r2 WHERE r2.user_id = u.ID AND r2.status='published') AS review_count
     FROM {$prefix}mv_follows f
     INNER JOIN {$wpdb->users} u ON u.ID = f.follower_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'vinspe_avatar_url'
     WHERE f.followed_id = %d ORDER BY f.created_at DESC LIMIT 24", $profileUserId)) ?: [];

// ── Atividade recente ─────────────────────────────────────────────────────────

$activityItems = $wpdb->get_results($wpdb->prepare(
    "SELECT a.*, COALESCE(NULLIF(mv.title_pt_br,''), p.post_title) AS mv_title,
            mv.slug AS mv_slug, mv.thumb_large AS mv_thumb,
            pl.title AS playlist_title, pl.slug AS playlist_slug,
            tu.display_name AS target_name, tu.user_login AS target_slug
     FROM {$prefix}mv_activity a
     LEFT JOIN {$prefix}mv_music_videos mv ON mv.id = a.object_id AND a.object_type = 'music_video'
     LEFT JOIN {$wpdb->posts} p ON p.ID = mv.post_id
     LEFT JOIN {$prefix}mv_playlists pl ON pl.id = a.object_id AND a.object_type = 'playlist'
     LEFT JOIN {$wpdb->users} tu ON tu.ID = a.object_id AND a.object_type = 'user'
     WHERE a.actor_id = %d ORDER BY a.created_at DESC LIMIT 20", $profileUserId)) ?: [];

// ── Contribuições (só próprio perfil) ────────────────────────────────────────

$myContributions = [];
if ($isOwnProfile) {
    $myContributions = $wpdb->get_results($wpdb->prepare(
        "SELECT id, object_type, object_id, status, created_at, rejection_reason
         FROM {$prefix}mv_contributions WHERE user_id = %d ORDER BY created_at DESC LIMIT 20",
        $profileUserId)) ?: [];
}

// ── Recados do perfil ─────────────────────────────────────────────────────────

$profileComments = $wpdb->get_results($wpdb->prepare(
    "SELECT c.id, c.content, c.created_at,
            u.ID AS author_id, u.display_name AS author_name, u.user_login AS author_slug,
            um.meta_value AS author_avatar_url
     FROM {$prefix}mv_profile_comments c
     INNER JOIN {$wpdb->users} u ON u.ID = c.author_user_id
     LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'vinspe_avatar_url'
     WHERE c.profile_user_id = %d
     ORDER BY c.created_at DESC
     LIMIT 20",
    $profileUserId
)) ?: [];

$commentCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}mv_profile_comments WHERE profile_user_id = %d",
    $profileUserId
));

// ── pt-BR date helper ─────────────────────────────────────────────────────────

$ptbrAgo = static function (string $dt): string {
    if (!$dt) return '';
    $ts  = strtotime($dt);
    if (!$ts) return '';
    $ago = time() - $ts;
    $isEn = vinspe_lang() === 'en';
    if ($ago < 60)     return $isEn ? 'just now'               : 'agora mesmo';
    if ($ago < 3600)   return $isEn ? sprintf('%d min ago', intdiv($ago, 60))    : sprintf('há %d min', intdiv($ago, 60));
    if ($ago < 86400)  return $isEn ? sprintf('%dh ago', intdiv($ago, 3600))     : sprintf('há %dh', intdiv($ago, 3600));
    if ($ago < 604800) return $isEn ? sprintf('%d days ago', intdiv($ago, 86400)) : sprintf('há %d dias', intdiv($ago, 86400));
    $mPt = [1=>'jan',2=>'fev',3=>'mar',4=>'abr',5=>'mai',6=>'jun',7=>'jul',8=>'ago',9=>'set',10=>'out',11=>'nov',12=>'dez'];
    $mEn = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'];
    $mon = (int) gmdate('n', $ts);
    return $isEn ? gmdate('j', $ts) . ' ' . $mEn[$mon] : gmdate('j', $ts) . ' de ' . $mPt[$mon];
};

include get_template_directory() . '/templates/pages/user-profile.php';

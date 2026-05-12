<?php

declare(strict_types=1);

/**
 * Home vNext: editorial cinematic home.
 *
 * DEV_FALLBACK marca dados editoriais temporarios usados quando o controller
 * ainda nao entrega conteudo real suficiente para montar a home.
 */

$featuredVideos = $featuredVideos ?? [];
$topRatedVideos = $topRatedVideos ?? [];
$communityFeed = $communityFeed ?? [];
$popularLists = $popularLists ?? [];

$editorialStills = [
    'linear-gradient(120deg, rgba(188,31,46,.28), transparent 42%), radial-gradient(circle at 70% 28%, rgba(255,196,112,.42), transparent 18rem), linear-gradient(135deg, #23070c, #09090b 58%)',
    'linear-gradient(120deg, rgba(42,78,170,.34), transparent 45%), radial-gradient(circle at 62% 32%, rgba(255,255,255,.26), transparent 16rem), linear-gradient(135deg, #060a16, #09090b 62%)',
    'linear-gradient(120deg, rgba(22,138,85,.32), transparent 44%), radial-gradient(circle at 68% 22%, rgba(255,241,190,.28), transparent 15rem), linear-gradient(135deg, #061611, #09090b 62%)',
    'linear-gradient(120deg, rgba(212,107,31,.32), transparent 44%), radial-gradient(circle at 68% 24%, rgba(255,214,150,.32), transparent 16rem), linear-gradient(135deg, #1b1006, #09090b 62%)',
    'linear-gradient(120deg, rgba(135,55,198,.34), transparent 44%), radial-gradient(circle at 70% 26%, rgba(245,176,255,.24), transparent 16rem), linear-gradient(135deg, #160618, #09090b 62%)',
    'linear-gradient(120deg, rgba(20,160,168,.34), transparent 44%), radial-gradient(circle at 72% 28%, rgba(170,245,255,.26), transparent 16rem), linear-gradient(135deg, #061518, #09090b 62%)',
];

function vinspe_home_fetch_videos(string $mode, int $limit): array
{
    global $wpdb;

    $prefix = $wpdb->prefix;
    $orderBy = $mode === 'ranking'
        ? 'mv.avg_rating DESC, mv.rating_count DESC, mv.created_at DESC'
        : 'CASE WHEN mv.rating_count > 0 THEN 0 ELSE 1 END ASC, mv.updated_at DESC, mv.created_at DESC';

    $sql = $wpdb->prepare(
        "SELECT
            mv.*,
            COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS title,
            (
                SELECT ap.post_title
                FROM {$prefix}mv_relationships ar
                INNER JOIN {$prefix}posts ap ON ap.ID = ar.entity_post_id
                WHERE ar.music_video_id = mv.id
                  AND ar.entity_type IN ('artist', 'featured_artist')
                ORDER BY ar.sort_order ASC, ar.id ASC
                LIMIT 1
            ) AS artist_name,
            (
                SELECT ve.provider
                FROM {$prefix}mv_video_embeds ve
                WHERE ve.music_video_id = mv.id
                  AND ve.status = 'active'
                ORDER BY ve.is_primary DESC, ve.id ASC
                LIMIT 1
            ) AS embed_provider,
            (
                SELECT ve.external_id
                FROM {$prefix}mv_video_embeds ve
                WHERE ve.music_video_id = mv.id
                  AND ve.status = 'active'
                ORDER BY ve.is_primary DESC, ve.id ASC
                LIMIT 1
            ) AS embed_external_id
         FROM {$prefix}mv_music_videos mv
         INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
         WHERE mv.status = 'published'
           AND p.post_status = 'publish'
         ORDER BY {$orderBy}
         LIMIT %d",
        $limit,
    );

    return $wpdb->get_results($sql) ?: [];
}

function vinspe_home_fetch_activity(int $limit): array
{
    global $wpdb;

    $prefix = $wpdb->prefix;

    $reviews = $wpdb->get_results($wpdb->prepare(
        "SELECT
            u.ID AS actor_id,
            u.display_name AS actor_name,
            CONCAT('/perfil/', u.user_login) AS actor_path,
            avatar.meta_value AS actor_avatar_url,
            'review' AS action_type,
            'avaliou' AS action_label,
            COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title) AS object_title,
            CONCAT('/videoclipe/', mv.slug) AS object_path,
            r.rating,
            r.created_at
         FROM {$prefix}mv_reviews r
         INNER JOIN {$prefix}users u ON u.ID = r.user_id
         LEFT JOIN {$prefix}usermeta avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
         INNER JOIN {$prefix}mv_music_videos mv ON mv.id = r.music_video_id
         INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
         WHERE r.status = 'published'
         ORDER BY r.created_at DESC
         LIMIT %d",
        $limit,
    )) ?: [];

    $lists = $wpdb->get_results($wpdb->prepare(
        "SELECT
            u.ID AS actor_id,
            u.display_name AS actor_name,
            CONCAT('/perfil/', u.user_login) AS actor_path,
            avatar.meta_value AS actor_avatar_url,
            'list' AS action_type,
            'criou a lista' AS action_label,
            l.title AS object_title,
            CONCAT('/listas/', l.id) AS object_path,
            NULL AS rating,
            l.created_at
         FROM {$prefix}mv_lists l
         INNER JOIN {$prefix}users u ON u.ID = l.user_id
         LEFT JOIN {$prefix}usermeta avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
         WHERE l.visibility = 'public'
         ORDER BY l.created_at DESC
         LIMIT %d",
        max(1, (int) floor($limit / 2)),
    )) ?: [];

    $items = array_merge($reviews, $lists);
    usort($items, static fn(object $a, object $b): int => strcmp((string) $b->created_at, (string) $a->created_at));

    foreach ($items as $item) {
        $item->actor_url = home_url((string) $item->actor_path);
        $item->object_url = home_url((string) $item->object_path);
    }

    return array_slice($items, 0, $limit);
}

function vinspe_home_fetch_lists(int $limit): array
{
    global $wpdb;

    $prefix = $wpdb->prefix;
    $lists = $wpdb->get_results($wpdb->prepare(
        "SELECT
            l.*,
            u.ID AS creator_id,
            u.display_name AS creator_name,
            avatar.meta_value AS creator_avatar_url
         FROM {$prefix}mv_lists l
         INNER JOIN {$prefix}users u ON u.ID = l.user_id
         LEFT JOIN {$prefix}usermeta avatar ON avatar.user_id = u.ID AND avatar.meta_key = 'vinspe_avatar_url'
         WHERE l.visibility = 'public'
         ORDER BY l.item_count DESC, l.created_at DESC
         LIMIT %d",
        $limit,
    )) ?: [];

    foreach ($lists as $list) {
        $thumbRows = $wpdb->get_col($wpdb->prepare(
            "SELECT COALESCE(NULLIF(mv.thumb_large, ''), mv.thumb_original)
             FROM {$prefix}mv_list_items li
             INNER JOIN {$prefix}mv_music_videos mv ON mv.id = li.music_video_id
             WHERE li.list_id = %d
             ORDER BY li.position ASC
             LIMIT 4",
            (int) $list->id,
        ));
        $sampleRows = $wpdb->get_col($wpdb->prepare(
            "SELECT COALESCE(NULLIF(mv.title_pt_br, ''), p.post_title)
             FROM {$prefix}mv_list_items li
             INNER JOIN {$prefix}mv_music_videos mv ON mv.id = li.music_video_id
             INNER JOIN {$prefix}posts p ON p.ID = mv.post_id
             WHERE li.list_id = %d
             ORDER BY li.position ASC
             LIMIT 3",
            (int) $list->id,
        ));

        $list->cover_thumbs = array_values(array_filter(array_map('strval', $thumbRows ?: [])));
        $list->sample_titles = array_values(array_filter(array_map('strval', $sampleRows ?: [])));
    }

    return $lists;
}

if (empty($featuredVideos)) {
    $featuredVideos = vinspe_home_fetch_videos('featured', 6);
}

if (empty($topRatedVideos)) {
    $topRatedVideos = vinspe_home_fetch_videos('ranking', 10);
}

if (empty($communityFeed)) {
    $communityFeed = vinspe_home_fetch_activity(5);
}

if (empty($popularLists)) {
    $popularLists = vinspe_home_fetch_lists(4);
}

if (empty($featuredVideos)) {
    $featuredVideos = [
        (object) ['id' => 9001, 'slug' => 'bad-romance-lady-gaga', 'title' => 'Bad Romance', 'artist_name' => 'Lady Gaga', 'release_year' => 2009, 'avg_rating' => 9.2, 'rating_count' => 847, 'thumb_large' => '', '_gradient' => $editorialStills[0], '_badge' => 'Em alta'],
        (object) ['id' => 9002, 'slug' => 'thriller-michael-jackson', 'title' => 'Thriller', 'artist_name' => 'Michael Jackson', 'release_year' => 1983, 'avg_rating' => 9.7, 'rating_count' => 1243, 'thumb_large' => '', '_gradient' => $editorialStills[1], '_badge' => 'Favorito'],
        (object) ['id' => 9003, 'slug' => 'formation-beyonce', 'title' => 'Formation', 'artist_name' => 'Beyoncé', 'release_year' => 2016, 'avg_rating' => 9.4, 'rating_count' => 632, 'thumb_large' => '', '_gradient' => $editorialStills[2], '_badge' => 'Novo review'],
        (object) ['id' => 9004, 'slug' => 'humble-kendrick-lamar', 'title' => 'HUMBLE.', 'artist_name' => 'Kendrick Lamar', 'release_year' => 2017, 'avg_rating' => 9.1, 'rating_count' => 589, 'thumb_large' => '', '_gradient' => $editorialStills[3], '_badge' => 'Subindo'],
        (object) ['id' => 9005, 'slug' => 'take-on-me-aha', 'title' => 'Take On Me', 'artist_name' => 'a-ha', 'release_year' => 1985, 'avg_rating' => 9.5, 'rating_count' => 921, 'thumb_large' => '', '_gradient' => $editorialStills[4], '_badge' => 'Clássico'],
        (object) ['id' => 9006, 'slug' => 'sledgehammer-peter-gabriel', 'title' => 'Sledgehammer', 'artist_name' => 'Peter Gabriel', 'release_year' => 1986, 'avg_rating' => 9.3, 'rating_count' => 478, 'thumb_large' => '', '_gradient' => $editorialStills[5], '_badge' => 'Cult'],
    ];
}

if (empty($topRatedVideos) || count($topRatedVideos) < 10) {
    $dbVideos = $topRatedVideos;
    $fallbackAll = [
        (object) ['id' => 9007, 'slug' => 'this-is-america-childish-gambino', 'title' => 'This Is America', 'artist_name' => 'Childish Gambino', 'release_year' => 2018, 'avg_rating' => 9.6, 'rating_count' => 1102, 'thumb_large' => 'https://i.ytimg.com/vi/VYOjWnS4cMY/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/VYOjWnS4cMY/hqdefault.jpg', '_gradient' => $editorialStills[0]],
        (object) ['id' => 9003, 'slug' => 'formation-beyonce', 'title' => 'Formation', 'artist_name' => 'Beyoncé', 'release_year' => 2016, 'avg_rating' => 9.3, 'rating_count' => 632, 'thumb_large' => 'https://i.ytimg.com/vi/WDZJPJV__bQ/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/WDZJPJV__bQ/hqdefault.jpg', '_gradient' => $editorialStills[2]],
        (object) ['id' => 9001, 'slug' => 'bad-romance-lady-gaga', 'title' => 'Bad Romance', 'artist_name' => 'Lady Gaga', 'release_year' => 2009, 'avg_rating' => 9.1, 'rating_count' => 847, 'thumb_large' => 'https://i.ytimg.com/vi/qrO4YZeyl0I/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/qrO4YZeyl0I/hqdefault.jpg', '_gradient' => $editorialStills[0]],
        (object) ['id' => 9004, 'slug' => 'humble-kendrick-lamar', 'title' => 'HUMBLE.', 'artist_name' => 'Kendrick Lamar', 'release_year' => 2017, 'avg_rating' => 9.0, 'rating_count' => 589, 'thumb_large' => 'https://i.ytimg.com/vi/tvTRZJ-4EyI/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/tvTRZJ-4EyI/hqdefault.jpg', '_gradient' => $editorialStills[3]],
        (object) ['id' => 9005, 'slug' => 'take-on-me-aha', 'title' => 'Take On Me', 'artist_name' => 'a-ha', 'release_year' => 1985, 'avg_rating' => 8.8, 'rating_count' => 921, 'thumb_large' => 'https://i.ytimg.com/vi/djV11Xbc914/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/djV11Xbc914/hqdefault.jpg', '_gradient' => $editorialStills[4]],
        (object) ['id' => 9006, 'slug' => 'envolver-anitta', 'title' => 'Envolver', 'artist_name' => 'Anitta', 'release_year' => 2021, 'avg_rating' => 8.1, 'rating_count' => 412, 'thumb_large' => 'https://i.ytimg.com/vi/Yl7s4RKQKAM/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/Yl7s4RKQKAM/hqdefault.jpg', '_gradient' => $editorialStills[3]],
        (object) ['id' => 9002, 'slug' => 'thriller-michael-jackson', 'title' => 'Thriller', 'artist_name' => 'Michael Jackson', 'release_year' => 1983, 'avg_rating' => 9.7, 'rating_count' => 1243, 'thumb_large' => 'https://i.ytimg.com/vi/sOnqjkJTMaA/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/sOnqjkJTMaA/hqdefault.jpg', '_gradient' => $editorialStills[1]],
        (object) ['id' => 9008, 'slug' => 'single-ladies-beyonce', 'title' => 'Single Ladies', 'artist_name' => 'Beyoncé', 'release_year' => 2008, 'avg_rating' => 8.9, 'rating_count' => 734, 'thumb_large' => 'https://i.ytimg.com/vi/4m1EFMoRFvY/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/4m1EFMoRFvY/hqdefault.jpg', '_gradient' => $editorialStills[2]],
        (object) ['id' => 9009, 'slug' => 'toxic-britney-spears', 'title' => 'Toxic', 'artist_name' => 'Britney Spears', 'release_year' => 2004, 'avg_rating' => 8.5, 'rating_count' => 668, 'thumb_large' => 'https://i.ytimg.com/vi/LOZuxwVk7TU/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/LOZuxwVk7TU/hqdefault.jpg', '_gradient' => $editorialStills[5]],
        (object) ['id' => 9010, 'slug' => 'sledgehammer-peter-gabriel', 'title' => 'Sledgehammer', 'artist_name' => 'Peter Gabriel', 'release_year' => 1986, 'avg_rating' => 9.3, 'rating_count' => 478, 'thumb_large' => 'https://i.ytimg.com/vi/OJWJE0x7T4s/hqdefault.jpg', 'thumb_original' => 'https://i.ytimg.com/vi/OJWJE0x7T4s/hqdefault.jpg', '_gradient' => $editorialStills[5]],
    ];
    // Pega IDs já presentes no DB para não duplicar
    $dbIds = array_map(static fn($v) => (int) $v->id, $dbVideos);
    $extras = array_filter($fallbackAll, static fn($v) => !in_array((int) $v->id, $dbIds, true));
    $merged = array_slice(array_merge($dbVideos, array_values($extras)), 0, 10);
    // Garante que todos os itens tenham _gradient (itens do DB podem não ter)
    foreach ($merged as $i => $mv) {
        if (empty($mv->_gradient)) {
            $mv->_gradient = $editorialStills[$i % count($editorialStills)];
        }
    }
    $topRatedVideos = $merged;
}

if (empty($communityFeed)) {
    $communityFeed = [
        (object) ['actor_id' => 0, 'actor_name' => 'Maria Silva', 'actor_url' => '#', 'actor_avatar_url' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=160&h=160&q=80', 'action_type' => 'review', 'action_label' => 'avaliou', 'object_title' => 'Bad Romance', 'object_url' => home_url('/videoclipe/bad-romance-lady-gaga'), 'rating' => 9.4, 'created_at' => gmdate('Y-m-d H:i:s', time() - 1800)],
        (object) ['actor_id' => 0, 'actor_name' => 'João Pereira', 'actor_url' => '#', 'actor_avatar_url' => 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=160&h=160&q=80', 'action_type' => 'list', 'action_label' => 'criou a lista', 'object_title' => 'Melhores coreografias dos anos 2000', 'object_url' => home_url('/listas'), 'rating' => null, 'created_at' => gmdate('Y-m-d H:i:s', time() - 7200)],
        (object) ['actor_id' => 0, 'actor_name' => 'Ana Lima', 'actor_url' => '#', 'actor_avatar_url' => 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=160&h=160&q=80', 'action_type' => 'favorite', 'action_label' => 'favoritou', 'object_title' => 'Thriller', 'object_url' => home_url('/videoclipe/thriller-michael-jackson'), 'rating' => null, 'created_at' => gmdate('Y-m-d H:i:s', time() - 14400)],
        (object) ['actor_id' => 0, 'actor_name' => 'Carlos Mendes', 'actor_url' => '#', 'actor_avatar_url' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?auto=format&fit=crop&w=160&h=160&q=80', 'action_type' => 'review', 'action_label' => 'avaliou', 'object_title' => 'This Is America', 'object_url' => home_url('/videoclipe/this-is-america-childish-gambino'), 'rating' => 9.6, 'created_at' => gmdate('Y-m-d H:i:s', time() - 28800)],
        (object) ['actor_id' => 0, 'actor_name' => 'Fernanda Costa', 'actor_url' => '#', 'actor_avatar_url' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?auto=format&fit=crop&w=160&h=160&q=80', 'action_type' => 'list', 'action_label' => 'criou a lista', 'object_title' => 'Direção impecável', 'object_url' => home_url('/listas'), 'rating' => null, 'created_at' => gmdate('Y-m-d H:i:s', time() - 43200)],
    ];
}

if (empty($popularLists)) {
    $popularLists = [
        (object) ['id' => 8001, 'title' => 'Melhores coreografias dos anos 2000', 'description' => 'Os videoclipes que definiram a dança como linguagem visual.', 'item_count' => 24, 'creator_name' => 'Maria Silva', 'creator_avatar_url' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=160&h=160&q=80', 'cover_thumbs' => []],
        (object) ['id' => 8002, 'title' => 'Clipes indicados ao VMA', 'description' => 'Curadoria com clipes que disputaram os principais prêmios do formato.', 'item_count' => 67, 'creator_name' => 'João Pereira', 'creator_avatar_url' => 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=160&h=160&q=80', 'cover_thumbs' => []],
        (object) ['id' => 8003, 'title' => 'Direção impecável', 'description' => 'Quando o diretor transforma poucos minutos em cinema pop.', 'item_count' => 31, 'creator_name' => 'Ana Lima', 'creator_avatar_url' => 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=160&h=160&q=80', 'cover_thumbs' => []],
        (object) ['id' => 8004, 'title' => 'Videoclipes que parecem curta-metragem', 'description' => 'Narrativa, atmosfera e personagens em menos de seis minutos.', 'item_count' => 18, 'creator_name' => 'Pedro Moura', 'creator_avatar_url' => 'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?auto=format&fit=crop&w=160&h=160&q=80', 'cover_thumbs' => []],
    ];
}

$heroVideo = $featuredVideos[0] ?? null;
$heroReviewItem = null;
foreach ($communityFeed as $feedCandidate) {
    if (($feedCandidate->action_type ?? '') === 'review') {
        $heroReviewItem = $feedCandidate;
        break;
    }
}

$heroReviewerName = (string) ($heroReviewItem->actor_name ?? 'Maria Silva');
$heroReviewerAvatar = (string) ($heroReviewItem->actor_avatar_url ?? 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=160&h=160&q=80');
$highlightReviewVideo = (string) ($heroReviewItem->object_title ?? $heroVideo->title ?? 'Bad Romance');
$highlightReviewRating = isset($heroReviewItem->rating) ? (float) $heroReviewItem->rating : 9.4;
$heroStill = (string) ($heroVideo->_gradient ?? $editorialStills[0]);
$heroPoster = (string) ($heroVideo->thumb_large ?? $heroVideo->thumb_original ?? '');
$heroEmbedProvider = (string) ($heroVideo->embed_provider ?? '');
$heroEmbedExternalId = (string) ($heroVideo->embed_external_id ?? '');
$heroEmbedUrl = '';
if ($heroEmbedProvider === 'youtube' && $heroEmbedExternalId !== '') {
    $heroEmbedUrl = 'https://www.youtube-nocookie.com/embed/' . rawurlencode($heroEmbedExternalId) . '?autoplay=1&controls=0&rel=0&modestbranding=1&playsinline=1&iv_load_policy=3';
} elseif ($heroEmbedProvider === 'vimeo' && $heroEmbedExternalId !== '') {
    $heroEmbedUrl = 'https://player.vimeo.com/video/' . rawurlencode($heroEmbedExternalId) . '?autoplay=1&title=0&byline=0&portrait=0';
}
$heroPlayerStyle = $heroPoster !== ''
    ? 'background-image: linear-gradient(90deg, rgba(0, 0, 0, 0.28), rgba(0, 0, 0, 0.08) 46%, rgba(0, 0, 0, 0.4)), linear-gradient(180deg, rgba(0, 0, 0, 0.08), rgba(0, 0, 0, 0.82)), url(' . esc_url($heroPoster) . '), ' . $heroStill . ';'
    : 'background: ' . $heroStill . ';';

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main home-studio" tabindex="-1">
    <section class="studio-hero" aria-labelledby="home-hero-title">
        <div class="studio-hero__editorial">
            <div class="studio-hero__copy">
                <p class="studio-hero__kicker"><?php esc_html_e('Vinspe Review Studio', 'vinspe'); ?></p>
                <h1 id="home-hero-title"><?php esc_html_e('Videoclipes avaliados como cinema em miniatura.', 'vinspe'); ?></h1>
                <p><?php esc_html_e('Descubra, avalie e organize clipes por direção, fotografia, edição, música e impacto cultural.', 'vinspe'); ?></p>
                <div class="studio-hero__actions">
                    <a class="btn btn--primary btn--lg" href="<?php echo esc_url(home_url('/videoclipes')); ?>" data-spa-link><?php esc_html_e('Explorar videoclipes', 'vinspe'); ?></a>
                    <a class="btn btn--hero-outline btn--lg" href="<?php echo esc_url(home_url('/rankings')); ?>" data-spa-link><?php esc_html_e('Ver rankings', 'vinspe'); ?></a>
                    <a class="studio-hero__text-link" href="<?php echo esc_url(home_url('/contribuir')); ?>" data-spa-link><?php esc_html_e('Contribuir com um videoclipe', 'vinspe'); ?></a>
                </div>
                <div class="studio-hero__chips studio-hero__scores" aria-label="<?php esc_attr_e('Subnotas do clipe em destaque', 'vinspe'); ?>">
                    <span><small>Direção</small><b>9.1</b></span>
                    <span><small>Fotografia</small><b>8.8</b></span>
                    <span><small>Edição</small><b>8.9</b></span>
                    <span><small>Impacto</small><b>9.4</b></span>
                </div>
            </div>

            <div class="studio-hero__stage">
                <div
                    class="review-studio-player <?php echo $heroEmbedUrl !== '' ? 'review-studio-player--facade' : ''; ?>"
                    style="<?php echo esc_attr($heroPlayerStyle); ?>"
                    <?php if ($heroEmbedUrl !== '') : ?>
                        data-hero-player
                        data-embed-src="<?php echo esc_url($heroEmbedUrl); ?>"
                        data-embed-title="<?php echo esc_attr(sprintf(__('Videoclipe em destaque: %s', 'vinspe'), (string) ($heroVideo->title ?? $heroVideo->title_pt_br ?? ''))); ?>"
                    <?php endif; ?>
                >
                    <div class="review-studio-player__scan"></div>
                    <button
                        class="review-studio-player__play"
                        type="button"
                        data-hero-play
                        <?php disabled($heroEmbedUrl === ''); ?>
                        aria-label="<?php esc_attr_e('Reproduzir videoclipe em destaque', 'vinspe'); ?>"
                    >
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"></path></svg>
                    </button>
                    <div class="review-studio-player__meta">
                        <span><?php echo esc_html((string) ($heroVideo->artist_name ?? 'Lady Gaga')); ?></span>
                        <strong><?php echo esc_html((string) ($heroVideo->title ?? 'Bad Romance')); ?></strong>
                        <span><?php echo esc_html((string) ($heroVideo->release_year ?? '2009')); ?> / <?php echo esc_html(number_format((float) ($heroVideo->avg_rating ?? 9.2), 1)); ?> média</span>
                    </div>
                    <div class="review-studio-timeline" aria-hidden="true">
                        <span class="review-studio-timeline__time">01:42</span>
                        <span class="review-studio-timeline__bar"><i></i><b style="left:22%;"></b><b style="left:48%;"></b><b style="left:74%;"></b></span>
                        <span class="review-studio-timeline__time">04:28</span>
                    </div>
                </div>

                <div class="studio-hero__float studio-hero__float--review" aria-hidden="true">
                    <span class="studio-hero__float-avatar">
                        <img src="<?php echo esc_url($heroReviewerAvatar); ?>" alt="" loading="lazy" decoding="async">
                    </span>
                    <div><b><?php echo esc_html($heroReviewerName); ?> avaliou Envolver</b><small><?php esc_html_e('Direção de arte impecável.', 'vinspe'); ?></small></div>
                    <em><?php echo esc_html(number_format($highlightReviewRating, 1)); ?></em>
                </div>
                <div class="studio-hero__float studio-hero__float--rank" aria-hidden="true">
                    <small>Ranking</small>
                    <b>Envolver #1</b>
                    <em>9.7 / 1243 reviews</em>
                </div>
                <div class="studio-hero__float studio-hero__float--list" aria-hidden="true">
                    <small>Lista em alta</small>
                    <b>Direção impecável</b>
                    <em>31 videoclipes</em>
                </div>
            </div>
        </div>
    </section>

    <section class="home-section home-section--studio" aria-labelledby="featured-heading">
        <div class="container">
            <div class="section__header"><div><p class="section__eyebrow"><?php esc_html_e('Em destaque', 'vinspe'); ?></p><h2 id="featured-heading" class="section__title"><?php esc_html_e('Agora em revisão', 'vinspe'); ?></h2></div><a class="btn btn--outline btn--sm" href="<?php echo esc_url(home_url('/videoclipes')); ?>" data-spa-link><?php esc_html_e('Ver todos', 'vinspe'); ?></a></div>
            <div class="grid grid--videos"><?php foreach ($featuredVideos as $mv) : ?><?php include get_template_directory() . '/templates/partials/video-card.php'; ?><?php endforeach; ?></div>
        </div>
    </section>

    <section class="home-section community-pulse" aria-labelledby="community-pulse-heading">
        <div class="container">
            <div class="section__header">
                <div>
                    <p class="section__eyebrow"><?php esc_html_e('Comunidade viva', 'vinspe'); ?></p>
                    <h2 id="community-pulse-heading" class="section__title"><?php esc_html_e('Pulso da comunidade', 'vinspe'); ?></h2>
                </div>
                <a class="btn btn--outline btn--sm" href="<?php echo esc_url(home_url('/feed')); ?>" data-spa-link><?php esc_html_e('Ver feed', 'vinspe'); ?></a>
            </div>

            <div class="community-pulse__module">
                <div class="community-pulse__left">
                    <div class="community-pulse__module-head">
                        <p class="community-pulse__label"><?php esc_html_e('Ranking em movimento', 'vinspe'); ?></p>
                        <span><?php esc_html_e('Tração da semana', 'vinspe'); ?></span>
                    </div>
                    <ol class="ranking-list ranking-list--compact">
                        <?php foreach (array_slice($topRatedVideos, 0, 10) as $rankPos => $rankMv) : ?>
                            <?php
                            $rankUrl = !empty($rankMv->slug) ? home_url('/videoclipe/' . (string) $rankMv->slug) : '#';
                            $rankThumb = (string) ($rankMv->thumb_large ?? $rankMv->thumb_original ?? '');
                            $trendLabels = ['Novo pico', 'Subindo', 'Favorito', 'Estável', 'Cult', 'Novo review', 'Reentrada', 'Em debate', 'Clássico', 'Descoberta'];
                            $trendLabel = $trendLabels[$rankPos] ?? 'Estável';
                            ?>
                            <li class="ranking-item">
                                <span class="ranking-item__pos"><?php echo esc_html((string) ($rankPos + 1)); ?></span>
                                <a class="ranking-item__thumb" href="<?php echo esc_url($rankUrl); ?>" data-spa-link style="<?php
                                    if ($rankThumb !== '') {
                                        echo 'background-image: url(' . esc_url($rankThumb) . '); background-size: cover; background-position: center;';
                                    } else {
                                        $grad = (string) ($rankMv->_gradient ?? $editorialStills[$rankPos % count($editorialStills)]);
                                        echo 'background: ' . esc_attr($grad) . ';';
                                    }
                                ?>">
                                    <?php if ($rankThumb !== '') : ?>
                                        <img src="<?php echo esc_url($rankThumb); ?>" alt="" loading="lazy" decoding="async" width="112" height="64">
                                    <?php else : ?>
                                        <span class="ranking-thumb-placeholder__scan" aria-hidden="true"></span>
                                    <?php endif; ?>
                                    <?php /* Botão de play em todos os itens */ ?>
                                    <span class="ranking-thumb-play" aria-hidden="true">
                                        <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                                    </span>
                                </a>
                                <div class="ranking-item__info">
                                    <a class="ranking-item__title" href="<?php echo esc_url($rankUrl); ?>" data-spa-link><?php echo esc_html((string) ($rankMv->title ?? '')); ?></a>
                                    <span class="ranking-item__artist"><?php echo esc_html((string) ($rankMv->artist_name ?? '')); ?> / <?php echo esc_html((string) ($rankMv->release_year ?? '')); ?></span>
                                </div>
                                <div class="ranking-item__score">
                                    <span class="ranking-item__score-value"><?php echo esc_html(number_format((float) ($rankMv->avg_rating ?? 0), 1)); ?></span>
                                    <span class="ranking-item__score-count"><?php echo esc_html($trendLabel); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <div class="community-pulse__right">
                    <section class="community-pulse__submodule" aria-label="<?php esc_attr_e('Atividade recente', 'vinspe'); ?>">
                        <div class="community-pulse__module-head">
                            <p class="community-pulse__label"><?php esc_html_e('Atividade recente', 'vinspe'); ?></p>
                            <span class="community-pulse__live-badge">
                                <span class="community-pulse__live-dot" aria-hidden="true"></span>
                                <?php esc_html_e('Ao vivo', 'vinspe'); ?>
                            </span>
                        </div>
                        <div
                            class="feed-list feed-list--compact feed-list--live"
                            data-live-feed
                            aria-live="polite"
                            aria-atomic="false"
                            aria-label="<?php esc_attr_e('Atividade recente da comunidade', 'vinspe'); ?>"
                        >
                            <?php foreach ($communityFeed as $item) : ?>
                                <?php include get_template_directory() . '/templates/partials/feed-item.php'; ?>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="community-pulse__submodule community-pulse__submodule--review" aria-label="<?php esc_attr_e('Review em destaque', 'vinspe'); ?>">
                        <div class="community-pulse__review-header">
                            <p class="community-pulse__label"><?php esc_html_e('Review em destaque', 'vinspe'); ?></p>
                            <span class="community-pulse__review-badge"><?php esc_html_e('Escolha da comunidade', 'vinspe'); ?></span>
                        </div>
                        <div class="community-pulse__review-card">
                            <div class="community-pulse__review-quote-wrap">
                                <span class="community-pulse__review-quote-mark" aria-hidden="true">"</span>
                                <blockquote class="community-pulse__review-quote"><?php esc_html_e('Direção de arte impecável. Cada corte parece pensado para virar memória pop.', 'vinspe'); ?></blockquote>
                            </div>
                            <div class="community-pulse__review-footer">
                                <div class="community-pulse__review-author">
                                    <span class="community-pulse__review-avatar">
                                        <img src="<?php echo esc_url($heroReviewerAvatar); ?>" alt="<?php echo esc_attr($heroReviewerName); ?>" loading="lazy" decoding="async" width="40" height="40">
                                    </span>
                                    <div class="community-pulse__review-author-info">
                                        <strong><?php echo esc_html($heroReviewerName); ?></strong>
                                        <span><?php esc_html_e('sobre', 'vinspe'); ?> <em><?php echo esc_html($highlightReviewVideo); ?></em></span>
                                    </div>
                                    <span class="community-pulse__review-score"><?php echo esc_html(number_format($highlightReviewRating, 1)); ?></span>
                                </div>
                                <a class="community-pulse__link" href="<?php echo esc_url(home_url('/videoclipe/bad-romance-lady-gaga')); ?>" data-spa-link><?php esc_html_e('Ler review completo', 'vinspe'); ?></a>
                            </div>
                        </div>
                    </section>
            </div>
        </div>
    </section>

    <section class="home-section home-section--studio" aria-labelledby="lists-heading">
        <div class="container">
            <div class="section__header"><div><p class="section__eyebrow"><?php esc_html_e('Curadoria da comunidade', 'vinspe'); ?></p><h2 id="lists-heading" class="section__title"><?php esc_html_e('Listas populares', 'vinspe'); ?></h2></div><a class="btn btn--outline btn--sm" href="<?php echo esc_url(home_url('/listas')); ?>" data-spa-link><?php esc_html_e('Ver todas as listas', 'vinspe'); ?></a></div>
            <div class="grid grid--lists"><?php foreach ($popularLists as $list) : ?><?php include get_template_directory() . '/templates/partials/list-card.php'; ?><?php endforeach; ?></div>
        </div>
    </section>

    <section class="home-contribute" aria-labelledby="contribute-heading">
        <div class="container home-contribute__inner">
            <div class="home-contribute__content"><p class="section__eyebrow home-contribute__eyebrow"><?php esc_html_e('Faça parte', 'vinspe'); ?></p><h2 id="contribute-heading" class="home-contribute__title"><?php esc_html_e('Construa o catálogo que leva videoclipes a sério.', 'vinspe'); ?></h2><p class="home-contribute__text"><?php esc_html_e('Crie páginas, sugira correções, avalie clipes e organize suas listas favoritas.', 'vinspe'); ?></p><div class="home-contribute__actions"><a class="btn btn--primary btn--lg" href="<?php echo esc_url(wp_registration_url()); ?>"><?php esc_html_e('Criar conta', 'vinspe'); ?></a><a class="btn btn--hero-outline btn--lg" href="<?php echo esc_url(home_url('/contribuir')); ?>" data-spa-link><?php esc_html_e('Contribuir com um videoclipe', 'vinspe'); ?></a></div></div>
            <div class="home-contribute__visual" aria-hidden="true"><span class="home-contribute__mini-card"><small>Criar review</small><b>Avalie direção, edição e impacto</b><em>leva 2 min</em></span><span class="home-contribute__mini-card"><small>Sugerir videoclipe</small><b>Adicione um clássico ausente</b><em>catálogo aberto</em></span><span class="home-contribute__mini-card"><small>Criar lista</small><b>Monte sua curadoria visual</b><em>31 videoclipes</em></span><span class="home-contribute__mini-card"><small>Corrigir ficha técnica</small><b>Ajude a refinar os créditos</b><em>comunidade</em></span></div>
        </div>
    </section>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();

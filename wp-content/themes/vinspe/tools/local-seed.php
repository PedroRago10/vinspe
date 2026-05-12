<?php

/**
 * Seed a realistic local dataset for the Vinspe WordPress Docker environment.
 *
 * Usage:
 * docker compose run --rm wpcli wp eval-file /var/www/html/wp-content/themes/vinspe/tools/local-seed.php --allow-root
 */

use Vinspe\Support\SchemaInstaller;

if (!defined('ABSPATH')) {
    fwrite(STDERR, "This script must run inside WordPress.\n");
    exit(1);
}

global $wpdb;

if (class_exists(SchemaInstaller::class)) {
    SchemaInstaller::install();
}

$prefix = $wpdb->prefix;
$now    = current_time('mysql');

function vinspe_seed_fail(string $message): void
{
    fwrite(STDERR, "[vinspe-seed] {$message}\n");
    exit(1);
}

function vinspe_seed_user(string $login, string $email, string $displayName, string $role, string $avatarUrl = ''): int
{
    $userId = username_exists($login);

    if (!$userId) {
        $userId = wp_insert_user([
            'user_login'   => $login,
            'user_pass'    => 'VinspeLocal2026!',
            'user_email'   => $email,
            'display_name' => $displayName,
            'role'         => $role,
        ]);
    } else {
        $userId = wp_update_user([
            'ID'           => (int) $userId,
            'user_email'   => $email,
            'display_name' => $displayName,
            'role'         => $role,
        ]);
    }

    if (is_wp_error($userId)) {
        vinspe_seed_fail($userId->get_error_message());
    }

    update_user_meta((int) $userId, 'description', "Vinspe local seed profile for {$displayName}.");
    update_user_meta((int) $userId, 'vinspe_theme', $login === 'vinspe_curator' ? 'dark' : 'light');
    if ($avatarUrl !== '') {
        update_user_meta((int) $userId, 'vinspe_avatar_url', $avatarUrl);
    }

    return (int) $userId;
}

function vinspe_seed_post(string $postType, string $title, string $slug, string $content = ''): int
{
    $existing = get_page_by_path($slug, OBJECT, $postType);

    $payload = [
        'post_type'    => $postType,
        'post_status'  => 'publish',
        'post_title'   => $title,
        'post_name'    => $slug,
        'post_content' => $content,
    ];

    if ($existing instanceof WP_Post) {
        $payload['ID'] = $existing->ID;
        $postId = wp_update_post($payload, true);
    } else {
        $postId = wp_insert_post($payload, true);
    }

    if (is_wp_error($postId)) {
        vinspe_seed_fail($postId->get_error_message());
    }

    return (int) $postId;
}

function vinspe_seed_term(string $taxonomy, string $name, string $slug): int
{
    $existing = term_exists($slug, $taxonomy);

    if (is_array($existing) && isset($existing['term_id'])) {
        wp_update_term((int) $existing['term_id'], $taxonomy, ['name' => $name, 'slug' => $slug]);

        return (int) $existing['term_id'];
    }

    $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);

    if (is_wp_error($created)) {
        vinspe_seed_fail($created->get_error_message());
    }

    return (int) $created['term_id'];
}

function vinspe_seed_music_video(array $data): array
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $postId = vinspe_seed_post(
        'music_video',
        $data['title_pt_br'],
        $data['slug'],
        $data['description_pt_br'],
    );

    wp_set_object_terms($postId, $data['genre_ids'], 'mv_genre', false);
    wp_set_object_terms($postId, $data['tag_ids'], 'mv_tag', false);

    $row = [
        'post_id'           => $postId,
        'imvdb_id'          => $data['imvdb_id'],
        'slug'              => $data['slug'],
        'release_year'      => $data['release_year'],
        'duration_sec'      => $data['duration_sec'],
        'aspect_ratio'      => $data['aspect_ratio'],
        'thumb_original'    => $data['thumb_original'],
        'thumb_large'       => $data['thumb_large'],
        'thumb_banner'      => $data['thumb_banner'],
        'thumb_thumb'       => $data['thumb_thumb'],
        'title_pt_br'       => $data['title_pt_br'],
        'title_en_us'       => $data['title_en_us'],
        'description_pt_br' => $data['description_pt_br'],
        'description_en_us' => $data['description_en_us'],
        'is_verified'       => 1,
        'status'            => 'published',
    ];

    $table = $prefix . 'mv_music_videos';
    $mvId  = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE slug = %s", $data['slug']));

    if ($mvId > 0) {
        $wpdb->update($table, $row, ['id' => $mvId]);
    } else {
        $wpdb->insert($table, $row);
        $mvId = (int) $wpdb->insert_id;
    }

    if ($mvId <= 0) {
        vinspe_seed_fail("Could not upsert music video {$data['slug']}: {$wpdb->last_error}");
    }

    $wpdb->query($wpdb->prepare("DELETE FROM {$prefix}mv_music_video_countries WHERE music_video_id = %d", $mvId));
    foreach ($data['countries'] as $countryCode) {
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$prefix}mv_music_video_countries (music_video_id, country_code) VALUES (%d, %s)",
            $mvId,
            $countryCode,
        ));
    }

    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$prefix}mv_imvdb_map (imvdb_id, internal_mv_id) VALUES (%d, %d)
         ON DUPLICATE KEY UPDATE internal_mv_id = VALUES(internal_mv_id), last_synced_at = CURRENT_TIMESTAMP",
        $data['imvdb_id'],
        $mvId,
    ));

    return ['post_id' => $postId, 'mv_id' => $mvId];
}

function vinspe_seed_relationship(int $mvId, int $entityPostId, string $entityType, int $sortOrder = 0, ?string $roleNotes = null): void
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$prefix}mv_relationships (music_video_id, entity_post_id, entity_type, role_notes, sort_order)
         VALUES (%d, %d, %s, %s, %d)
         ON DUPLICATE KEY UPDATE role_notes = VALUES(role_notes), sort_order = VALUES(sort_order)",
        $mvId,
        $entityPostId,
        $entityType,
        $roleNotes,
        $sortOrder,
    ));
}

function vinspe_seed_review(int $userId, int $mvId, float $rating, array $subs, string $text): int
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $table = $prefix . 'mv_reviews';
    $row = [
        'user_id'             => $userId,
        'music_video_id'      => $mvId,
        'rating'              => $rating,
        'rating_direction'    => $subs['direction'] ?? null,
        'rating_photography'  => $subs['photography'] ?? null,
        'rating_music'        => $subs['music'] ?? null,
        'rating_editing'      => $subs['editing'] ?? null,
        'rating_creativity'   => $subs['creativity'] ?? null,
        'review_text'         => $text,
        'status'              => 'published',
    ];

    $reviewId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE user_id = %d AND music_video_id = %d",
        $userId,
        $mvId,
    ));

    if ($reviewId > 0) {
        $wpdb->update($table, $row, ['id' => $reviewId]);
    } else {
        $wpdb->insert($table, $row);
        $reviewId = (int) $wpdb->insert_id;
    }

    if ($reviewId <= 0) {
        vinspe_seed_fail("Could not upsert review for mv {$mvId}: {$wpdb->last_error}");
    }

    return $reviewId;
}

function vinspe_seed_refresh_rating(int $mvId): void
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $stats = $wpdb->get_row($wpdb->prepare(
        "SELECT
            COUNT(*) AS rating_count,
            AVG(rating) AS avg_rating,
            AVG(rating_direction) AS avg_direction,
            AVG(rating_photography) AS avg_photography,
            AVG(rating_music) AS avg_music,
            AVG(rating_editing) AS avg_editing,
            AVG(rating_creativity) AS avg_creativity
         FROM {$prefix}mv_reviews
         WHERE music_video_id = %d AND status = 'published'",
        $mvId,
    ), ARRAY_A);

    $wpdb->update(
        $prefix . 'mv_music_videos',
        [
            'rating_count'     => (int) ($stats['rating_count'] ?? 0),
            'avg_rating'       => round((float) ($stats['avg_rating'] ?? 0), 2),
            'avg_direction'    => $stats['avg_direction'] !== null ? round((float) $stats['avg_direction'], 2) : null,
            'avg_photography'  => $stats['avg_photography'] !== null ? round((float) $stats['avg_photography'], 2) : null,
            'avg_music'        => $stats['avg_music'] !== null ? round((float) $stats['avg_music'], 2) : null,
            'avg_editing'      => $stats['avg_editing'] !== null ? round((float) $stats['avg_editing'], 2) : null,
            'avg_creativity'   => $stats['avg_creativity'] !== null ? round((float) $stats['avg_creativity'], 2) : null,
        ],
        ['id' => $mvId],
    );
}

function vinspe_seed_like(int $userId, string $objectType, int $objectId): void
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$prefix}mv_likes (user_id, object_type, object_id) VALUES (%d, %s, %d)",
        $userId,
        $objectType,
        $objectId,
    ));

    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_likes WHERE object_type = %s AND object_id = %d",
        $objectType,
        $objectId,
    ));

    if ($objectType === 'music_video') {
        $wpdb->update($prefix . 'mv_music_videos', ['like_count' => $count], ['id' => $objectId]);
    } elseif ($objectType === 'review') {
        $wpdb->update($prefix . 'mv_reviews', ['like_count' => $count], ['id' => $objectId]);
    } elseif ($objectType === 'list') {
        $wpdb->update($prefix . 'mv_lists', ['like_count' => $count], ['id' => $objectId]);
    }
}

function vinspe_seed_list(int $userId, string $title, string $description, string $visibility, array $mvIds): int
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $table = $prefix . 'mv_lists';
    $listId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE user_id = %d AND title = %s",
        $userId,
        $title,
    ));

    $row = [
        'user_id'       => $userId,
        'title'         => $title,
        'description'   => $description,
        'visibility'    => $visibility,
        'thumbnail_url' => 'https://picsum.photos/seed/' . sanitize_title($title) . '/640/360',
    ];

    if ($listId > 0) {
        $wpdb->update($table, $row, ['id' => $listId]);
    } else {
        $wpdb->insert($table, $row);
        $listId = (int) $wpdb->insert_id;
    }

    $position = 1;
    foreach ($mvIds as $mvId) {
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$prefix}mv_list_items (list_id, music_video_id, position)
             VALUES (%d, %d, %d)
             ON DUPLICATE KEY UPDATE position = VALUES(position)",
            $listId,
            $mvId,
            $position++,
        ));
    }

    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$prefix}mv_list_items WHERE list_id = %d",
        $listId,
    ));
    $wpdb->update($table, ['item_count' => $count], ['id' => $listId]);

    return $listId;
}

function vinspe_seed_ad(string $title, string $advertiser, string $position, string $content, string $destinationUrl): int
{
    global $wpdb;
    $prefix = $wpdb->prefix;

    $campaignTable = $prefix . 'mv_ad_campaigns';
    $creativeTable = $prefix . 'mv_ad_creatives';
    $campaignId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$campaignTable} WHERE title = %s AND advertiser = %s",
        $title,
        $advertiser,
    ));

    $campaign = [
        'title'      => $title,
        'advertiser' => $advertiser,
        'start_date' => gmdate('Y-m-d', strtotime('-7 days')),
        'end_date'   => gmdate('Y-m-d', strtotime('+45 days')),
        'status'     => 'active',
        'budget'     => 2500.00,
    ];

    if ($campaignId > 0) {
        $wpdb->update($campaignTable, $campaign, ['id' => $campaignId]);
    } else {
        $wpdb->insert($campaignTable, $campaign);
        $campaignId = (int) $wpdb->insert_id;
    }

    $creativeId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$creativeTable} WHERE campaign_id = %d AND position = %s",
        $campaignId,
        $position,
    ));

    $creative = [
        'campaign_id'      => $campaignId,
        'position'         => $position,
        'creative_type'    => 'html',
        'content'          => $content,
        'destination_url'  => $destinationUrl,
        'impression_limit' => 50000,
        'click_limit'      => 1500,
        'status'           => 'active',
    ];

    if ($creativeId > 0) {
        $wpdb->update($creativeTable, $creative, ['id' => $creativeId]);
    } else {
        $wpdb->insert($creativeTable, $creative);
        $creativeId = (int) $wpdb->insert_id;
    }

    return $creativeId;
}

$users = [
    'curator' => vinspe_seed_user('vinspe_curator', 'maria@example.test', 'Maria', 'author', 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=160&h=160&q=80'),
    'viewer'  => vinspe_seed_user('vinspe_viewer', 'joao@example.test', 'Joao', 'subscriber', 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=160&h=160&q=80'),
    'editor'  => vinspe_seed_user('vinspe_editor', 'ana@example.test', 'Ana', 'editor', 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=160&h=160&q=80'),
    'guest'   => vinspe_seed_user('vinspe_pedro', 'pedro@example.test', 'Pedro', 'subscriber', 'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?auto=format&fit=crop&w=160&h=160&q=80'),
];

$artists = [
    'beyonce'          => vinspe_seed_post('mv_artist', 'Beyonce', 'beyonce', 'Pop, R&B and visual-album reference.'),
    'childish-gambino' => vinspe_seed_post('mv_artist', 'Childish Gambino', 'childish-gambino', 'Hip hop artist and actor.'),
    'a-ha'             => vinspe_seed_post('mv_artist', 'a-ha', 'a-ha', 'Norwegian synth-pop band.'),
    'lady-gaga'        => vinspe_seed_post('mv_artist', 'Lady Gaga', 'lady-gaga', 'Pop performer and visual storyteller.'),
    'anitta'           => vinspe_seed_post('mv_artist', 'Anitta', 'anitta', 'Brazilian pop artist.'),
    'kendrick-lamar'   => vinspe_seed_post('mv_artist', 'Kendrick Lamar', 'kendrick-lamar', 'Hip hop artist.'),
];

$directors = [
    'melina-matsoukas' => vinspe_seed_post('mv_director', 'Melina Matsoukas', 'melina-matsoukas'),
    'hiro-murai'       => vinspe_seed_post('mv_director', 'Hiro Murai', 'hiro-murai'),
    'steve-barron'     => vinspe_seed_post('mv_director', 'Steve Barron', 'steve-barron'),
    'francis-lawrence' => vinspe_seed_post('mv_director', 'Francis Lawrence', 'francis-lawrence'),
    'nuno-gomes'       => vinspe_seed_post('mv_director', 'Nuno Gomes', 'nuno-gomes'),
    'dave-meyers'      => vinspe_seed_post('mv_director', 'Dave Meyers', 'dave-meyers'),
];

$studios = [
    'prettybird'       => vinspe_seed_post('mv_studio', 'PRETTYBIRD', 'prettybird'),
    'partizan'         => vinspe_seed_post('mv_studio', 'Partizan', 'partizan'),
    'propaganda-films' => vinspe_seed_post('mv_studio', 'Propaganda Films', 'propaganda-films'),
    'interscope'       => vinspe_seed_post('mv_studio', 'Interscope Records', 'interscope-records'),
    'warner-music'     => vinspe_seed_post('mv_studio', 'Warner Music', 'warner-music'),
    'som-livre'        => vinspe_seed_post('mv_studio', 'Som Livre', 'som-livre'),
];

$genres = [
    'pop'        => vinspe_seed_term('mv_genre', 'Pop', 'pop'),
    'hip-hop'    => vinspe_seed_term('mv_genre', 'Hip Hop', 'hip-hop'),
    'r-and-b'    => vinspe_seed_term('mv_genre', 'R&B', 'r-and-b'),
    'electronic' => vinspe_seed_term('mv_genre', 'Electronic', 'electronic'),
    'rock'       => vinspe_seed_term('mv_genre', 'Rock', 'rock'),
];

$tags = [
    'choreography' => vinspe_seed_term('mv_tag', 'Choreography', 'choreography'),
    'political'    => vinspe_seed_term('mv_tag', 'Political', 'political'),
    'classic'      => vinspe_seed_term('mv_tag', 'Classic', 'classic'),
    'animation'    => vinspe_seed_term('mv_tag', 'Animation', 'animation'),
    'viral'        => vinspe_seed_term('mv_tag', 'Viral', 'viral'),
];

$videoSeed = [
    [
        'slug' => 'beyonce-formation',
        'title_pt_br' => 'Formation',
        'title_en_us' => 'Formation',
        'description_pt_br' => 'Um videoclipe de alto impacto visual, com coreografia, moda e comentario cultural.',
        'description_en_us' => 'A visually dense music video blending choreography, fashion and cultural commentary.',
        'release_year' => 2016,
        'duration_sec' => 285,
        'aspect_ratio' => '16:9',
        'imvdb_id' => 900001,
        'countries' => ['US'],
        'genre_ids' => [$genres['pop'], $genres['r-and-b']],
        'tag_ids' => [$tags['choreography'], $tags['political']],
        'artist' => 'beyonce',
        'director' => 'melina-matsoukas',
        'studio' => 'prettybird',
        'youtube' => 'WDZJPJV__bQ',
    ],
    [
        'slug' => 'childish-gambino-this-is-america',
        'title_pt_br' => 'This Is America',
        'title_en_us' => 'This Is America',
        'description_pt_br' => 'Plano-sequencia coreografado com comentario social e tensao visual constante.',
        'description_en_us' => 'A choreographed long-take video driven by social commentary and visual tension.',
        'release_year' => 2018,
        'duration_sec' => 245,
        'aspect_ratio' => '16:9',
        'imvdb_id' => 900002,
        'countries' => ['US'],
        'genre_ids' => [$genres['hip-hop']],
        'tag_ids' => [$tags['political'], $tags['viral']],
        'artist' => 'childish-gambino',
        'director' => 'hiro-murai',
        'studio' => 'partizan',
        'youtube' => 'VYOjWnS4cMY',
    ],
    [
        'slug' => 'a-ha-take-on-me',
        'title_pt_br' => 'Take On Me',
        'title_en_us' => 'Take On Me',
        'description_pt_br' => 'Classico dos anos 80 misturando live action e animacao rotoscopada.',
        'description_en_us' => 'An eighties classic combining live action and rotoscoped animation.',
        'release_year' => 1985,
        'duration_sec' => 228,
        'aspect_ratio' => '4:3',
        'imvdb_id' => 900003,
        'countries' => ['NO', 'GB'],
        'genre_ids' => [$genres['pop'], $genres['electronic']],
        'tag_ids' => [$tags['classic'], $tags['animation']],
        'artist' => 'a-ha',
        'director' => 'steve-barron',
        'studio' => 'propaganda-films',
        'youtube' => 'djV11Xbc914',
    ],
    [
        'slug' => 'lady-gaga-bad-romance',
        'title_pt_br' => 'Bad Romance',
        'title_en_us' => 'Bad Romance',
        'description_pt_br' => 'Pop teatral com design de producao, moda e imagetica memoravel.',
        'description_en_us' => 'Theatrical pop with strong production design, fashion and memorable imagery.',
        'release_year' => 2009,
        'duration_sec' => 308,
        'aspect_ratio' => '16:9',
        'imvdb_id' => 900004,
        'countries' => ['US'],
        'genre_ids' => [$genres['pop'], $genres['electronic']],
        'tag_ids' => [$tags['choreography'], $tags['viral']],
        'artist' => 'lady-gaga',
        'director' => 'francis-lawrence',
        'studio' => 'interscope',
        'youtube' => 'qrO4YZeyl0I',
    ],
    [
        'slug' => 'anitta-envolver',
        'title_pt_br' => 'Envolver',
        'title_en_us' => 'Envolver',
        'description_pt_br' => 'Video pop latino com foco em performance, danca e presenca de camera.',
        'description_en_us' => 'A Latin pop video focused on performance, dance and camera presence.',
        'release_year' => 2021,
        'duration_sec' => 195,
        'aspect_ratio' => '16:9',
        'imvdb_id' => 900005,
        'countries' => ['BR'],
        'genre_ids' => [$genres['pop']],
        'tag_ids' => [$tags['choreography'], $tags['viral']],
        'artist' => 'anitta',
        'director' => 'nuno-gomes',
        'studio' => 'som-livre',
        'youtube' => 'hFCjGiawJi4',
    ],
    [
        'slug' => 'kendrick-lamar-humble',
        'title_pt_br' => 'HUMBLE.',
        'title_en_us' => 'HUMBLE.',
        'description_pt_br' => 'Videoclipe de hip hop com composicoes graficas fortes e cortes precisos.',
        'description_en_us' => 'A hip hop video with bold graphic compositions and precise editing.',
        'release_year' => 2017,
        'duration_sec' => 183,
        'aspect_ratio' => '16:9',
        'imvdb_id' => 900006,
        'countries' => ['US'],
        'genre_ids' => [$genres['hip-hop']],
        'tag_ids' => [$tags['political'], $tags['viral']],
        'artist' => 'kendrick-lamar',
        'director' => 'dave-meyers',
        'studio' => 'interscope',
        'youtube' => 'tvTRZJ-4EyI',
    ],
];

$videos = [];
foreach ($videoSeed as $video) {
    $video['thumb_original'] = 'https://img.youtube.com/vi/' . $video['youtube'] . '/maxresdefault.jpg';
    $video['thumb_large']    = 'https://img.youtube.com/vi/' . $video['youtube'] . '/hqdefault.jpg';
    $video['thumb_banner']   = 'https://img.youtube.com/vi/' . $video['youtube'] . '/sddefault.jpg';
    $video['thumb_thumb']    = 'https://img.youtube.com/vi/' . $video['youtube'] . '/mqdefault.jpg';

    $ids = vinspe_seed_music_video($video);
    $videos[$video['slug']] = $ids;

    vinspe_seed_relationship($ids['mv_id'], $artists[$video['artist']], 'artist', 1, 'Primary artist');
    vinspe_seed_relationship($ids['mv_id'], $directors[$video['director']], 'director', 1, 'Director');
    vinspe_seed_relationship($ids['mv_id'], $studios[$video['studio']], 'studio', 1, 'Production / label');

    $embedId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$prefix}mv_video_embeds WHERE music_video_id = %d AND provider = 'youtube' AND external_id = %s",
        $ids['mv_id'],
        $video['youtube'],
    ));

    $embed = [
        'music_video_id' => $ids['mv_id'],
        'provider'       => 'youtube',
        'external_id'    => $video['youtube'],
        'embed_type'     => 'official',
        'language'       => 'en-US',
        'is_primary'     => 1,
        'status'         => 'active',
    ];

    if ($embedId > 0) {
        $wpdb->update($prefix . 'mv_video_embeds', $embed, ['id' => $embedId]);
    } else {
        $wpdb->insert($prefix . 'mv_video_embeds', $embed);
    }
}

$reviewIds = [];
$reviewIds[] = vinspe_seed_review($users['curator'], $videos['beyonce-formation']['mv_id'], 9.3, [
    'direction' => 9.5,
    'photography' => 9.0,
    'music' => 9.4,
    'editing' => 9.1,
    'creativity' => 9.7,
], 'A benchmark for visual identity, choreography and cultural positioning.');
$reviewIds[] = vinspe_seed_review($users['viewer'], $videos['childish-gambino-this-is-america']['mv_id'], 9.6, [
    'direction' => 9.8,
    'photography' => 9.2,
    'music' => 9.0,
    'editing' => 9.4,
    'creativity' => 10.0,
], 'Every frame carries tension. It is built to be watched more than once.');
$reviewIds[] = vinspe_seed_review($users['editor'], $videos['a-ha-take-on-me']['mv_id'], 8.8, [
    'direction' => 8.9,
    'photography' => 8.4,
    'music' => 8.5,
    'editing' => 9.1,
    'creativity' => 9.6,
], 'A durable example of concept-led music video craft.');
$reviewIds[] = vinspe_seed_review($users['curator'], $videos['lady-gaga-bad-romance']['mv_id'], 9.1, [
    'direction' => 9.2,
    'photography' => 8.8,
    'music' => 9.2,
    'editing' => 9.0,
    'creativity' => 9.4,
], 'A complete pop visual system, from fashion to set pieces.');
$reviewIds[] = vinspe_seed_review($users['viewer'], $videos['anitta-envolver']['mv_id'], 8.1, [
    'direction' => 7.9,
    'photography' => 8.0,
    'music' => 8.4,
    'editing' => 8.1,
    'creativity' => 8.0,
], 'A performance-forward video with strong replay value.');
$reviewIds[] = vinspe_seed_review($users['editor'], $videos['kendrick-lamar-humble']['mv_id'], 9.0, [
    'direction' => 9.3,
    'photography' => 9.1,
    'music' => 8.8,
    'editing' => 9.2,
    'creativity' => 9.1,
], 'Bold visual ideas without losing rhythmic precision.');

foreach ($videos as $video) {
    vinspe_seed_refresh_rating((int) $video['mv_id']);
}

$allMvIds = array_map(static fn(array $item): int => (int) $item['mv_id'], array_values($videos));

$wpdb->query($wpdb->prepare(
    "DELETE FROM {$prefix}mv_list_items WHERE list_id IN (SELECT id FROM {$prefix}mv_lists WHERE title = %s)",
    'Visual Landmarks',
));
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$prefix}mv_lists WHERE title = %s",
    'Visual Landmarks',
));

$publicListId = vinspe_seed_list(
    $users['curator'],
    'Melhores coreografias dos anos 2000',
    'Clipes em que corpo, camera e montagem viram linguagem visual.',
    'public',
    [$videos['beyonce-formation']['mv_id'], $videos['childish-gambino-this-is-america']['mv_id'], $videos['a-ha-take-on-me']['mv_id']],
);

$vmaListId = vinspe_seed_list(
    $users['viewer'],
    'Clipes indicados ao VMA',
    'Uma curadoria de videos que dominaram conversa, premio e cultura pop.',
    'public',
    [$videos['lady-gaga-bad-romance']['mv_id'], $videos['beyonce-formation']['mv_id'], $videos['kendrick-lamar-humble']['mv_id']],
);

$directionListId = vinspe_seed_list(
    $users['editor'],
    'Direcao impecavel',
    'Quando poucos minutos parecem uma aula de mise-en-scene pop.',
    'public',
    [$videos['childish-gambino-this-is-america']['mv_id'], $videos['kendrick-lamar-humble']['mv_id'], $videos['lady-gaga-bad-romance']['mv_id']],
);

$shortFilmListId = vinspe_seed_list(
    $users['guest'],
    'Videoclipes que parecem curta-metragem',
    'Narrativa, atmosfera e personagem sem desperdiçar um frame.',
    'public',
    [$videos['a-ha-take-on-me']['mv_id'], $videos['beyonce-formation']['mv_id'], $videos['anitta-envolver']['mv_id']],
);

$privateListId = vinspe_seed_list(
    $users['viewer'],
    'Private Watch Later',
    'Private queue for close rewatching.',
    'private',
    [$videos['lady-gaga-bad-romance']['mv_id'], $videos['kendrick-lamar-humble']['mv_id']],
);

foreach ([
    [$users['viewer'], $videos['beyonce-formation']['mv_id']],
    [$users['viewer'], $videos['a-ha-take-on-me']['mv_id']],
    [$users['curator'], $videos['kendrick-lamar-humble']['mv_id']],
] as [$userId, $mvId]) {
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$prefix}mv_favorites (user_id, music_video_id) VALUES (%d, %d)",
        $userId,
        $mvId,
    ));
}

vinspe_seed_like($users['viewer'], 'music_video', $videos['beyonce-formation']['mv_id']);
vinspe_seed_like($users['curator'], 'music_video', $videos['childish-gambino-this-is-america']['mv_id']);
vinspe_seed_like($users['editor'], 'music_video', $videos['childish-gambino-this-is-america']['mv_id']);
vinspe_seed_like($users['viewer'], 'review', $reviewIds[0]);
vinspe_seed_like($users['editor'], 'review', $reviewIds[1]);
vinspe_seed_like($users['viewer'], 'list', $publicListId);

$wpdb->query($wpdb->prepare(
    "INSERT IGNORE INTO {$prefix}mv_follows (follower_id, followed_id) VALUES (%d, %d)",
    $users['viewer'],
    $users['curator'],
));
$wpdb->query($wpdb->prepare(
    "INSERT IGNORE INTO {$prefix}mv_follows (follower_id, followed_id) VALUES (%d, %d)",
    $users['curator'],
    $users['editor'],
));

$seedUserIds = implode(',', array_map('intval', array_values($users)));
$wpdb->query("DELETE FROM {$prefix}mv_activity WHERE actor_id IN ({$seedUserIds})");
$wpdb->insert($prefix . 'mv_activity', [
    'actor_id' => $users['curator'],
    'action_type' => 'review_published',
    'object_type' => 'review',
    'object_id' => $reviewIds[0],
    'target_id' => $videos['beyonce-formation']['mv_id'],
]);
$wpdb->insert($prefix . 'mv_activity', [
    'actor_id' => $users['viewer'],
    'action_type' => 'favorited',
    'object_type' => 'music_video',
    'object_id' => $videos['a-ha-take-on-me']['mv_id'],
    'target_id' => null,
]);
$wpdb->insert($prefix . 'mv_activity', [
    'actor_id' => $users['curator'],
    'action_type' => 'list_add',
    'object_type' => 'list',
    'object_id' => $publicListId,
    'target_id' => $videos['childish-gambino-this-is-america']['mv_id'],
]);
$wpdb->insert($prefix . 'mv_activity', [
    'actor_id' => $users['editor'],
    'action_type' => 'list_add',
    'object_type' => 'list',
    'object_id' => $directionListId,
    'target_id' => $videos['kendrick-lamar-humble']['mv_id'],
]);

$wpdb->query("DELETE FROM {$prefix}mv_comments WHERE user_id IN ({$seedUserIds})");
$wpdb->insert($prefix . 'mv_comments', [
    'user_id' => $users['viewer'],
    'object_type' => 'music_video',
    'object_id' => $videos['beyonce-formation']['mv_id'],
    'comment_text' => 'The styling and movement direction still feel current.',
    'status' => 'published',
]);
$parentCommentId = (int) $wpdb->insert_id;
$wpdb->insert($prefix . 'mv_comments', [
    'user_id' => $users['curator'],
    'object_type' => 'music_video',
    'object_id' => $videos['beyonce-formation']['mv_id'],
    'parent_id' => $parentCommentId,
    'comment_text' => 'Agreed. It is a strong case for video as cultural document.',
    'status' => 'published',
]);

$creativeTop = vinspe_seed_ad(
    'Vinspe Local Launch',
    'Vinspe Internal',
    'home_top',
    '<strong>Vinspe Pro</strong> - Discover visual references for music videos.',
    'https://example.test/vinspe-pro',
);
$creativeSide = vinspe_seed_ad(
    'Studio Showcase',
    'Vinspe Internal',
    'sidebar',
    '<strong>Studio Showcase</strong> - Promote production teams and directors.',
    'https://example.test/studios',
);

$wpdb->query("DELETE FROM {$prefix}mv_ad_impressions WHERE session_id LIKE 'vinspe-seed-%'");
$wpdb->query("DELETE FROM {$prefix}mv_ad_clicks WHERE session_id LIKE 'vinspe-seed-%'");
$wpdb->insert($prefix . 'mv_ad_impressions', [
    'creative_id' => $creativeTop,
    'user_id' => $users['viewer'],
    'session_id' => 'vinspe-seed-001',
    'page_url' => home_url('/'),
]);
$wpdb->insert($prefix . 'mv_ad_impressions', [
    'creative_id' => $creativeSide,
    'user_id' => null,
    'session_id' => 'vinspe-seed-002',
    'page_url' => home_url('/videoclipe/beyonce-formation/'),
]);
$wpdb->insert($prefix . 'mv_ad_clicks', [
    'creative_id' => $creativeTop,
    'user_id' => $users['viewer'],
    'session_id' => 'vinspe-seed-001',
    'destination_url' => 'https://example.test/vinspe-pro',
]);

$summary = [
    'ok' => true,
    'users' => $users,
    'artists' => count($artists),
    'directors' => count($directors),
    'studios' => count($studios),
    'genres' => count($genres),
    'tags' => count($tags),
    'music_videos' => count($videos),
    'reviews' => count($reviewIds),
    'public_list_id' => $publicListId,
    'extra_public_lists' => [$vmaListId, $directionListId, $shortFilmListId],
    'private_list_id' => $privateListId,
    'ad_creatives' => [$creativeTop, $creativeSide],
    'imvdb_key_configured' => (get_option('mvp_imvdb_api_key', '') !== '') || (getenv('IMVDB_APP_KEY') !== false && getenv('IMVDB_APP_KEY') !== ''),
    'ran_at' => $now,
];

echo wp_json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

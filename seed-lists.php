<?php
/**
 * Seed: cria 20 listas variadas com usuários e itens reais.
 * Também recalcula item_count para todas as listas existentes.
 */
if (!defined('ABSPATH')) define('ABSPATH', '/var/www/html/');
require_once '/var/www/html/wp-load.php';

global $wpdb;
$prefix = $wpdb->prefix;

// ── Recalcula item_count existente ────────────────────────────────────────────
$wpdb->query(
    "UPDATE {$prefix}mv_playlists p
     SET item_count = (
         SELECT COUNT(*) FROM {$prefix}mv_playlist_items pi WHERE pi.playlist_id = p.id
     )"
);
echo "item_count recalculated for existing lists\n";

// ── Busca usuários disponíveis ────────────────────────────────────────────────
$users = $wpdb->get_results("SELECT ID, user_login, display_name FROM {$wpdb->users} ORDER BY ID ASC LIMIT 20");
if (empty($users)) {
    echo "No users found\n";
    exit(1);
}
echo "Users found: " . implode(', ', array_column($users, 'user_login')) . "\n";

// ── Busca videoclipes disponíveis ─────────────────────────────────────────────
$videos = $wpdb->get_results(
    "SELECT id FROM {$prefix}mv_music_videos WHERE status = 'published' ORDER BY id ASC"
);
$videoIds = array_column($videos, 'id');
echo "Videos available: " . count($videoIds) . "\n";

if (empty($videoIds)) {
    echo "No videos found, lists will be empty\n";
}

// ── Definições das listas ─────────────────────────────────────────────────────
$listDefs = [
    ['title' => 'Os Clipes Que Definiram os Anos 90',     'desc' => 'Uma viagem pela estética e energia que marcaram uma geração inteira.', 'vis' => 'public'],
    ['title' => 'Diretores Visionários do Videoclipe',    'desc' => 'Clipes onde a direção é tão marcante quanto a música.', 'vis' => 'public'],
    ['title' => 'Pop Art — Quando Clipe é Alta Cultura',  'desc' => 'Referências à arte, cinema e literatura num único frame.', 'vis' => 'public'],
    ['title' => 'Clipes de R&B Que Não Envelhecem',       'desc' => 'Produção impecável, performance visceral. R&B no seu melhor.', 'vis' => 'public'],
    ['title' => 'Hip Hop: Narrativa e Estética',          'desc' => 'Muito além do beat — storytelling visual que impacta.', 'vis' => 'public'],
    ['title' => 'Melhor Fotografia de 2020–2024',         'desc' => 'Os clipes com a fotografia mais elegante dos últimos anos.', 'vis' => 'public'],
    ['title' => 'Dançar é a Mensagem',                    'desc' => 'Coreografia como linguagem central, não acessório.', 'vis' => 'public'],
    ['title' => 'Obras de Ficção Científica em 4 Minutos','desc' => 'Distopias, naves, viagem no tempo — tudo cabe num bom clipe.', 'vis' => 'public'],
    ['title' => 'Artistas Femininas Que Rompem Padrões',  'desc' => 'Declarações visuais de autonomia, poder e identidade.', 'vis' => 'public'],
    ['title' => 'Minimalismo Máximo',                     'desc' => 'Poucos elementos, impacto enorme. Menos é mais.', 'vis' => 'public'],
    ['title' => 'Cor Como Protagonista',                  'desc' => 'Paletas que transformam clipes em obras de arte cinética.', 'vis' => 'public'],
    ['title' => 'Conceitos Que Chocam',                   'desc' => 'Ideias que ninguém esperava. Clipes que geram conversa.', 'vis' => 'public'],
    ['title' => 'Colaborações Inesquecíveis',             'desc' => 'Quando dois artistas juntos criam algo maior que a soma das partes.', 'vis' => 'public'],
    ['title' => 'Live Performance em Estúdio',            'desc' => 'A magia quando tudo é ao vivo, sem cortes e sem edição pesada.', 'vis' => 'public'],
    ['title' => 'Clipes que Viraram Meme (no bom sentido)','desc' => 'Momentos que a internet adotou e imortalizou.', 'vis' => 'public'],
    ['title' => 'Amor & Melancolia',                      'desc' => 'Para quando a playlist precisa sentir junto.', 'vis' => 'public'],
    ['title' => 'Energia Pura — Para Treinar',            'desc' => 'Volume máximo. Sem desculpas.', 'vis' => 'public'],
    ['title' => 'Clipes para Assistir de Madrugada',      'desc' => 'Atmosfera, ambient, introspectivo. Silêncio e tela.', 'vis' => 'public'],
    ['title' => 'Rascunhos Favoritos (privado)',          'desc' => 'Lista de testes e referências pessoais.', 'vis' => 'private'],
    ['title' => 'Novos Talentos — Radar 2024',            'desc' => 'Artistas emergentes com algo a dizer visualmente.', 'vis' => 'public'],
];

// ── Cria as listas ────────────────────────────────────────────────────────────

$created = 0;
foreach ($listDefs as $i => $def) {
    // Distribui entre usuários disponíveis
    $user = $users[$i % count($users)];

    // Gera slug único
    $base = sanitize_title($def['title']);
    if ($base === '') $base = 'lista-' . ($i + 1);
    $slug = $base;
    $n = 2;
    while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}mv_playlists WHERE slug = %s", $slug))) {
        $slug = $base . '-' . $n++;
    }

    $wpdb->insert(
        "{$prefix}mv_playlists",
        [
            'user_id'     => $user->ID,
            'title'       => $def['title'],
            'slug'        => $slug,
            'description' => $def['desc'],
            'visibility'  => $def['vis'],
            'item_count'  => 0,
        ],
        ['%d', '%s', '%s', '%s', '%s', '%d']
    );

    $playlistId = (int) $wpdb->insert_id;
    if (!$playlistId) {
        echo "FAILED: {$def['title']}\n";
        continue;
    }

    // Adiciona entre 2 e 6 videoclipes aleatórios
    if (!empty($videoIds)) {
        $shuffled = $videoIds;
        shuffle($shuffled);
        $toAdd = array_slice($shuffled, 0, min(rand(2, 6), count($shuffled)));
        $pos = 0;
        foreach ($toAdd as $mvId) {
            $wpdb->insert(
                "{$prefix}mv_playlist_items",
                ['playlist_id' => $playlistId, 'music_video_id' => $mvId, 'position' => $pos++],
                ['%d', '%d', '%d']
            );
        }
        // Atualiza item_count
        $wpdb->query($wpdb->prepare(
            "UPDATE {$prefix}mv_playlists SET item_count = %d WHERE id = %d",
            count($toAdd),
            $playlistId
        ));
    }

    echo "Created [{$def['vis']}] \"{$def['title']}\" (slug: $slug, user: {$user->display_name}, items: " . (empty($videoIds) ? 0 : count($toAdd ?? [])) . ")\n";
    $created++;
}

echo "\n=== DONE: $created lists created ===\n";

// ── Verify ────────────────────────────────────────────────────────────────────
$total = $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_playlists");
$public = $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_playlists WHERE visibility = 'public'");
echo "Total playlists: $total (public: $public)\n";
$withItems = $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}mv_playlists WHERE item_count > 0");
echo "Playlists with items: $withItems\n";

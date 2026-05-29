<?php
require '/var/www/html/wp-load.php';
$genres = [
    'Axé','Baile Funk','Bossa Nova','Forró','Funk','Gospel',
    'Indie','Jazz','MPB','Pagode','Reggae','Reggaeton',
    'Samba','Sertanejo','Soul','Trap','Funk Carioca',
    'Piseiro','Arrocha','Pagodão','Country','Blues','Metal','Punk','R&B'
];
foreach ($genres as $g) {
    $r = wp_insert_term($g, 'mv_genre');
    echo $g . ': ' . (is_wp_error($r) ? $r->get_error_message() : 'ok') . "\n";
}

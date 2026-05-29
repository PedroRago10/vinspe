<?php
require '/var/www/html/wp-load.php';
flush_rewrite_rules(true);
$rules = get_option('rewrite_rules') ?? [];
$found = [];
foreach ($rules as $p => $r) {
    if (strpos($p, 'rankings') !== false || strpos($p, 'videoclipes') !== false) {
        $found[] = "$p => $r";
    }
}
echo count($found) > 0 ? implode("\n", $found) : 'Not found';
echo "\nTotal rules: " . count($rules);

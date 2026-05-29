<?php
$f = '/var/www/html/wp-content/themes/vinspe/templates/pages/listas.php';
$c = file_get_contents($f);
$bom = chr(0xEF) . chr(0xBB) . chr(0xBF);
if (substr($c, 0, 3) === $bom) {
    $c = substr($c, 3);
    file_put_contents($f, $c);
    echo "BOM removed OK\n";
} else {
    echo "No BOM\n";
}
// verify syntax
$result = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
echo $result;

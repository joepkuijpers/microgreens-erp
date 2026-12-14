<?php
// tools/move_brix.php
// Verplaatst het bestand en toont wat er in de config moet.

$src = __DIR__ . '/brix_measurement_details.php';
$dst = dirname(__DIR__) . '/brix_measurement_details.php';

if (!file_exists($src)) {
    echo "Bron niet gevonden: $src\n";
    exit(1);
}

rename($src, $dst);
echo "Verplaatst naar: $dst\n";
echo "\nNu aanpassen in config/menu:\n";
echo "  'file' => 'brix_measurement_details.php'   (was 'tools/brix_measurement_details.php')\n";
echo "  \$group_map index ook aanpassen op de nieuwe 'file'-waarde.\n";
<?php
// tools/inspect_b11.php — welke b11 staat er, en waar komt "DB niet gevonden" vandaan?
// Run: $env:ERP_ENV="production"; php tools/inspect_b11.php
declare(strict_types=1);

$root = 'C:/Users/joepk/Downloads/microgreens-erp';
$b11  = "$root/b11_print_label.php";

echo "=== b11_print_label.php — eerste regels + vereisten ===\n";
if (!file_exists($b11)) { echo "BESTAND BESTAAT NIET: $b11\n"; }
else {
    $src = file($b11, FILE_IGNORE_NEW_LINES);
    echo "totaal regels: " . count($src) . "\n";
    foreach ($src as $i => $line) {
        if (preg_match('/require|include|DB niet|datab|config|header|db\(\)|ERP_/i', $line)) {
            echo ($i + 1) . ": " . trim($line) . "\n";
        }
    }
}

echo "\n=== waar staat de tekst 'DB niet gevonden'? ===\n";
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$hits = 0;
foreach ($it as $f) {
    if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
        $c = file_get_contents($f->getPathname());
        if (stripos($c, 'DB niet gevonden') !== false) {
            echo "  " . str_replace($root, '', $f->getPathname()) . "\n";
            $hits++;
        }
    }
}
if (!$hits) echo "  (tekst nergens gevonden — mogelijk andere formulering)\n";
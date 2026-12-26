<?php
declare(strict_types=1);
foreach (['Development', 'Live'] as $env) {
    $file = $env === 'Live' ? 'MicrogreensERP_Live.sqlite' : 'MicrogreensERP_Development.sqlite';
    echo "=== $env ===\n";
    $pdo = new PDO('sqlite:' . __DIR__ . '/../database/' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    foreach ($pdo->query('PRAGMA table_info(labor_entries)') as $r) {
        echo '  ' . $r['name'] . ' (' . $r['type'] . ")\n";
    }
}
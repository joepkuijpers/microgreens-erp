<?php
declare(strict_types=1);
$pdo = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

echo "=== bestaande statussen production_batches ===\n";
foreach ($pdo->query("SELECT status, COUNT(*) n FROM production_batches GROUP BY status") as $r) {
    echo "  {$r['status']} : {$r['n']}\n";
}

echo "\n=== status-triggers (definities) ===\n";
foreach ($pdo->query("SELECT name, sql FROM sqlite_master WHERE type='trigger' AND name LIKE 'trg_production_batches_status%'") as $t) {
    echo "--- {$t['name']} ---\n{$t['sql']}\n\n";
}
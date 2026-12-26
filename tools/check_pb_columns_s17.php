<?php
declare(strict_types=1);
$pdo = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
echo "=== kolommen production_batches ===\n";
$cols = [];
foreach ($pdo->query("PRAGMA table_info(production_batches)") as $c) {
    $cols[] = $c['name'];
    echo '  ' . $c['name'] . "\n";
}
echo "\nrack_position aanwezig: " . (in_array('rack_position', $cols) ? 'JA' : 'NEE') . "\n";
echo "rack_id aanwezig: " . (in_array('rack_id', $cols) ? 'JA' : 'NEE') . "\n";
echo "rack_location_id aanwezig: " . (in_array('rack_location_id', $cols) ? 'JA' : 'NEE') . "\n";

echo "\n=== rack-restanten ===\n";
$n = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='trigger' AND name LIKE 'trg_pb_rack_id%'")->fetchColumn();
echo "trg_pb_rack_id% triggers: $n (verwacht 0)\n";
$n = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND tbl_name='production_batches' AND sql LIKE '%rack%'")->fetchColumn();
echo "rack-indexen: $n (verwacht 0)\n";
$n = $pdo->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn();
echo "MAX(schema_migrations): $n\n";
$n = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='trigger'")->fetchColumn();
echo "Triggers totaal: $n\n";
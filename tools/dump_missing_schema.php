<?php
// tools/dump_missing_schema.php  — draai in DEVELOPMENT (ERP_ENV niet gezet)
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo "DB: $dbPath\n\n";

$tables = ['racks', 'rack_locations', 'trays'];
echo "=== TABELLEN ===\n";
foreach ($tables as $t) {
    $row = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='$t'")->fetch(PDO::FETCH_ASSOC);
    echo ($row ? $row['sql'] . ";\n\n" : "-- tabel $t ONTBREKEND\n\n");
}

echo "=== TRIGGERS op production_batches (rack_id-bewaking, 063) ===\n";
foreach ($db->query("SELECT name, sql FROM sqlite_master WHERE type='trigger' AND tbl_name='production_batches' AND sql IS NOT NULL") as $r)
    echo "-- {$r['name']}\n{$r['sql']};\n\n";

echo "=== TRIGGERS op seed_lots (organic-gate, 064) ===\n";
foreach ($db->query("SELECT name, sql FROM sqlite_master WHERE type='trigger' AND tbl_name='seed_lots' AND sql IS NOT NULL") as $r)
    echo "-- {$r['name']}\n{$r['sql']};\n\n";
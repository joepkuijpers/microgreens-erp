<?php
// tools/067_nonnum.php — ALLEEN LEZEN
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo "DB: $dbPath\n\n";
echo "=== Niet-numerieke rack_id-waarden ===\n";
foreach ($db->query("SELECT rack_id, COUNT(*) n FROM production_batches
    WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*'
    GROUP BY rack_id") as $r)
    echo "  '{$r['rack_id']}'  x{$r['n']}\n";

echo "\n=== racks: name -> id ===\n";
foreach ($db->query("SELECT id, name FROM racks ORDER BY id") as $r)
    echo "  '{$r['name']}' -> id {$r['id']}\n";
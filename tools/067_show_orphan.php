<?php
// tools/067_show_orphan.php — ALLEEN LEZEN, geen kolomnamen aannames
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "DB: $dbPath\n";
echo "ERP_ENV: " . (getenv('ERP_ENV') ?: '(niet gezet -> Development)') . "\n\n";

echo "=== racks: kolommen ===\n";
foreach ($db->query("PRAGMA table_info(racks)") as $c) echo "  {$c['name']} {$c['type']}\n";

echo "\n=== racks: rijen ===\n";
$n = 0;
foreach ($db->query("SELECT * FROM racks") as $r) { echo "  " . json_encode($r) . "\n"; $n++; }
if ($n === 0) echo "  (geen rijen — racks is leeg)\n";

echo "\n=== production_batches.rack_id verdeling ===\n";
echo "  totaal rijen: " . $db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'] . "\n";
echo "  NULL:         " . $db->query("SELECT COUNT(*) c FROM production_batches WHERE rack_id IS NULL")->fetch(PDO::FETCH_ASSOC)['c'] . "\n";
echo "  numeriek:     " . $db->query("SELECT COUNT(*) c FROM production_batches WHERE rack_id GLOB '[0-9]*'")->fetch(PDO::FETCH_ASSOC)['c'] . "\n";
echo "  niet-numeriek:" . $db->query("SELECT COUNT(*) c FROM production_batches WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*'")->fetch(PDO::FETCH_ASSOC)['c'] . "\n";

echo "\n=== wezende numerieke rack_id (rack_id niet in racks.id) ===\n";
$rows = $db->query("SELECT id, rack_id FROM production_batches
    WHERE rack_id GLOB '[0-9]*' AND rack_id NOT IN (SELECT id FROM racks)")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) echo "  batch id={$r['id']} rack_id={$r['rack_id']}\n";
if (!$rows) echo "  (geen wezigen)\n";
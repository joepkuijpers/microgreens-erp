<?php
// tools/067_fix_rack_values.php — zet tekst-rack_id om naar racks.id op basis van name
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("PRAGMA foreign_keys=ON");
echo "DB: $dbPath\n\n";

$map = [];
foreach ($db->query("SELECT id, name FROM racks") as $r) $map[$r['name']] = $r['id'];

$rows = $db->query("SELECT id, rack_id FROM production_batches
    WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*'")->fetchAll(PDO::FETCH_ASSOC);

$upd = $db->prepare("UPDATE production_batches SET rack_id = ? WHERE id = ?");
$fixed = 0; $left = [];
foreach ($rows as $r) {
    if (isset($map[$r['rack_id']])) {
        $upd->execute([$map[$r['rack_id']], $r['id']]);
        echo "  batch {$r['id']}: '{$r['rack_id']}' -> {$map[$r['rack_id']]} ✓\n";
        $fixed++;
    } else {
        $left[] = $r;
        echo "  batch {$r['id']}: '{$r['rack_id']}' -> GEEN match, overgeslagen\n";
    }
}
echo "\nOmgerekend: $fixed | Over: " . count($left) . "\n";
if ($left) echo "Controleer de 'over'-rijen handmatig (NULL zetten of juist id).\n";
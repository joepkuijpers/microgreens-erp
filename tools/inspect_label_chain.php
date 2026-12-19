<?php
// tools/inspect_label_chain.php — P-G8: welke verpakking hangt aan een gemengde batch?
// Run: $env:ERP_ENV="production"; php tools/inspect_label_chain.php
declare(strict_types=1);
require_once __DIR__ . '/../app/includes/config.php';
$db = db();
echo "DB: " . ERP_DB . "\n\n";

// 1. finished_inventory met batch + of die batch gemengd is
echo "=== finished_inventory -> batch -> aantal zaaipartijen ===\n";
$rows = $db->query("
    SELECT fi.id, fi.product_name, fi.production_batch_id,
           (SELECT COUNT(*) FROM batch_materials bm WHERE bm.batch_id = fi.production_batch_id) AS n_materials
    FROM finished_inventory fi
    ORDER BY fi.id
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $bid = $r['production_batch_id'] ?? 'NULL';
    $tag = $r['n_materials'] >= 2 ? 'GEMENGD' : ($r['n_materials'] == 1 ? 'enkel' : 'geen-materialen');
    echo "  fi.id={$r['id']}  batch=$bid  materialen={$r['n_materials']}  [$tag]  {$r['product_name']}\n";
}

// 2. verpakkingen en of ze aan een gemengde batch hangen
echo "\n=== packaging_units -> finished_inventory -> batch ===\n";
$pkgs = $db->query("
    SELECT pu.id, pu.package_code, fi.id AS fi_id, fi.production_batch_id,
           (SELECT COUNT(*) FROM batch_materials bm WHERE bm.batch_id = fi.production_batch_id) AS n_materials
    FROM packaging_units pu
    JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
    ORDER BY pu.id
")->fetchAll(PDO::FETCH_ASSOC);
if (!$pkgs) { echo "  (geen verpakkingen)\n"; }
foreach ($pkgs as $p) {
    $tag = $p['n_materials'] >= 2 ? 'GEMENGD' : ($p['n_materials'] == 1 ? 'enkel' : 'geen');
    echo "  pu.id={$p['id']} ({$p['package_code']})  fi={$p['fi_id']}  batch={$p['production_batch_id']}  [$tag]\n";
}

// 3. is er een verpakking die direct aan de gemengde batch 100000 hangt?
echo "\n=== verpakkingen aan gemengde batch 100000 ===\n";
$hit = $db->query("
    SELECT pu.id, pu.package_code FROM packaging_units pu
    JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
    WHERE fi.production_batch_id = 100000
")->fetchAll(PDO::FETCH_ASSOC);
if (!$hit) { echo "  (geen verpakking aan batch 100000)\n"; }
foreach ($hit as $h) { echo "  pu.id={$h['id']} ({$h['package_code']})\n"; }
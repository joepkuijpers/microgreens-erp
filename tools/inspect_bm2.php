<?php
// tools/inspect_bm2.php — waar verwijst inventory_id naartoe? (P-G9 diagnose 2)
// Run: $env:ERP_ENV="production"; php tools/inspect_bm2.php
declare(strict_types=1);
require_once __DIR__ . '/../app/includes/config.php';
$db = db();
echo "DB: " . ERP_DB . "\n\n";

echo "=== 8 rijen batch_materials ===\n";
$rows = $db->query("SELECT * FROM batch_materials")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    echo "  id={$r['id']} batch_id={$r['batch_id']} inventory_id={$r['inventory_id']} qty={$r['quantity_used']} ret=" . ($r['retention_until'] ?? 'NULL') . "\n";
}

// inventory_id matcht met welke tabel?
$ids = array_column($rows, 'inventory_id');
$ph  = implode(',', array_fill(0, count($ids), '?'));

$si = $db->prepare("SELECT COUNT(*) FROM seed_inventory WHERE id IN ($ph)");
$si->execute($ids);
echo "\nin inventory_id komt voor in seed_inventory: " . $si->fetchColumn() . " van " . count($ids) . "\n";

$fi = $db->prepare("SELECT COUNT(*) FROM finished_inventory WHERE id IN ($ph)");
$fi->execute($ids);
echo "in inventory_id komt voor in finished_inventory: " . $fi->fetchColumn() . " van " . count($ids) . "\n";

// batch_id matcht echt met production_batches?
$bids = array_column($rows, 'batch_id');
$ph2  = implode(',', array_fill(0, count($bids), '?'));
$pb = $db->prepare("SELECT COUNT(*) FROM production_batches WHERE id IN ($ph2)");
$pb->execute($bids);
echo "batch_id komt voor in production_batches: " . $pb->fetchColumn() . " van " . count($bids) . "\n";
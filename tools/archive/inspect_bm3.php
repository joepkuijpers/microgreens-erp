<?php
// tools/inspect_bm3.php — welke batch_id's bestaan niet? (P-G9 diagnose 3)
// Run: $env:ERP_ENV="production"; php tools/inspect_bm3.php
declare(strict_types=1);
require_once __DIR__ . '/../app/includes/config.php';
$db = db();
echo "DB: " . ERP_DB . "\n\n";

echo "=== batch_materials-rijen met onbestaande batch_id ===\n";
$sql = "SELECT bm.id, bm.batch_id, bm.inventory_id
        FROM batch_materials bm
        LEFT JOIN production_batches pb ON pb.id = bm.batch_id
        WHERE pb.id IS NULL";
$rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) { echo "  (geen verweesde rijen)\n"; }
foreach ($rows as $r) {
    echo "  bm.id={$r['id']}  batch_id={$r['batch_id']}  inventory_id={$r['inventory_id']}\n";
}

// is die inventory_id (zaaipartij) nog wel ergens in gebruik?
echo "\n=== check of de losse batch_id (3) in een andere tabel voorkomt ===\n";
foreach (['production_batches','finished_inventory','harvests'] as $t) {
    $ok = $db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='$t'")->fetchColumn();
    if ($ok) {
        $n = $db->query("SELECT COUNT(*) FROM $t WHERE id=3")->fetchColumn();
        echo "  id=3 in $t: $n\n";
    }
}
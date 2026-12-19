<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL . PHP_EOL;

// ---- Kies de batch: hoogste batch-id met materialen + verpakkingen ----
$batch = db()->query("
    SELECT pb.id, pb.batch_code, pb.status, pb.current_phase
    FROM production_batches pb
    WHERE pb.id IN (SELECT DISTINCT batch_id FROM batch_materials)
    ORDER BY pb.id DESC LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
if (!$batch) { die("Geen batch met batch_materials gevonden." . PHP_EOL); }
echo "=== TESTBATCH: id={$batch['id']} code={$batch['batch_code']} status={$batch['status']} fase={$batch['current_phase']} ===" . PHP_EOL . PHP_EOL;

// ---- FORWARD: batch -> zaaipartijen -> organic-status ----
echo "=== FORWARD RECALL: batch -> seed_lots ===" . PHP_EOL;
$fwd = db()->prepare("
    SELECT DISTINCT sl.id AS lot_id, sl.variety, sl.organic_status, sl.certificate_number, sl.certificate_valid_until,
       si.id AS seed_inv_id, bm.quantity_used
    FROM batch_materials bm
    JOIN seed_inventory si ON si.id = bm.inventory_id
    JOIN seed_lots sl ON sl.id = si.seed_lot_id
    WHERE bm.batch_id = ?
    ORDER BY sl.id
");
$fwd->execute([$batch['id']]);
$lots = $fwd->fetchAll(PDO::FETCH_ASSOC);
echo "  Zaaipartijen gekoppeld: " . count($lots) . (count($lots) > 1 ? "  (gemengde batch — domeinregel Optie B)" : "") . PHP_EOL;
foreach ($lots as $l) {
    echo "  lot {$l['lot_id']} | {$l['variety']} | {$l['organic_status']} | cert={$l['certificate_number']} (t/m {$l['certificate_valid_until']}) | gebruikt={$l['quantity_used']}" . PHP_EOL;
}

// ---- FORWARD: batch -> eindproduct -> verpakkingen ----
echo PHP_EOL . "=== FORWARD RECALL: batch -> finished_inventory -> packaging_units ===" . PHP_EOL;
$pk = db()->prepare("
    SELECT fi.id AS fi_id, fi.product_name, pu.id AS pu_id, pu.package_code, pu.status
    FROM finished_inventory fi
    LEFT JOIN packaging_units pu ON pu.finished_inventory_id = fi.id
    WHERE fi.production_batch_id = ?
");
$pk->execute([$batch['id']]);
$rows = $pk->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) {
    echo "  Geen eindproducten met production_batch_id = {$batch['id']} (049-restpunt: invoerproces vult de kolom niet altijd)." . PHP_EOL;
} else {
    foreach ($rows as $r) {
        echo "  fi {$r['fi_id']} ({$r['product_name']}) -> pu {$r['pu_id']} ({$r['package_code']}, {$r['status']})" . PHP_EOL;
    }
}

// ---- BIOLOGISCH-oordeel (val-door-design, zelfde regel als b11) ----
echo PHP_EOL . "=== BIOLOGISCH-OORDEEL (regel b11) ===" . PHP_EOL;
$bio = true; $reden = [];
foreach ($lots as $l) {
    if ($l['organic_status'] !== 'CERTIFIED') { $bio = false; $reden[] = "lot {$l['lot_id']}: status {$l['organic_status']}"; }
    elseif (empty($l['certificate_number']) || ($l['certificate_valid_until'] && $l['certificate_valid_until'] < date('Y-m-d'))) {
        $bio = false; $reden[] = "lot {$l['lot_id']}: certificaat afwezig of verlopen";
    }
}
echo $bio ? "  BIOLOGISCH: JA" . PHP_EOL : "  BIOLOGISCH: NEE — " . implode("; ", $reden) . PHP_EOL;

// ---- BACKWARD: van een verpakking terug naar de batch en loten ----
echo PHP_EOL . "=== BACKWARD RECALL: verpakking -> batch -> seed_lots ===" . PHP_EOL;
$pu = db()->query("
    SELECT pu.id, pu.package_code, fi.production_batch_id
    FROM packaging_units pu
    JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
    WHERE fi.production_batch_id IS NOT NULL
    ORDER BY pu.id DESC LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
if (!$pu) {
    echo "  Geen verpakking met batch-koppeling gevonden — BACKWARD niet testbaar met huidige data." . PHP_EOL;
} else {
    echo "  Start: pu {$pu['id']} ({$pu['package_code']}) -> batch {$pu['production_batch_id']}" . PHP_EOL;
    $bwd = db()->prepare("
        SELECT sl.id AS lot_id, sl.variety, sl.organic_status
        FROM batch_materials bm
        JOIN seed_inventory si ON si.id = bm.inventory_id
        JOIN seed_lots sl ON sl.id = si.seed_lot_id
        WHERE bm.batch_id = ?
    ");
    $bwd->execute([$pu['production_batch_id']]);
    foreach ($bwd->fetchAll(PDO::FETCH_ASSOC) as $l) {
        echo "  <- lot {$l['lot_id']} ({$l['variety']}, {$l['organic_status']})" . PHP_EOL;
    }
}

// ---- recall_events / recall_trace tabellen (066) aanwezig en inhoud ----
echo PHP_EOL . "=== RECALL-INFRA (066) ===" . PHP_EOL;
$re = db()->query("SELECT COUNT(*) FROM recall_events")->fetchColumn();
$rt = db()->query("SELECT COUNT(*) FROM recall_trace")->fetchColumn();
echo "  recall_events: {$re} rijen | recall_trace: {$rt} rijen" . PHP_EOL;
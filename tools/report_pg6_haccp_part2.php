<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL . PHP_EOL;

echo "=== FORMULECONTROLE batch_materials: retention_until = started_at + 24 mnd ===" . PHP_EOL;
$rows = db()->query("
    SELECT bm.id, bm.retention_until, pb.started_at,
           datetime(pb.started_at, '+24 months') AS expected
    FROM batch_materials bm
    JOIN production_batches pb ON pb.id = bm.batch_id
    WHERE bm.retention_until IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);
$ok = 0; $afw = 0;
foreach ($rows as $r) {
    if ($r['retention_until'] === $r['expected']) { $ok++; }
    else { $afw++; echo "  AFWIJKING: bm id={$r['id']} retention={$r['retention_until']} verwacht={$r['expected']} (batch started_at={$r['started_at']})" . PHP_EOL; }
}
echo "  Exact volgens formule: {$ok} | afwijkingen: {$afw} (verwacht: 0)" . PHP_EOL;

echo PHP_EOL . "=== FORMULECONTROLE production_batches: retention_until = started_at + 24 mnd? ===" . PHP_EOL;
// trigger trg_pb_retention_ins leest mogelijk ook started_at — controle beide varianten
$rows2 = db()->query("
    SELECT id, retention_until, started_at, created_at,
           datetime(started_at, '+24 months') AS exp_started,
           datetime(created_at, '+24 months') AS exp_created
    FROM production_batches WHERE retention_until IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);
$okS = 0; $okC = 0; $afw2 = 0;
foreach ($rows2 as $r) {
    if ($r['retention_until'] === $r['exp_started']) { $okS++; }
    elseif ($r['retention_until'] === $r['exp_created']) { $okC++; }
    else { $afw2++; echo "  AFWIJKING: batch id={$r['id']} retention={$r['retention_until']} exp_started={$r['exp_started']} exp_created={$r['exp_created']}" . PHP_EOL; }
}
echo "  volgens started_at+24mnd: {$okS} | volgens created_at+24mnd: {$okC} | overige afwijkingen: {$afw2}" . PHP_EOL;

echo PHP_EOL . "=== water_measurements + utility_logs: trigger-formule ===" . PHP_EOL;
foreach (['trg_wm_retention_ins', 'trg_ul_retention_ins'] as $tr) {
    $sql = db()->query("SELECT sql FROM sqlite_master WHERE type='trigger' AND name='{$tr}'")->fetchColumn();
    echo "  --- {$tr} ---" . PHP_EOL . "  " . str_replace("\n", "\n  ", $sql) . PHP_EOL;
}
<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL . PHP_EOL;

// ---- Tabellen met retention_until (HACCP-rettentie, R29/migratie 065) ----
echo "=== TABELEN MET retention_until ===" . PHP_EOL;
$haccp = [
    'batch_materials'      => 'retention_until',
    'production_batches'   => 'retention_until',
];
$found = [];
foreach (db()->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $t) {
    if (strpos($t['sql'], 'retention_until') !== false && !isset($haccp[$t['name']])) { $haccp[$t['name']] = 'retention_until'; }
}
foreach ($haccp as $t => $c) { echo "  - {$t}.{$c}" . PHP_EOL; }

echo PHP_EOL . "=== PER TABEL: totaal / actief / vervallen / geen_datum ===" . PHP_EOL;
printf("%-26s %8s %8s %10s %12s\n", "TABEL", "TOTAAL", "ACTIEF", "VERVALLEN", "GEEN_DATUM");
echo str_repeat("-", 70) . PHP_EOL;
foreach ($haccp as $t => $c) {
    $tot = db()->query("SELECT COUNT(*) FROM [{$t}]")->fetchColumn();
    $act = db()->query("SELECT COUNT(*) FROM [{$t}] WHERE [{$c}] IS NOT NULL AND [{$c}] >= date('now')")->fetchColumn();
    $ver = db()->query("SELECT COUNT(*) FROM [{$t}] WHERE [{$c}] IS NOT NULL AND [{$c}] < date('now')")->fetchColumn();
    $geen = db()->query("SELECT COUNT(*) FROM [{$t}] WHERE [{$c}] IS NULL")->fetchColumn();
    printf("%-26s %8d %8d %10d %12d\n", $t, $tot, $act, $ver, $geen);
}

echo PHP_EOL . "=== 24-MAANDEN-FORMULE (R29): retention_until = datum-event + 24 mnd ===" . PHP_EOL;
// Bewijs op batch_materials: elke niet-NULL retention_until moet >= created_at + 24 mnd minus kleine tolerantie
$bad = db()->query("
    SELECT bm.id, bm.retention_until, pb.started_at,
           date(pb.started_at, '+24 months') AS expected
    FROM batch_materials bm
    JOIN production_batches pb ON pb.id = bm.batch_id
    WHERE bm.retention_until IS NOT NULL
      AND bm.retention_until < date(pb.started_at, '+24 months')
")->fetchAll(PDO::FETCH_ASSOC);
echo "  batch_materials: rijen waar retention_until VÓÓR started_at+24mnd ligt: " . count($bad) . " (verwacht: 0)" . PHP_EOL;
foreach ($bad as $b) { echo "    afwijking: id={$b['id']} retention={$b['retention_until']} verwacht>= {$b['expected']}" . PHP_EOL; }
// en production_batches
$bad2 = db()->query("
    SELECT pb.id, pb.retention_until, pb.started_at,
           date(pb.started_at, '+24 months') AS expected
    FROM production_batches pb
    WHERE pb.retention_until IS NOT NULL
      AND pb.retention_until < date(pb.started_at, '+24 months')
")->fetchAll(PDO::FETCH_ASSOC);
echo "  production_batches: afwijkingen: " . count($bad2) . " (verwacht: 0 — tenzij testdata zonder datum-event)" . PHP_EOL;
foreach ($bad2 as $b) { echo "    afwijking: id={$b['id']} retention={$b['retention_until']} verwacht>= {$b['expected']}" . PHP_EOL; }
echo PHP_EOL . "=== TRIGGERS DIE retention_until VULLEN ===" . PHP_EOL;
foreach (db()->query("SELECT name, tbl_name FROM sqlite_master WHERE type='trigger' AND sql LIKE '%retention_until%'") as $tr) {
    echo "  - {$tr['name']} (op {$tr['tbl_name']})" . PHP_EOL;
}
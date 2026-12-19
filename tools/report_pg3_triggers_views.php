<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL . PHP_EOL;

// Alle triggers gegroepeerd per tabel
$rows = db()->query("SELECT tbl_name, name, sql FROM sqlite_master WHERE type='trigger' AND name NOT LIKE 'sqlite_%' ORDER BY tbl_name, name")->fetchAll(PDO::FETCH_ASSOC);
echo "=== TRIGGERS (" . count($rows) . ") gegroepeerd per referentietabel ===" . PHP_EOL;
$cur = null;
foreach ($rows as $r) {
    if ($r['tbl_name'] !== $cur) { $cur = $r['tbl_name']; echo PHP_EOL . "[{$cur}]" . PHP_EOL; }
    echo "  - " . $r['name'] . PHP_EOL;
}

// Fase-triggers: controle op oude tabelnaam (R76-herstel)
echo PHP_EOL . "=== FASE-TRIGGER-CONTROLE (R76) ===" . PHP_EOL;
$bad = db()->query("SELECT name, tbl_name FROM sqlite_master WHERE type='trigger' AND sql LIKE '%fdp_old_068%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Triggers met fdp_old_068 in body: " . count($bad) . " (verwacht: 0)" . PHP_EOL;
foreach ($bad as $b) { echo "  FOUT: {$b['name']} op {$b['tbl_name']}" . PHP_EOL; }
$fase = db()->query("SELECT COUNT(*) c FROM sqlite_master WHERE type='trigger' AND (tbl_name IN ('germination_records','labor_entries','sales','harvests','packaging_units'))")->fetchColumn();
echo "Triggers op de 5 fase-tabellen: {$fase} (verwacht: 15)" . PHP_EOL;

// Restanten-scan
echo PHP_EOL . "=== RESTANTEN-SCAN (_old_) ===" . PHP_EOL;
$old = db()->query("SELECT type, name FROM sqlite_master WHERE name LIKE '%_old_%' OR sql LIKE '%_old_068%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Restanten gevonden: " . count($old) . " (verwacht: 0)" . PHP_EOL;

// Views
echo PHP_EOL . "=== VIEWS ===" . PHP_EOL;
$views = db()->query("SELECT name, sql FROM sqlite_master WHERE type='view'")->fetchAll(PDO::FETCH_ASSOC);
foreach ($views as $v) { echo "- {$v['name']}" . PHP_EOL; echo "    " . $v['sql'] . PHP_EOL; }
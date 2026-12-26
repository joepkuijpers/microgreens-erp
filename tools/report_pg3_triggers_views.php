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
$totalTriggers = count($rows);

// Fase-triggers: controle op oude tabelnaam (R76-herstel)
echo PHP_EOL . "=== FASE-TRIGGER-CONTROLE (R76) ===" . PHP_EOL;
$bad = db()->query("SELECT name, tbl_name FROM sqlite_master WHERE type='trigger' AND sql LIKE '%fdp_old_068%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Triggers met fdp_old_068 in body: " . count($bad) . " (verwacht: 0)" . PHP_EOL;
foreach ($bad as $b) { echo "  FOUT: {$b['name']} op {$b['tbl_name']}" . PHP_EOL; }

// Fase-triggers op naam: trg_phase_<tabel>_<event> — 6 fase-tabellen x 3 (incl. freeze_dry_processes sinds 068/069)
$fase = db()->query("SELECT COUNT(*) c FROM sqlite_master WHERE type='trigger' AND name LIKE 'trg_phase_%'")->fetchColumn();
$expectedFase = 18;
echo "Fase-triggers (trg_phase_%): {$fase} (verwacht: $expectedFase)" . PHP_EOL;
$faseDrift = ($fase != $expectedFase);

// Restanten-scan: alleen echte dode referenties.
// - audit_events_old_archived: bewust restant, drop gepland via O1 — verwacht, geen afwijking.
// - 'OLD' in trigger-bodies (pseudotabel) en 'utility_thresholds' zijn bekende false positives.
$old = db()->query("SELECT type, name FROM sqlite_master
        WHERE (name LIKE '%\\_old\\_%' ESCAPE '\\' OR name LIKE '%\\_old')
          AND name NOT LIKE 'utility_thresholds'
          AND name NOT LIKE 'audit_events_old_archived'")->fetchAll(PDO::FETCH_ASSOC);
echo "Restanten gevonden: " . count($old) . " (verwacht: 0)" . PHP_EOL;
foreach ($old as $o) { echo "  - {$o['type']}: {$o['name']}" . PHP_EOL; }
$restantenCount = count($old);

// Views
echo PHP_EOL . "=== VIEWS ===" . PHP_EOL;
$views = db()->query("SELECT name, sql FROM sqlite_master WHERE type='view'")->fetchAll(PDO::FETCH_ASSOC);
foreach ($views as $v) { echo "- {$v['name']}" . PHP_EOL; echo "    " . $v['sql'] . PHP_EOL; }

// Exit-code voor de runner (O3): drift = fase-telling afwijkend, restanten, of fdp_old_068-restanten
exit((count($bad) > 0 || $faseDrift || $restantenCount > 0) ? 1 : 0);
<?php
// tools/067_rack_id_int.php — rack_id TEXT -> INTEGER (Scenario B)
// Bewezen op kopie: verwijdert + herstelt 23 triggers, 1 view, 1 index.
// Live-veilig via database_path.php. Back-up vooraan. DRAAI LAATST.
// Uitvoeren: $env:ERP_ENV="production"; php tools\067_rack_id_int.php

$dbPath = require __DIR__ . '/../config/database_path.php';
echo "DB: $dbPath\n";
if (!file_exists($dbPath)) { echo "FOUT: DB niet gevonden.\n"; exit(1); }

// ─── BACK-UP ───────────────────────────────────────────────────────
$backupDir = dirname($dbPath) . '/../backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
$backupFile = $backupDir . "/Live_pre_067_" . date('Ymd_His') . ".sqlite";
copy($dbPath, $backupFile);
echo "Back-up: $backupFile\n\n";

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ─── 0. Status ─────────────────────────────────────────────────────
$cols = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$names = array_column($cols, 'name');
$rowsBefore = (int)$db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'];
$cur = null;
foreach ($cols as $c) if ($c['name'] === 'rack_id') $cur = strtoupper($c['type']);
echo "Huidig rack_id-type: " . ($cur ?? 'ONTBREKEND') . "\n";
echo "Rijen voor rebuild: $rowsBefore\n";
if ($cur === 'INTEGER') { echo "Al INTEGER — niets te doen.\n"; exit(0); }

// ─── 1. Inventariseer ALLE afhankelijkheden ────────────────────────
$allTrigs = $db->query("SELECT name, tbl_name, sql FROM sqlite_master
    WHERE type='trigger' AND sql IS NOT NULL AND sql LIKE '%production_batches%'")->fetchAll(PDO::FETCH_ASSOC);
$allViews = $db->query("SELECT name, sql FROM sqlite_master
    WHERE type='view' AND sql IS NOT NULL AND sql LIKE '%production_batches%'")->fetchAll(PDO::FETCH_ASSOC);
$idxs = $db->query("SELECT sql FROM sqlite_master WHERE type='index' AND tbl_name='production_batches' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
echo "Triggers: " . count($allTrigs) . " | Views: " . count($allViews) . " | Indexen: " . count($idxs) . "\n";

$bad = (int)$db->query("SELECT COUNT(*) c FROM production_batches
    WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*'")->fetch(PDO::FETCH_ASSOC)['c'];
echo "Niet-numerieke rack_id (worden NULL): $bad\n";

// ─── 2. Nieuwe CREATE uit originele tekst ──────────────────────────
$orig = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='production_batches'")->fetch(PDO::FETCH_ASSOC)['sql'];
$newCreate = str_replace('CREATE TABLE production_batches', 'CREATE TABLE production_batches_new', $orig);
$newCreate = str_replace('rack_id TEXT', 'rack_id INTEGER', $newCreate);
if (strpos($newCreate, 'rack_id INTEGER') === false) { echo "FOUT: rack_id-vervanging mislukt.\n"; exit(1); }

$sel = [];
foreach ($names as $n) {
    $sel[] = $n === 'rack_id'
        ? "CASE WHEN rack_id GLOB '[0-9]*' THEN CAST(rack_id AS INTEGER) ELSE NULL END"
        : '"' . $n . '"';
}
$ins = "INSERT INTO production_batches_new SELECT " . implode(', ', $sel) . " FROM production_batches";

// ─── 3. Rebuild, stap-voor-stap, met rollback ──────────────────────
$db->exec("PRAGMA foreign_keys=OFF");
$db->exec("BEGIN");
$fail = null;
try {
    foreach ($allViews as $v) $db->exec('DROP VIEW IF EXISTS "' . $v['name'] . '"');
    foreach ($allTrigs as $t) $db->exec('DROP TRIGGER IF EXISTS "' . $t['name'] . '"');
    $db->exec($newCreate);
    $db->exec($ins);
    $db->exec("DROP TABLE production_batches");
    $db->exec("ALTER TABLE production_batches_new RENAME TO production_batches");
    foreach ($allTrigs as $t) $db->exec($t['sql']);
    foreach ($allViews as $v) $db->exec($v['sql']);
    foreach ($idxs as $x) $db->exec($x);
    $db->exec("COMMIT");
    echo "  ✓ rebuild + herstel uitgevoerd\n";
} catch (Throwable $e) {
    $db->exec("ROLLBACK");
    $db->exec("PRAGMA foreign_keys=ON");
    echo "\nFOUT — teruggedraaid, tabel ongewijzigd: " . $e->getMessage() . "\n";
    echo "Back-up staat in: $backupFile\n";
    exit(1);
}
$db->exec("PRAGMA foreign_keys=ON");

// ─── 4. Verificatie ────────────────────────────────────────────────
$problems = [];
$type = null;
foreach ($db->query("PRAGMA table_info(production_batches)") as $c)
    if ($c['name'] === 'rack_id') $type = strtoupper($c['type']);
echo "Nieuw rack_id-type: " . ($type ?? '?') . "\n";
if ($type !== 'INTEGER') $problems[] = "rack_id niet INTEGER ($type)";

$nowRows = (int)$db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'];
echo "Rijen: $nowRows (was $rowsBefore)\n";
if ($nowRows !== $rowsBefore) $problems[] = "rijtelling afwijkend";

$trigNow = (int)$db->query("SELECT COUNT(*) c FROM sqlite_master WHERE type='trigger' AND sql LIKE '%production_batches%'")->fetch(PDO::FETCH_ASSOC)['c'];
$viewNow = (int)$db->query("SELECT COUNT(*) c FROM sqlite_master WHERE type='view' AND sql LIKE '%production_batches%'")->fetch(PDO::FETCH_ASSOC)['c'];
echo "Triggers: $trigNow (was " . count($allTrigs) . ") | Views: $viewNow (was " . count($allViews) . ")\n";
if ($trigNow !== count($allTrigs)) $problems[] = "trigger-aantal afwijkend";
if ($viewNow !== count($allViews)) $problems[] = "view-aantal afwijkend";

$fk = $db->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "FK-schendingen: " . count($fk) . "\n";
if (count($fk) > 0) $problems[] = count($fk) . " FK-schending(en)";

if (!$problems) {
    $db->prepare("INSERT OR REPLACE INTO schema_migrations (version, description, status, applied_at)
        VALUES ('067','rack_id TEXT->INTEGER rebuild','applied',datetime('now'))")->execute();
    echo "\n067 ✓ applied in ledger.\n";
    echo "=== GO — rebuild geslaagd. Ga door met 062 -> 065 -> 066 -> 049. ===\n";
} else {
    echo "\n⚠ VERIFICATIE NIET GOED — 067 NIET in ledger:\n";
    foreach ($problems as $p) echo "  - $p\n";
    echo "Val terug op back-up: $backupFile\n";
}
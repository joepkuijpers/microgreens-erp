<?php
// tools/067_rack_id_int.php — rack_id TEXT -> INTEGER (Scenario B)
// Methode: originele CREATE TABLE overnemen, alleen rack_id TEXT -> INTEGER.
// Live-veilig via database_path.php. Transactie + rollback. DRAAI LAATST.
// Uitvoeren: $env:ERP_ENV="production"; php tools\067_rack_id_int.php

$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo "DB: $dbPath\n\n";

// ─── 0. Status ─────────────────────────────────────────────────────
$cols = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$rowsBefore = (int)$db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'];
$cur = null;
foreach ($cols as $c) if ($c['name'] === 'rack_id') $cur = strtoupper($c['type']);
echo "Huidig rack_id-type: " . ($cur ?? 'ONTBREKEND') . "\n";
echo "Rijen voor rebuild: $rowsBefore\n";
if ($cur === 'INTEGER') { echo "Al INTEGER — niets te doen.\n"; exit(0); }

// ─── 1. Behoud triggers + indexen ──────────────────────────────────
$trigs = $db->query("SELECT sql FROM sqlite_master WHERE type='trigger'
    AND tbl_name='production_batches' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
$idxs  = $db->query("SELECT sql FROM sqlite_master WHERE type='index'
    AND tbl_name='production_batches' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
echo "Triggers: " . count($trigs) . " | Indexen: " . count($idxs) . "\n";

// ─── 2. Niet-numerieke rack_id (worden NULL) ───────────────────────
$bad = $db->query("SELECT COUNT(*) c FROM production_batches
    WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*'")->fetch(PDO::FETCH_ASSOC)['c'];
echo "Niet-numerieke rack_id-waarden (worden NULL): $bad\n";
if ($bad > 0) echo "  LET OP: deze rijen verliezen hun rack-verwijzing.\n";

// ─── 3. Bouw nieuwe CREATE uit de ORIGINELE tekst ──────────────────
$orig = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='production_batches'")->fetch(PDO::FETCH_ASSOC)['sql'];
$newCreate = str_replace('CREATE TABLE production_batches', 'CREATE TABLE production_batches_new', $orig);
$newCreate = str_replace('rack_id TEXT', 'rack_id INTEGER', $newCreate);

// Sanity: moet rack_id INTEGER bevatten en nog steeds created_at met haakjes
if (strpos($newCreate, 'rack_id INTEGER') === false) {
    echo "FOUT: rack_id TEXT->INTEGER vervanging mislukt in de brontekst.\n";
    exit(1);
}
echo "Nieuwe CREATE opgebouwd uit originele tekst.\n";

$names = array_column($cols, 'name');

// ─── 4. Rebuild in transactie ──────────────────────────────────────
$db->exec("PRAGMA foreign_keys=OFF");
$db->exec("BEGIN");
try {
    $db->exec($newCreate);

    $sel = [];
    foreach ($names as $n) {
        $sel[] = $n === 'rack_id'
            ? "CASE WHEN rack_id GLOB '[0-9]*' THEN CAST(rack_id AS INTEGER) ELSE NULL END"
            : '"' . $n . '"';
    }
    $db->exec("INSERT INTO production_batches_new SELECT " . implode(', ', $sel) . " FROM production_batches");

    $db->exec("DROP TABLE production_batches");
    $db->exec("ALTER TABLE production_batches_new RENAME TO production_batches");

    foreach ($trigs as $s) $db->exec($s);
    foreach ($idxs  as $s) $db->exec($s);

    $db->exec("COMMIT");
} catch (Throwable $e) {
    $db->exec("ROLLBACK");
    $db->exec("PRAGMA foreign_keys=ON");
    echo "\nFOUT — teruggedraaid, tabel ongewijzigd: " . $e->getMessage() . "\n";
    exit(1);
}
$db->exec("PRAGMA foreign_keys=ON");

// ─── 5. Verificatie ────────────────────────────────────────────────
$problems = [];

$now = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$type = null;
foreach ($now as $c) if ($c['name'] === 'rack_id') $type = strtoupper($c['type']);
echo "Nieuw rack_id-type: " . ($type ?? 'ONTBREKEND') . "\n";
if ($type !== 'INTEGER') $problems[] = "rack_id is niet INTEGER ($type)";

$nowRows = (int)$db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'];
echo "Rijen na rebuild: $nowRows (was $rowsBefore)\n";
if ($nowRows !== $rowsBefore) $problems[] = "rijtelling afwijkend ($nowRows vs $rowsBefore)";

$trigNow = (int)$db->query("SELECT COUNT(*) c FROM sqlite_master
    WHERE type='trigger' AND tbl_name='production_batches'")->fetch(PDO::FETCH_ASSOC)['c'];
$idxNow  = (int)$db->query("SELECT COUNT(*) c FROM sqlite_master
    WHERE type='index' AND tbl_name='production_batches' AND sql IS NOT NULL")->fetch(PDO::FETCH_ASSOC)['c'];
echo "Triggers na rebuild: $trigNow (was " . count($trigs) . ")\n";
echo "Indexen na rebuild:  $idxNow (was " . count($idxs) . ")\n";
if ($trigNow !== count($trigs)) $problems[] = "trigger-aantal afwijkend ($trigNow vs " . count($trigs) . ")";
if ($idxNow  !== count($idxs))  $problems[] = "index-aantal afwijkend ($idxNow vs " . count($idxs) . ")";

$fk = $db->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "FK-schendingen: " . count($fk) . "\n";
if (count($fk) > 0) $problems[] = count($fk) . " FK-schending(en)";

if (!$problems) {
    $db->prepare("INSERT OR REPLACE INTO schema_migrations (version, description, status, applied_at)
        VALUES ('067','rack_id TEXT->INTEGER rebuild','applied',datetime('now'))")->execute();
    echo "\n067 ✓ applied in ledger.\n";
    echo "=== GO — rebuild geslaagd. Ga door met 062 -> 065 -> 066 -> 049. ===\n";
} else {
    echo "\n⚠ VERIFICATIE NIET GOED — 067 NIET in ledger gezet:\n";
    foreach ($problems as $p) echo "  - $p\n";
    echo "Val terug op de back-up in backups\\ en onderzoek.\n";
}
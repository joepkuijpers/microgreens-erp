<?php
// tools/live_update.php
// Live-bijwerkroutine. Draai op de productieserver met ERP_ENV=production:
//   set ERP_ENV=production
//   php tools\live_update.php

if (getenv('ERP_ENV') !== 'production') {
    echo "FOUT: ERP_ENV is niet 'production'. Huidige waarde: "
        . (getenv('ERP_ENV') ?: '(niet gezet)') . "\n";
    echo "Zet expliciet: set ERP_ENV=production (CLI) of SetEnv ERP_ENV production (Apache)\n";
    exit(1);
}

$dbPath = require __DIR__ . '/../config/database_path.php';
echo "DB-pad: $dbPath\n";
if (!file_exists($dbPath)) { echo "FOUT: DB-bestand niet gevonden.\n"; exit(1); }

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("PRAGMA foreign_keys=ON");

// ─── BACK-UP ───────────────────────────────────────────────────────
$backupDir = dirname($dbPath) . '/../backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
$backupFile = $backupDir . "/Live_pre_F_" . date('Ymd_His') . ".sqlite";
copy($dbPath, $backupFile);
echo "Back-up: $backupFile\n";

// ─── LEDGER ────────────────────────────────────────────────────────
$mx = $db->query("SELECT MAX(version) mx FROM schema_migrations")->fetch(PDO::FETCH_ASSOC)['mx'];
echo "Start MAX(version): $mx\n";

// ─── 049: finished_inventory.production_batch_id (FORWARD-recall) ──
$check049 = $db->prepare("SELECT status FROM schema_migrations WHERE version='049'");
$check049->execute();
$row049 = $check049->fetch(PDO::FETCH_ASSOC);
if ($row049 && $row049['status'] !== 'applied') {
    echo "\n--- 049: production_batch_id aanleggen ---\n";
    run_049($db);
    $db->prepare("UPDATE schema_migrations SET status='applied', applied_at=datetime('now') WHERE version='049'")->execute();
    echo "  049 ✓ toegepast\n";
} else {
    echo "\n049 al afgehandeld, overslaan.\n";
}

// ─── MIGRATIELIJST ─────────────────────────────────────────────────
$migrations = [
    '062' => 'Rack-laag: racks, rack_locations, trays-tabellen',
    '063' => 'Rack_id-bewakingstriggers + FASE D',
    '064' => 'R45 organic-gate: BEFORE-triggers seed_lots',
    '065' => 'R29 HACCP-retentie: retention_until + AFTER-triggers (4 tabellen)',
    '066' => 'R30 recall: recall_events + recall_trace',
    '067' => 'rack_id TEXT->INTEGER rebuild (contract-conform)',
];

$applied = []; $skipped = [];
foreach ($migrations as $ver => $desc) {
    $check = $db->prepare("SELECT status FROM schema_migrations WHERE version=?");
    $check->execute([$ver]);
    $row = $check->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['status'] === 'applied') { echo "  $ver — al toegepast\n"; $skipped[] = $ver; continue; }

    echo "  $ver — $desc\n";
    switch ($ver) {
        case '062': run_062($db); break;
        case '063': run_063($db); break;
        case '064': run_064($db); break;
        case '065': run_065($db); break;
        case '066': run_066($db); break;
        case '067': run_067($db); break;
    }
    $db->prepare("INSERT OR REPLACE INTO schema_migrations (version, description, status, applied_at) VALUES (?, ?, 'applied', datetime('now'))")
       ->execute([$ver, $desc]);
    $applied[] = $ver;
    echo "  $ver ✓\n";
}

// ─── RESULTAAT ─────────────────────────────────────────────────────
echo "\n=== RESULTAAT ===\n";
echo "Toegepast: "    . (count($applied) ? implode(', ', $applied) : '(geen)') . "\n";
echo "Overgeslagen: " . (count($skipped) ? implode(', ', $skipped) : '(geen)') . "\n";
echo "Nieuw MAX: " . $db->query("SELECT MAX(version) mx FROM schema_migrations")->fetch(PDO::FETCH_ASSOC)['mx'] . "\n";
echo "\nVolgende: browser-bewijs op Live (login -> B35 -> B36 -> operator 403).\n";

// ═══ MIGRATIE-FUNCTIES ════════════════════════════════════════════

function run_049(PDO $db) {
    $has = false;
    foreach ($db->query("PRAGMA table_info(finished_inventory)") as $c)
        if ($c['name'] === 'production_batch_id') { $has = true; break; }
    if (!$has) {
        $db->exec("ALTER TABLE finished_inventory ADD COLUMN production_batch_id INTEGER REFERENCES production_batches(id)");
        echo "    -> kolom toegevoegd\n";
    } else echo "    -> kolom bestaat al\n";
}

function run_062(PDO $db) {
    $db->exec("CREATE TABLE IF NOT EXISTS racks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL, capacity_trays INTEGER, location TEXT,
        status TEXT NOT NULL DEFAULT 'ACTIEF'
            CHECK(status IN ('ACTIEF','IN_ONDERHOUD','BUITEN_GEBRUIK')))");
    $db->exec("CREATE TABLE IF NOT EXISTS rack_locations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        rack_id INTEGER NOT NULL REFERENCES racks(id),
        shelf_number INTEGER, tray_position INTEGER, tray_type TEXT,
        is_active INTEGER DEFAULT 1, notes TEXT)");
    $db->exec("CREATE TABLE IF NOT EXISTS trays (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tray_code TEXT, rack_id INTEGER REFERENCES racks(id), status TEXT,
        created_at TEXT DEFAULT (datetime('now')), gn_profile_id INTEGER)");
    $has = false;
    foreach ($db->query("PRAGMA table_info(production_batches)") as $c)
        if ($c['name'] === 'rack_id') { $has = true; break; }
    if (!$has) $db->exec("ALTER TABLE production_batches ADD COLUMN rack_id INTEGER");
}

function run_063(PDO $db) {
    // TODO: plak de EXACTE trigger-SQL uit je Development-migratie 063 hier.
    echo "    [PLACEHOLDER] 063 rack_id-bewakingstriggers — vul in uit Development\n";
}

function run_064(PDO $db) {
    // TODO: plak trg_seed_lots_cert_ins + trg_seed_lots_na_ins uit Development 064.
    echo "    [PLACEHOLDER] 064 organic-gate triggers — vul in uit Development\n";
}

function run_065(PDO $db) {
    // TODO: retention_until ALTER + backfill + 4 AFTER-triggers uit Development 065.
    echo "    [PLACEHOLDER] 065 HACCP-retentie — vul in uit Development\n";
}

function run_066(PDO $db) {
    $db->exec("CREATE TABLE IF NOT EXISTS recall_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        event_code TEXT UNIQUE NOT NULL,
        initiated_at TEXT DEFAULT (datetime('now')),
        reason TEXT NOT NULL,
        status TEXT DEFAULT 'OPEN' CHECK(status IN ('OPEN','CONTAINED','CLOSED')),
        initiated_by INTEGER REFERENCES erp_users(id),
        closed_at TEXT, created_at TEXT DEFAULT (datetime('now')))");
    $db->exec("CREATE TABLE IF NOT EXISTS recall_trace (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        recall_event_id INTEGER NOT NULL REFERENCES recall_events(id),
        production_batch_id INTEGER NOT NULL REFERENCES production_batches(id),
        direction TEXT CHECK(direction IN ('BACKWARD','FORWARD')),
        trace_data TEXT, created_at TEXT DEFAULT (datetime('now')))");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_recall_trace_event ON recall_trace(recall_event_id, direction)");
}

// 067: rack_id TEXT->INTEGER, kolommen dynamisch uit PRAGMA (nooit gokken).
function run_067(PDO $db) {
    $cols = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
    $names = array_column($cols, 'name');
    $cur = null;
    foreach ($cols as $c) if ($c['name'] === 'rack_id') $cur = $c['type'];
    if (strtoupper($cur) === 'INTEGER') { echo "    -> rack_id is al INTEGER, niets te doen\n"; return; }

    // Behoud triggers + indexen (buiten de rebuild).
    $trigs = $db->query("SELECT sql FROM sqlite_master WHERE type='trigger' AND tbl_name='production_batches' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $idxs  = $db->query("SELECT sql FROM sqlite_master WHERE type='index'  AND tbl_name='production_batches' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    echo "    Triggers: " . count($trigs) . ", indexen: " . count($idxs) . "\n";

    $db->exec("PRAGMA foreign_keys=OFF");
    $db->exec("BEGIN");
    try {
        $defs = [];
        foreach ($cols as $c) {
            $n = $c['name']; $t = $c['type'] ?: 'TEXT';
            if ($n === 'rack_id') { $defs[] = '"rack_id" INTEGER'; continue; }   // geforceerd INTEGER
            $d = '"' . $n . '" ' . $t;
            if ((int)$c['notnull'] === 1 && (int)$c['pk'] !== 1) $d .= ' NOT NULL';
            if ($c['dflt_value'] !== null) $d .= ' DEFAULT ' . $c['dflt_value'];
            $defs[] = $d;
        }
        $db->exec("CREATE TABLE production_batches_new (" . implode(', ', $defs) . ")");
        $sel = [];
        foreach ($names as $n)
            $sel[] = $n === 'rack_id'
                ? "CASE WHEN rack_id GLOB '[0-9]*' THEN CAST(rack_id AS INTEGER) ELSE NULL END"
                : '"' . $n . '"';
        $db->exec("INSERT INTO production_batches_new SELECT " . implode(', ', $sel) . " FROM production_batches");
        $db->exec("DROP TABLE production_batches");
        $db->exec("ALTER TABLE production_batches_new RENAME TO production_batches");
        foreach ($trigs as $s) $db->exec($s);
        foreach ($idxs  as $s) $db->exec($s);
        $db->exec("COMMIT");
    } catch (Throwable $e) {
        $db->exec("ROLLBACK");
        $db->exec("PRAGMA foreign_keys=ON");
        echo "    FOUT bij rebuild, teruggedraaid: " . $e->getMessage() . "\n";
        throw $e;
    }
    $db->exec("PRAGMA foreign_keys=ON");
    echo "    -> rebuild voltooid, rack_id is nu INTEGER\n";
}
<?php
// tools/062_rack_organic.php — rack-laag (062) + rack_id-bewaking (063) + organic-gate (064)
// Live-veilig: gebruikt ERP_ENV-gestuurde database_path.php.
// IDMPOTEENT: alles IF NOT EXISTS, ALTER in try/catch.
// Uitvoeren: set ERP_ENV=production && php tools\062_rack_organic.php

$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=ON');
echo "DB: $dbPath\n\n";

// ─── 062 · rack-laag ───────────────────────────────────────────────
$db->exec("CREATE TABLE IF NOT EXISTS racks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    capacity_trays INTEGER DEFAULT 20,
    location TEXT,
    status TEXT NOT NULL DEFAULT 'ACTIEF')");
echo "racks ✓\n";

$db->exec("CREATE TABLE IF NOT EXISTS \"rack_locations\" (
    id INTEGER PRIMARY KEY,
    rack_id INTEGER NOT NULL,
    shelf_number INTEGER NOT NULL,
    tray_position INTEGER NOT NULL,
    tray_type TEXT,
    is_active INTEGER DEFAULT 0,
    notes TEXT,
    FOREIGN KEY (rack_id) REFERENCES racks(id))");
echo "rack_locations ✓\n";

$db->exec("CREATE TABLE IF NOT EXISTS trays (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tray_code TEXT UNIQUE,
    rack_id INTEGER,
    status TEXT DEFAULT 'EMPTY',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    gn_profile_id INTEGER,
    FOREIGN KEY(rack_id) REFERENCES racks(id))");
echo "trays ✓\n";

// production_batches.rack_id (bestaat al als TEXT op Development; op Live mogelijk afwezig)
try {
    $db->exec("ALTER TABLE production_batches ADD COLUMN rack_id TEXT");
    echo "production_batches.rack_id toegevoegd\n";
} catch (Throwable $e) {
    echo "production_batches.rack_id: bestaat al\n";
}

// ─── 063 · rack_id-bewaking (R11) ──────────────────────────────────
$db->exec("CREATE TRIGGER IF NOT EXISTS trg_pb_rack_id_valid
    BEFORE INSERT ON production_batches
    FOR EACH ROW
    WHEN NEW.rack_id IS NOT NULL AND NEW.rack_id NOT IN (SELECT id FROM racks)
    BEGIN SELECT RAISE(ABORT, 'rack_id bestaat niet in racks (R11-bewaking)'); END");

$db->exec("CREATE TRIGGER IF NOT EXISTS trg_pb_rack_id_valid_upd
    BEFORE UPDATE OF rack_id ON production_batches
    FOR EACH ROW
    WHEN NEW.rack_id IS NOT NULL AND NEW.rack_id NOT IN (SELECT id FROM racks)
    BEGIN SELECT RAISE(ABORT, 'rack_id bestaat niet in racks (R11-bewaking)'); END");
echo "rack_id-bewaking ✓\n";

// ─── 064 · organic-gate (R45) ──────────────────────────────────────
$db->exec("CREATE TRIGGER IF NOT EXISTS trg_seed_lots_cert_ins
    BEFORE INSERT ON seed_lots
    FOR EACH ROW WHEN NEW.organic_status = 'CERTIFIED'
             AND (NEW.certificate_number IS NULL OR NEW.certificate_valid_until IS NULL)
    BEGIN SELECT RAISE(ABORT,'CERTIFIED vereist certificate_number + certificate_valid_until'); END");

$db->exec("CREATE TRIGGER IF NOT EXISTS trg_seed_lots_na_ins
    BEFORE INSERT ON seed_lots
    FOR EACH ROW WHEN NEW.organic_status = 'NOT_AVAILABLE'
             AND (NEW.unavailable_reason IS NULL OR TRIM(NEW.unavailable_reason) = '')
    BEGIN SELECT RAISE(ABORT,'NOT_AVAILABLE vereist unavailable_reason'); END");
echo "organic-gate ✓\n";

echo "\n062+063+064 voltooid.\n";
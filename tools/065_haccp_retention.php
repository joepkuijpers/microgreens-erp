<?php
// migrations/065_haccp_retention.php — R29 HACCP-retentie
// Uitvoeren: php tools/migrate.php 065

$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=ON');

echo "=== Migratie 065: R29 HACCP-retentie ===\n\n";

// ─── 1. production_batches ───────────────────────────────────────────
// Heeft al archived_at; we voegen retention_until toe als aparte HACCP-kolom.
$cols = array_column($db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('retention_until', $cols)) {
    $db->exec("ALTER TABLE production_batches ADD COLUMN retention_until TEXT DEFAULT NULL");
    echo "production_batches: kolom retention_until toegevoegd\n";
    $db->exec("UPDATE production_batches SET retention_until = datetime(started_at, '+24 months') WHERE retention_until IS NULL");
    echo "  backfill: " . $db->query("SELECT changes()")->fetchColumn() . " rijen\n";
} else {
    echo "production_batches: retention_until bestaat al — overslaan\n";
}

// AFTER-trigger
$db->exec("CREATE TRIGGER IF NOT EXISTS trg_pb_retention_ins
    AFTER INSERT ON production_batches
    BEGIN
        UPDATE production_batches
        SET retention_until = datetime(NEW.started_at, '+24 months')
        WHERE id = NEW.id AND retention_until IS NULL;
    END");
echo "production_batches: trigger trg_pb_retention_ins OK\n\n";

// ─── 2. batch_materials ──────────────────────────────────────────────
// GEEN eigen datum-kolom — backfill via JOIN op production_batches.
$cols = array_column($db->query("PRAGMA table_info(batch_materials)")->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('retention_until', $cols)) {
    $db->exec("ALTER TABLE batch_materials ADD COLUMN retention_until TEXT DEFAULT NULL");
    echo "batch_materials: kolom retention_until toegevoegd\n";
    // Backfill via parent-batch datum
    $db->exec("UPDATE batch_materials SET retention_until = (
        SELECT datetime(pb.started_at, '+24 months')
        FROM production_batches pb
        WHERE pb.id = batch_materials.batch_id
    ) WHERE retention_until IS NULL");
    echo "  backfill: " . $db->query("SELECT changes()")->fetchColumn() . " rijen\n";
} else {
    echo "batch_materials: retention_until bestaat al — overslaan\n";
}

// AFTER-trigger met subquery naar parent
$db->exec("CREATE TRIGGER IF NOT EXISTS trg_bm_retention_ins
    AFTER INSERT ON batch_materials
    BEGIN
        UPDATE batch_materials
        SET retention_until = (
            SELECT datetime(pb.started_at, '+24 months')
            FROM production_batches pb
            WHERE pb.id = NEW.batch_id
        )
        WHERE id = NEW.id AND retention_until IS NULL;
    END");
echo "batch_materials: trigger trg_bm_retention_ins OK\n\n";

// ─── 3. water_measurements ───────────────────────────────────────────
$cols = array_column($db->query("PRAGMA table_info(water_measurements)")->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('retention_until', $cols)) {
    $db->exec("ALTER TABLE water_measurements ADD COLUMN retention_until TEXT DEFAULT NULL");
    echo "water_measurements: kolom retention_until toegevoegd\n";
    $db->exec("UPDATE water_measurements SET retention_until = datetime(log_date, '+24 months') WHERE retention_until IS NULL");
    echo "  backfill: " . $db->query("SELECT changes()")->fetchColumn() . " rijen\n";
} else {
    echo "water_measurements: retention_until bestaat al — overslaan\n";
}

$db->exec("CREATE TRIGGER IF NOT EXISTS trg_wm_retention_ins
    AFTER INSERT ON water_measurements
    BEGIN
        UPDATE water_measurements
        SET retention_until = datetime(NEW.log_date, '+24 months')
        WHERE id = NEW.id AND retention_until IS NULL;
    END");
echo "water_measurements: trigger trg_wm_retention_ins OK\n\n";

// ─── 4. utility_logs ─────────────────────────────────────────────────
$cols = array_column($db->query("PRAGMA table_info(utility_logs)")->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('retention_until', $cols)) {
    $db->exec("ALTER TABLE utility_logs ADD COLUMN retention_until TEXT DEFAULT NULL");
    echo "utility_logs: kolom retention_until toegevoegd\n";
    $db->exec("UPDATE utility_logs SET retention_until = datetime(log_date, '+24 months') WHERE retention_until IS NULL");
    echo "  backfill: " . $db->query("SELECT changes()")->fetchColumn() . " rijen\n";
} else {
    echo "utility_logs: retention_until bestaat al — overslaan\n";
}

$db->exec("CREATE TRIGGER IF NOT EXISTS trg_ul_retention_ins
    AFTER INSERT ON utility_logs
    BEGIN
        UPDATE utility_logs
        SET retention_until = datetime(NEW.log_date, '+24 months')
        WHERE id = NEW.id AND retention_until IS NULL;
    END");
echo "utility_logs: trigger trg_ul_retention_ins OK\n\n";

// ─── 5. Ledger ───────────────────────────────────────────────────────
$db->exec("INSERT INTO schema_migrations (version, description, status, applied_at)
    VALUES ('065', 'R29 HACCP-retentie: retention_until + backfill + AFTER-triggers op 4 tabellen', 'applied', datetime('now'))");
echo "Ledger: 065 applied\n";

echo "\n=== KLAAR ===\n";
<?php
/**
 * Migratie 053 - P-B4/P-B6 (keuze B) - R13/R15/R16
 * - production_batches.current_phase (1-7) toevoegen + backfill via B30-logica
 * - status begrenzen tot vaste set via trigger
 */
require_once __DIR__ . '/../../app/includes/config.php';
$db = new PDO('sqlite:' . ERP_DB);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = ON');

$db->exec('BEGIN TRANSACTION');

// 1. kolom current_phase
$cols = $db->query('PRAGMA table_info(production_batches)')->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('current_phase', $cols, true)) {
    $db->exec('ALTER TABLE production_batches ADD COLUMN current_phase INTEGER NOT NULL DEFAULT 1');
    echo "  kolom current_phase toegevoegd\n";
} else {
    echo "  kolom current_phase bestond al\n";
}

// 2. backfill - exacte B30-logica (van hoog naar laag)
$db->exec("
    UPDATE production_batches SET current_phase = (CASE
        WHEN (SELECT COUNT(*) FROM sales s WHERE s.batch_id = production_batches.id) > 0 THEN 7
        WHEN (SELECT COUNT(*) FROM packaging_units pu
                JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
                JOIN harvests h ON h.id = fi.harvest_id
                JOIN germination_records g ON g.id = h.germination_record_id
                WHERE g.production_batch_id = production_batches.id) > 0 THEN 6
        WHEN (SELECT COUNT(*) FROM freeze_dry_processes fdp
                JOIN production_outputs po ON po.id = fdp.production_output_id
                WHERE po.batch_id = production_batches.id) > 0 THEN 5
        WHEN (SELECT COUNT(*) FROM germination_records g
                JOIN harvests h ON h.germination_record_id = g.id
                WHERE g.production_batch_id = production_batches.id) > 0 THEN 4
        WHEN (SELECT COUNT(*) FROM labor_entries le
                WHERE le.production_batch_id = production_batches.id) > 0 THEN 3
        WHEN (SELECT COUNT(*) FROM germination_records g
                WHERE g.production_batch_id = production_batches.id) > 0 THEN 2
        ELSE 1 END)");
echo "  backfill current_phase uitgevoerd\n";

// 3. status begrenzen tot vaste set (NULL toegestaan)
$db->exec("
    CREATE TRIGGER IF NOT EXISTS trg_production_batches_status_set
    BEFORE INSERT ON production_batches
    FOR EACH ROW
    WHEN NEW.status IS NOT NULL
         AND NEW.status NOT IN ('ACTIEF','AFGEROND','GEANNULEERD','QUARANTINE')
    BEGIN
        SELECT RAISE(ABORT, 'R13-schending: status niet in vaste set (ACTIEF/AFGEROND/GEANNULEERD/QUARANTINE)');
    END");
$db->exec("
    CREATE TRIGGER IF NOT EXISTS trg_production_batches_status_set_upd
    BEFORE UPDATE ON production_batches
    FOR EACH ROW
    WHEN NEW.status IS NOT NULL
         AND NEW.status NOT IN ('ACTIEF','AFGEROND','GEANNULEERD','QUARANTINE')
    BEGIN
        SELECT RAISE(ABORT, 'R13-schending: status niet in vaste set (ACTIEF/AFGEROND/GEANNULEERD/QUARANTINE)');
    END");
echo "  status-triggers (vaste set) aangemaakt\n";

$db->exec('COMMIT');

$db->exec("INSERT OR IGNORE INTO schema_migrations (version, description, status, applied_at)
           VALUES ('053', 'P-B4/P-B6: current_phase kolom + status vaste set', 'applied', datetime('now'))");
echo "OK: 052 -> 053 toegepast\n";

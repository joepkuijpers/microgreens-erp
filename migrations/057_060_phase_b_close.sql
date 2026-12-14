PRAGMA foreign_keys = ON;

-- P-B5 (R14): current_phase herberekenen op huidige definitie
UPDATE production_batches
SET current_phase = CASE
    WHEN EXISTS (SELECT 1 FROM sales s WHERE s.batch_id = production_batches.id) THEN 7
    WHEN EXISTS (SELECT 1 FROM packaging_units pu
                 JOIN finished_inventory fi ON pu.finished_inventory_id = fi.id
                 JOIN harvests h ON fi.harvest_id = h.id
                 JOIN germination_records gr ON h.germination_record_id = gr.id
                 WHERE gr.production_batch_id = production_batches.id) THEN 6
    WHEN EXISTS (SELECT 1 FROM freeze_dry_processes fd WHERE fd.batch_id = production_batches.id) THEN 5
    WHEN EXISTS (SELECT 1 FROM harvests h
                 JOIN germination_records gr ON h.germination_record_id = gr.id
                 WHERE gr.production_batch_id = production_batches.id) THEN 4
    WHEN EXISTS (SELECT 1 FROM labor_entries le WHERE le.production_batch_id = production_batches.id) THEN 3
    WHEN EXISTS (SELECT 1 FROM germination_records gr WHERE gr.production_batch_id = production_batches.id) THEN 2
    ELSE 1
END;

INSERT OR IGNORE INTO schema_migrations (version, status, description)
VALUES ('057', 'applied', 'P-B5: current_phase herberekend op huidige definitie (R14)');

-- P-B7 (R16): Quarantaine-overgangsregels (alleen bij echte statuswijziging)
DROP TRIGGER IF EXISTS trg_production_batches_status_transition;
CREATE TRIGGER trg_production_batches_status_transition
BEFORE UPDATE OF status ON production_batches
FOR EACH ROW
WHEN OLD.status != NEW.status
BEGIN
    SELECT CASE
        WHEN OLD.status = 'QUARANTINE' AND NEW.status NOT IN ('AFGEROND', 'GEANNULEERD')
        THEN RAISE(ABORT, 'Uit QUARANTINE alleen overgang naar AFGEROND of GEANNULEERD toegestaan')
    END;
    SELECT CASE
        WHEN NEW.status = 'QUARANTINE' AND OLD.status != 'ACTIEF'
        THEN RAISE(ABORT, 'Naar QUARANTINE alleen overgang vanuit ACTIEF toegestaan')
    END;
    SELECT CASE
        WHEN OLD.status IN ('AFGEROND', 'GEANNULEERD') AND NEW.status != OLD.status
        THEN RAISE(ABORT, 'Definitieve status kan niet gewijzigd worden')
    END;
END;

INSERT OR IGNORE INTO schema_migrations (version, status, description)
VALUES ('058', 'applied', 'P-B7: Quarantaine-overgangsregels afgedwongen (R16)');

-- P-B8 (R17): Opbrengst-view (pad: batch -> kiem -> oogst -> finished_inventory -> verpakking)
DROP VIEW IF EXISTS v_batch_yield;
CREATE VIEW v_batch_yield AS
SELECT
    pb.id AS batch_id, pb.batch_code, pb.status, pb.current_phase, pb.planned_quantity,
    COUNT(DISTINCT h.id) AS harvest_count,
    COALESCE(SUM(h.weight_grams), 0) AS total_harvest_grams,
    COUNT(DISTINCT pu.id) AS packaging_count,
    COUNT(DISTINCT fi.id) AS finished_inventory_count,
    CASE WHEN pb.planned_quantity > 0
         THEN ROUND(COALESCE(SUM(h.weight_grams), 0) * 100.0 / pb.planned_quantity, 1)
         ELSE NULL END AS yield_pct
FROM production_batches pb
LEFT JOIN germination_records gr ON gr.production_batch_id = pb.id
LEFT JOIN harvests h ON h.germination_record_id = gr.id
LEFT JOIN finished_inventory fi ON fi.harvest_id = h.id
LEFT JOIN packaging_units pu ON pu.finished_inventory_id = fi.id
GROUP BY pb.id;

CREATE INDEX IF NOT EXISTS idx_germination_batch ON germination_records(production_batch_id);
CREATE INDEX IF NOT EXISTS idx_harvest_germination ON harvests(germination_record_id);

INSERT OR IGNORE INTO schema_migrations (version, status, description)
VALUES ('059', 'applied', 'P-B8: v_batch_yield view + indexes (R17)');

-- P-B11 (R24): Optimistic locking. row_version bumpt automatisch op app-updates.
ALTER TABLE production_batches ADD COLUMN row_version INTEGER DEFAULT 1;
UPDATE production_batches SET row_version = 1 WHERE row_version IS NULL;

DROP TRIGGER IF EXISTS trg_production_batches_version_bump;
CREATE TRIGGER trg_production_batches_version_bump
AFTER UPDATE OF notes, batch_code, status, planned_quantity, actual_quantity, rack_id, crop_id, tray_count, tray_type, expected_harvest_date, planned_sow_date, track_color ON production_batches
FOR EACH ROW
BEGIN
    UPDATE production_batches SET row_version = row_version + 1 WHERE id = NEW.id;
END;

INSERT OR IGNORE INTO schema_migrations (version, status, description)
VALUES ('060', 'applied', 'P-B11: optimistic locking row_version op production_batches (R24)');
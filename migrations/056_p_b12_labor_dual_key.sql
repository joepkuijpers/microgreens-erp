-- Migratie 056: P-B12 - labor_entries dual-key consistentieregel (R38)
-- batch_id (grow_batches) en production_batch_id (production_batches) mogen NIET beide ingevuld zijn.
CREATE TRIGGER IF NOT EXISTS trg_labor_dual_key_insert
BEFORE INSERT ON labor_entries
BEGIN
    SELECT CASE WHEN NEW.batch_id IS NOT NULL AND NEW.production_batch_id IS NOT NULL
        THEN RAISE(ABORT, 'labor_entries: batch_id en production_batch_id mogen niet beide zijn ingevuld (R38)')
    END;
END;

CREATE TRIGGER IF NOT EXISTS trg_labor_dual_key_update
BEFORE UPDATE ON labor_entries
BEGIN
    SELECT CASE WHEN NEW.batch_id IS NOT NULL AND NEW.production_batch_id IS NOT NULL
        THEN RAISE(ABORT, 'labor_entries: batch_id en production_batch_id mogen niet beide zijn ingevuld (R38)')
    END;
END;

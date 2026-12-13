-- 049: production_batch_id op finished_inventory (fase VERPAKT).
-- De andere drie fase-tabellen hebben al een batch-kolom (bewezen schema 30-11).
ALTER TABLE finished_inventory ADD COLUMN production_batch_id INTEGER;
CREATE INDEX IF NOT EXISTS idx_fininv_batch ON finished_inventory(production_batch_id);
-- 068: batch_materials — batch <-> zaaipartij (R69 / P-G9, Optie B)
-- Een batch = recept van 1..n zaaipartijen (gemengde batches: half radijs + half mosterd).
CREATE TABLE IF NOT EXISTS batch_materials (
    id           INTEGER PRIMARY KEY,
    batch_id     INTEGER NOT NULL REFERENCES production_batches(id) ON DELETE CASCADE,
    seed_lot_id  INTEGER NOT NULL REFERENCES seed_lots(id),
    grams        REAL    NOT NULL CHECK (grams > 0),
    created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_bm_batch ON batch_materials(batch_id);
CREATE INDEX IF NOT EXISTS idx_bm_lot   ON batch_materials(seed_lot_id);
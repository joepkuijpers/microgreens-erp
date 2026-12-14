-- Migratie 055: P-B10 - Unique constraints tegen dubbelklik-duplicaten (R23)
CREATE UNIQUE INDEX IF NOT EXISTS idx_harvests_germination_unique
    ON harvests(germination_record_id)
    WHERE germination_record_id IS NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS idx_sales_harvest_batch_unique
    ON sales(harvest_id, batch_id)
    WHERE harvest_id IS NOT NULL;

<?php
require_once __DIR__ . '/../../app/includes/config.php';

$db = new PDO('sqlite:' . ERP_DB);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = ON');

$db->exec('BEGIN TRANSACTION');

$db->exec("
    CREATE TRIGGER IF NOT EXISTS trg_sales_batch_harvest_insert
    BEFORE INSERT ON sales
    FOR EACH ROW
    WHEN NEW.harvest_id IS NOT NULL AND NEW.batch_id IS NOT NULL
    BEGIN
        SELECT RAISE(ABORT, 'R4-schending: sales.batch_id komt niet overeen met de batch van de harvest')
        WHERE NEW.batch_id != (
            SELECT gr.production_batch_id
            FROM harvests h
            JOIN germination_records gr ON gr.id = h.germination_record_id
            WHERE h.id = NEW.harvest_id
        );
    END
");

$db->exec("
    CREATE TRIGGER IF NOT EXISTS trg_sales_batch_harvest_update
    BEFORE UPDATE ON sales
    FOR EACH ROW
    WHEN NEW.harvest_id IS NOT NULL AND NEW.batch_id IS NOT NULL
    BEGIN
        SELECT RAISE(ABORT, 'R4-schending: sales.batch_id komt niet overeen met de batch van de harvest')
        WHERE NEW.batch_id != (
            SELECT gr.production_batch_id
            FROM harvests h
            JOIN germination_records gr ON gr.id = h.germination_record_id
            WHERE h.id = NEW.harvest_id
        );
    END
");

$db->exec('COMMIT');

$db->exec("INSERT INTO schema_migrations (version, description, applied_at)
           VALUES ('052', 'R4/P-B2: trigger sales batch-harvest consistentie', datetime('now'))");

echo "OK: 052 toegepast\n";

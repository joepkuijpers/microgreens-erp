<?php
require_once __DIR__ . '/app/db_connect.php';
$db->exec("CREATE TRIGGER IF NOT EXISTS trg_pb_rack_id_valid
    BEFORE INSERT ON production_batches
    FOR EACH ROW
    WHEN NEW.rack_id IS NOT NULL
         AND NEW.rack_id NOT IN (SELECT id FROM racks)
    BEGIN
        SELECT RAISE(ABORT, 'rack_id bestaat niet in racks (R11-bewaking)');
    END");
$db->exec("CREATE TRIGGER IF NOT EXISTS trg_pb_rack_id_valid_upd
    BEFORE UPDATE OF rack_id ON production_batches
    FOR EACH ROW
    WHEN NEW.rack_id IS NOT NULL
         AND NEW.rack_id NOT IN (SELECT id FROM racks)
    BEGIN
        SELECT RAISE(ABORT, 'rack_id bestaat niet in racks (R11-bewaking)');
    END");
echo "rack_id-bewakingstriggers geplaatst\n";
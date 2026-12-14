<?php
// migrate_r45.php — kolom + bewakingstriggers
require_once __DIR__ . '/app/db_connect.php';

$pad = $db->query("PRAGMA database_list")->fetch();
echo "DB: {$pad['file']}\n";

$db->beginTransaction();
try {
    $cols = array_column($db->query("PRAGMA table_info(seed_lots)")->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('unavailable_reason', $cols, true)) {
        $db->exec("ALTER TABLE seed_lots ADD COLUMN unavailable_reason TEXT");
        echo "+ kolom unavailable_reason\n";
    } else { echo "= kolom bestaat al\n"; }

    $db->exec("CREATE TRIGGER IF NOT EXISTS trg_seed_lots_cert_ins
        BEFORE INSERT ON seed_lots
        FOR EACH ROW WHEN NEW.organic_status='CERTIFIED'
                 AND (NEW.certificate_number IS NULL OR NEW.certificate_valid_until IS NULL)
        BEGIN SELECT RAISE(ABORT,'CERTIFIED vereist certificate_number + certificate_valid_until'); END");
    $db->exec("CREATE TRIGGER IF NOT EXISTS trg_seed_lots_na_ins
        BEFORE INSERT ON seed_lots
        FOR EACH ROW WHEN NEW.organic_status='NOT_AVAILABLE'
                 AND (NEW.unavailable_reason IS NULL OR TRIM(NEW.unavailable_reason)='')
        BEGIN SELECT RAISE(ABORT,'NOT_AVAILABLE vereist unavailable_reason'); END");
    echo "+ triggers\n";
    $db->commit();
    echo "✅ migratie klaar\n";
} catch (Exception $e) { $db->rollBack(); echo "❌ ".$e->getMessage()."\n"; exit(1); }
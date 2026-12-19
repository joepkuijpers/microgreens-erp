<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL;
echo "START migratie 073 — FK-herstel packaging_units + deliveries + customer_feedback (072-nasleep)" . PHP_EOL;

$pdo = db();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    $pdo->exec("PRAGMA foreign_keys=OFF");
    $pdo->beginTransaction();

    // ---- 0 · v_batch_yield bewaren en droppen ----
    $viewSql = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
    if ($viewSql === false || strpos($viewSql, '_old_') !== false) { throw new Exception("v_batch_yield al afwezig/geraakt — STOP"); }
    $pdo->exec("DROP VIEW IF EXISTS v_batch_yield");
    echo "  v_batch_yield bewaard en gedropt" . PHP_EOL;

    // ---- 1 · packaging_units ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'packaging_units' OR sql LIKE '%packaging_units%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='packaging_units'")->fetchColumn();
    $needle = 'REFERENCES "finished_inventory_old_072"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in packaging_units (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES finished_inventory(id)', $create);
    echo "  packaging_units: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE packaging_units RENAME TO packaging_units_old_073");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO packaging_units SELECT * FROM packaging_units_old_073");
    $n = $pdo->query("SELECT COUNT(*) FROM packaging_units_old_073")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM packaging_units")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling packaging_units: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE packaging_units_old_073");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  packaging_units gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 2 · deliveries ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'deliveries' OR sql LIKE '%deliveries%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='deliveries'")->fetchColumn();
    $needle = 'REFERENCES "sales_old_072"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in deliveries (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES sales(id)', $create);
    echo "  deliveries: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE deliveries RENAME TO deliveries_old_073");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO deliveries SELECT * FROM deliveries_old_073");
    $n = $pdo->query("SELECT COUNT(*) FROM deliveries_old_073")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM deliveries")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling deliveries: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE deliveries_old_073");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  deliveries gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 3 · customer_feedback ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'customer_feedback' OR sql LIKE '%customer_feedback%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='customer_feedback'")->fetchColumn();
    $needle = 'REFERENCES "sales_old_072"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in customer_feedback (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES sales(id)', $create);
    echo "  customer_feedback: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE customer_feedback RENAME TO customer_feedback_old_073");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO customer_feedback SELECT * FROM customer_feedback_old_073");
    $n = $pdo->query("SELECT COUNT(*) FROM customer_feedback_old_073")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM customer_feedback")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling customer_feedback: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE customer_feedback_old_073");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  customer_feedback gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 4 · v_batch_yield herstellen ----
    $pdo->exec($viewSql);
    $check = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
    if ($check === false || strpos($check, '_old_') !== false) { throw new Exception("v_batch_yield herstel mislukt — STOP"); }
    echo "  v_batch_yield hersteld met originele tekst" . PHP_EOL;

    // ---- 5 · Registratie ----
    $pdo->prepare("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES ('073', 'P-G4 FK-herstel nasleep 072: packaging_units.finished_inventory_id, deliveries.sale_id, customer_feedback.sale_id hersteld', 'applied', datetime('now'))")->execute();
    echo "  schema_migrations: 073 geregistreerd" . PHP_EOL;

    $pdo->commit();
    echo "COMMIT OK" . PHP_EOL;
} catch (Exception $e) {
    $pdo->rollBack();
    echo "ROLLBACK: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
$pdo->exec("PRAGMA foreign_keys=ON");

// ---- 6 · Verificatie met volledige details ----
echo PHP_EOL . "=== VERIFICATIE ===" . PHP_EOL;
$vio = $pdo->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "foreign_key_check schendingen: " . count($vio) . " (verwacht: 0)" . PHP_EOL;
foreach ($vio as $v) { echo "  kind={$v['table']} rowid={$v['rowid']} ouder={$v['parent']}" . PHP_EOL; }
$vsql2 = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
echo "v_batch_yield aanwezig: " . ($vsql2 !== false && strpos($vsql2, '_old_') === false ? "JA, schoon" : "NEE") . PHP_EOL;
$rest = $pdo->query("SELECT type, name FROM sqlite_master WHERE name LIKE '%_old_07%' OR sql LIKE '%_old_07%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Restanten: " . count($rest) . " (verwacht: 0 — audit_events_old uitgezonderd en apart besluit)" . PHP_EOL;
foreach ($rest as $r) { echo "  RESTANT: [{$r['type']}] {$r['name']}" . PHP_EOL; }
<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL;
echo "START migratie 072 — FK-herstel finished_inventory + sales (071-nasleep)" . PHP_EOL;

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

    // ---- 1 · finished_inventory: FK harvest_id -> harvests_old_071 herstellen ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'finished_inventory' OR sql LIKE '%finished_inventory%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='finished_inventory'")->fetchColumn();
    $needle = 'REFERENCES "harvests_old_071"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in finished_inventory (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES harvests(id)', $create);
    echo "  finished_inventory: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE finished_inventory RENAME TO finished_inventory_old_072");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO finished_inventory SELECT * FROM finished_inventory_old_072");
    $n = $pdo->query("SELECT COUNT(*) FROM finished_inventory_old_072")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM finished_inventory")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling finished_inventory: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE finished_inventory_old_072");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  finished_inventory gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 2 · sales: FK harvest_id -> harvests_old_071 herstellen ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'sales' OR sql LIKE '%sales%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='sales'")->fetchColumn();
    $needle = 'REFERENCES "harvests_old_071"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in sales (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES harvests(id)', $create);
    echo "  sales: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE sales RENAME TO sales_old_072");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO sales SELECT * FROM sales_old_072");
    $n = $pdo->query("SELECT COUNT(*) FROM sales_old_072")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM sales")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling sales: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE sales_old_072");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  sales gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 3 · v_batch_yield herstellen ----
    $pdo->exec($viewSql);
    $check = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
    if ($check === false || strpos($check, '_old_') !== false) { throw new Exception("v_batch_yield herstel mislukt — STOP"); }
    echo "  v_batch_yield hersteld met originele tekst" . PHP_EOL;

    // ---- 4 · Registratie ----
    $pdo->prepare("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES ('072', 'P-G4 FK-herstel nasleep 071: finished_inventory.harvest_id + sales.harvest_id -> harvests', 'applied', datetime('now'))")->execute();
    echo "  schema_migrations: 072 geregistreerd" . PHP_EOL;

    $pdo->commit();
    echo "COMMIT OK" . PHP_EOL;
} catch (Exception $e) {
    $pdo->rollBack();
    echo "ROLLBACK: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
$pdo->exec("PRAGMA foreign_keys=ON");

// ---- 5 · Verificatie met volledige details ----
echo PHP_EOL . "=== VERIFICATIE ===" . PHP_EOL;
$vio = $pdo->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "foreign_key_check schendingen: " . count($vio) . " (verwacht: 0)" . PHP_EOL;
foreach ($vio as $v) { echo "  kind={$v['table']} rowid={$v['rowid']} ouder={$v['parent']}" . PHP_EOL; }
$vsql2 = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
echo "v_batch_yield aanwezig: " . ($vsql2 !== false && strpos($vsql2, '_old_') === false ? "JA, schoon" : "NEE") . PHP_EOL;
$rest = $pdo->query("SELECT type, name FROM sqlite_master WHERE name LIKE '%_old_070%' OR name LIKE '%_old_071%' OR name LIKE '%_old_072%' OR sql LIKE '%_old_069%' OR sql LIKE '%_old_070%' OR sql LIKE '%_old_071%' OR sql LIKE '%_old_072%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Restanten: " . count($rest) . " (verwacht: 0)" . PHP_EOL;
foreach ($rest as $r) { echo "  RESTANT: [{$r['type']}] {$r['name']}" . PHP_EOL; }
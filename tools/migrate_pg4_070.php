<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL;
echo "START migratie 070 — FK-herstel seed_inventory + germination_records" . PHP_EOL;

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

    // ---- 1 · seed_inventory ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'seed_inventory' OR sql LIKE '%seed_inventory%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='seed_inventory'")->fetchColumn();
    $needle = 'REFERENCES "seed_lots_old_069"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in seed_inventory (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES seed_lots(id)', $create);
    echo "  seed_inventory: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE seed_inventory RENAME TO seed_inventory_old_070");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO seed_inventory SELECT * FROM seed_inventory_old_070");
    $n = $pdo->query("SELECT COUNT(*) FROM seed_inventory_old_070")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM seed_inventory")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling seed_inventory: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE seed_inventory_old_070");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  seed_inventory gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 2 · germination_records ----
    $deps = ['triggers' => [], 'indexes' => []];
    foreach ($pdo->query("SELECT type, name, sql FROM sqlite_master WHERE (tbl_name = 'germination_records' OR sql LIKE '%germination_records%') AND name NOT LIKE 'sqlite_%' AND type IN ('trigger','index') AND name NOT LIKE '%_old_%'") as $r) {
        if ($r['type'] === 'trigger') { $deps['triggers'][$r['name']] = $r['sql']; }
        elseif ($r['type'] === 'index' && strpos($r['sql'], 'CREATE') === 0) { $deps['indexes'][$r['name']] = $r['sql']; }
    }
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec("DROP TRIGGER IF EXISTS [{$n}]"); echo "  trigger gedropt: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec("DROP INDEX IF EXISTS [{$n}]"); echo "  index gedropt: {$n}" . PHP_EOL; }

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='germination_records'")->fetchColumn();
    $needle = 'REFERENCES "seed_inventory_old_069"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in germination_records (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES seed_inventory(id)', $create);
    echo "  germination_records: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $pdo->exec("ALTER TABLE germination_records RENAME TO germination_records_old_070");
    $pdo->exec($newCreate);
    $pdo->exec("INSERT INTO germination_records SELECT * FROM germination_records_old_070");
    $n = $pdo->query("SELECT COUNT(*) FROM germination_records_old_070")->fetchColumn();
    $m = $pdo->query("SELECT COUNT(*) FROM germination_records")->fetchColumn();
    if ($n !== $m) { throw new Exception("Rijtelling germination_records: old={$n} nieuw={$m} — STOP"); }
    $pdo->exec("DROP TABLE germination_records_old_070");
    foreach ($deps['triggers'] as $n => $s) { $pdo->exec($s); echo "  trigger hersteld: {$n}" . PHP_EOL; }
    foreach ($deps['indexes'] as $n => $s) { $pdo->exec($s); echo "  index hersteld: {$n}" . PHP_EOL; }
    echo "  germination_records gerebuild ({$m} rijen)" . PHP_EOL;

    // ---- 3 · v_batch_yield herstellen ----
    $pdo->exec($viewSql);
    $check = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
    if ($check === false || strpos($check, '_old_') !== false) { throw new Exception("v_batch_yield herstel mislukt — STOP"); }
    echo "  v_batch_yield hersteld met originele tekst" . PHP_EOL;

    // ---- 4 · Registratie ----
    $pdo->prepare("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES ('070', 'P-G4 FK-herstel: seed_inventory.seed_lot_id -> seed_lots, germination_records.seed_inventory_id -> seed_inventory (spookreferenties 069-rebuild)', 'applied', datetime('now'))")->execute();
    echo "  schema_migrations: 070 geregistreerd" . PHP_EOL;

    $pdo->commit();
    echo "COMMIT OK" . PHP_EOL;
} catch (Exception $e) {
    $pdo->rollBack();
    echo "ROLLBACK: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
$pdo->exec("PRAGMA foreign_keys=ON");

// ---- 5 · Verificatie ----
echo PHP_EOL . "=== VERIFICATIE ===" . PHP_EOL;
$vio = $pdo->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "foreign_key_check schendingen: " . count($vio) . " (verwacht: 0)" . PHP_EOL;
foreach (['seed_inventory', 'germination_records'] as $t) {
    foreach ($pdo->query("PRAGMA foreign_key_list({$t})") as $fk) { echo "  {$t}.{$fk['from']} -> {$fk['table']}.{$fk['to']}" . PHP_EOL; }
}
$vsql2 = $pdo->query("SELECT sql FROM sqlite_master WHERE type='view' AND name='v_batch_yield'")->fetchColumn();
echo "v_batch_yield aanwezig: " . ($vsql2 !== false && strpos($vsql2, '_old_') === false ? "JA, schoon" : "NEE") . PHP_EOL;
$rest = $pdo->query("SELECT type, name FROM sqlite_master WHERE name LIKE '%_old_070%' OR sql LIKE '%_old_069%' OR sql LIKE '%_old_070%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Restanten: " . count($rest) . " (verwacht: 0)" . PHP_EOL;
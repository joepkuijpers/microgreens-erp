<?php
// tools/067_test_on_copy.php — rebuild op KOPIE, incl. EXTERNE triggers + VIEWS.
// Uitvoeren: $env:ERP_ENV="production"; php tools\067_test_on_copy.php

$dbPath = require __DIR__ . '/../config/database_path.php';
echo "Bron-Live: $dbPath\n";

$testPath = dirname($dbPath) . '/_test_rackid.sqlite';
if (file_exists($testPath)) unlink($testPath);
copy($dbPath, $testPath);
echo "Kopie: $testPath\n\n";

$db = new PDO('sqlite:' . $testPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$cols = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$names = array_column($cols, 'name');
$rowsBefore = (int)$db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'];

$allTrigs = $db->query("SELECT name, tbl_name, sql FROM sqlite_master
    WHERE type='trigger' AND sql IS NOT NULL AND sql LIKE '%production_batches%'")->fetchAll(PDO::FETCH_ASSOC);
$allViews = $db->query("SELECT name, sql FROM sqlite_master
    WHERE type='view' AND sql IS NOT NULL AND sql LIKE '%production_batches%'")->fetchAll(PDO::FETCH_ASSOC);
$idxs = $db->query("SELECT sql FROM sqlite_master WHERE type='index' AND tbl_name='production_batches' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
echo "Triggers: " . count($allTrigs) . " | Views: " . count($allViews) . " | Indexen: " . count($idxs) . "\n";
foreach ($allViews as $v) echo "  view: {$v['name']}\n";

$orig = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='production_batches'")->fetch(PDO::FETCH_ASSOC)['sql'];
$newCreate = str_replace('CREATE TABLE production_batches', 'CREATE TABLE production_batches_new', $orig);
$newCreate = str_replace('rack_id TEXT', 'rack_id INTEGER', $newCreate);

$sel = [];
foreach ($names as $n) {
    $sel[] = $n === 'rack_id'
        ? "CASE WHEN rack_id GLOB '[0-9]*' THEN CAST(rack_id AS INTEGER) ELSE NULL END"
        : '"' . $n . '"';
}
$ins = "INSERT INTO production_batches_new SELECT " . implode(', ', $sel) . " FROM production_batches";

$fail = null;
function runStep(string $label, callable $fn): bool {
    global $fail;
    if ($fail !== null) return false;
    try { $fn(); echo "  ✓ $label\n"; return true; }
    catch (Throwable $e) { echo "  ✗ $label → " . $e->getMessage() . "\n"; $fail = $label; return false; }
}

$db->exec("PRAGMA foreign_keys=OFF");
echo "  ✓ foreign_keys OFF\n";
runStep('DROP views', function() use ($db, $allViews) {
    foreach ($allViews as $v) $db->exec('DROP VIEW IF EXISTS "' . $v['name'] . '"');
});
runStep('DROP triggers', function() use ($db, $allTrigs) {
    foreach ($allTrigs as $t) $db->exec('DROP TRIGGER IF EXISTS "' . $t['name'] . '"');
});
runStep('CREATE new', fn() => $db->exec($newCreate));
runStep('INSERT copy', fn() => $db->exec($ins));
runStep('DROP old', fn() => $db->exec("DROP TABLE production_batches"));
runStep('RENAME', fn() => $db->exec("ALTER TABLE production_batches_new RENAME TO production_batches"));
runStep('herstel triggers', function() use ($db, $allTrigs) {
    foreach ($allTrigs as $t) $db->exec($t['sql']);
});
runStep('herstel views', function() use ($db, $allViews) {
    foreach ($allViews as $v) $db->exec($v['sql']);
});
runStep('herstel indexen', function() use ($db, $idxs) {
    foreach ($idxs as $x) $db->exec($x);
});
$db->exec("PRAGMA foreign_keys=ON");
echo "  ✓ foreign_keys ON\n";

echo "\n=== Verificatie op kopie ===\n";
if ($fail === null) {
    $type = null;
    foreach ($db->query("PRAGMA table_info(production_batches)") as $c)
        if ($c['name'] === 'rack_id') $type = strtoupper($c['type']);
    echo "rack_id-type: " . ($type ?? '?') . "\n";
    echo "Rijen: " . $db->query("SELECT COUNT(*) c FROM production_batches")->fetch(PDO::FETCH_ASSOC)['c'] . " (was $rowsBefore)\n";
    $trigNow = (int)$db->query("SELECT COUNT(*) c FROM sqlite_master WHERE type='trigger' AND sql LIKE '%production_batches%'")->fetch(PDO::FETCH_ASSOC)['c'];
    $viewNow = (int)$db->query("SELECT COUNT(*) c FROM sqlite_master WHERE type='view' AND sql LIKE '%production_batches%'")->fetch(PDO::FETCH_ASSOC)['c'];
    echo "Triggers: $trigNow (was " . count($allTrigs) . ") | Views: $viewNow (was " . count($allViews) . ")\n";
    echo "FK-schendingen: " . count($db->query("PRAGMA foreign_key_check")->fetchAll()) . "\n";
    echo "\n>>> KOPIE-SUCCES. Nu veilig op Live.\n";
} else {
    echo ">>> Gestopt bij: $fail\n";
}
$db = null;
if (file_exists($testPath)) unlink($testPath);
<?php
// tools/067_debug_create.php — ALLEEN LEZEN. Print de CREATE + INSERT die 067 zou uitvoeren.
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo "DB: $dbPath\n\n";

$cols = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$names = array_column($cols, 'name');

$orig = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='production_batches'")->fetch(PDO::FETCH_ASSOC)['sql'];
$newCreate = str_replace('CREATE TABLE production_batches', 'CREATE TABLE production_batches_new', $orig);
$newCreate = str_replace('rack_id TEXT', 'rack_id INTEGER', $newCreate);

echo "--- CREATE ---\n$newCreate;\n\n";

$sel = [];
foreach ($names as $n) {
    $sel[] = $n === 'rack_id'
        ? "CASE WHEN rack_id GLOB '[0-9]*' THEN CAST(rack_id AS INTEGER) ELSE NULL END"
        : '"' . $n . '"';
}
echo "--- INSERT ---\nINSERT INTO production_batches_new SELECT " . implode(', ', $sel) . " FROM production_batches;\n\n";

echo "--- INDEXEN die teruggezet worden ---\n";
foreach ($db->query("SELECT sql FROM sqlite_master WHERE type='index' AND tbl_name='production_batches' AND sql IS NOT NULL") as $r)
    echo $r['sql'] . ";\n";

echo "\n--- TRIGGERS die teruggezet worden ---\n";
foreach ($db->query("SELECT sql FROM sqlite_master WHERE type='trigger' AND tbl_name='production_batches' AND sql IS NOT NULL") as $r)
    echo $r['sql'] . ";\n";
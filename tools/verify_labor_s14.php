<?php
$path = __DIR__ . '/../database/MicrogreensERP_Live.sqlite';
$db = new PDO('sqlite:' . $path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Kolommen van labor_entries
echo "Kolommen labor_entries:" . PHP_EOL;
foreach ($db->query("PRAGMA table_info(labor_entries)") as $c) {
    echo "  " . $c['name'] . " (" . $c['type'] . ")" . PHP_EOL;
}

// FK-lijst van labor_entries
echo PHP_EOL . "FK's labor_entries:" . PHP_EOL;
$fks = $db->query("PRAGMA foreign_key_list(labor_entries)")->fetchAll(PDO::FETCH_ASSOC);
echo count($fks) === 0 ? "  (geen)" : "";
foreach ($fks as $f) {
    echo "  {$f['table']}: {$f['from']} -> {$f['to']}" . PHP_EOL;
}
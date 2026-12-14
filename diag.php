<?php
require_once __DIR__ . '/app/db_connect.php';
foreach (['production_outputs','products','freeze_dry_machines'] as $t) {
    echo "=== $t ===\n";
    foreach ($db->query("PRAGMA table_info($t)")->fetchAll() as $c)
        echo "  {$c['name']} ({$c['type']})\n";
    echo "\n";
}
echo "=== products (eerste 5) ===\n";
foreach ($db->query("SELECT * FROM products LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) as $r)
    echo json_encode(array_filter($r,'is_string',ARRAY_FILTER_USE_KEY))."\n";
echo "\n=== freeze_dry_machines ===\n";
foreach ($db->query("SELECT * FROM freeze_dry_machines")->fetchAll(PDO::FETCH_ASSOC) as $r)
    echo json_encode(array_filter($r,'is_string',ARRAY_FILTER_USE_KEY))."\n";
<?php // tools/ledger_show.php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== 056 t/m 066 ===\n";
foreach ($db->query("SELECT version, status, description FROM schema_migrations
                     WHERE version >= '056' ORDER BY version") as $r) {
    printf("%s  %-9s %s\n", $r['version'], $r['status'], $r['description']);
}
echo "\nHoogste: " . $db->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn() . "\n";
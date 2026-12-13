<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== structuur schema_migrations ===\n";
$cols = $db->query("PRAGMA table_info(schema_migrations)")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $c) {
    printf("%-18s %-12s notnull=%d default=%s\n",
        $c['name'], $c['type'], $c['notnull'], $c['dflt_value'] ?? 'NULL');
}

echo "\n=== bestaande rijen (laatste 12) ===\n";
$rows = $db->query("SELECT * FROM schema_migrations ORDER BY version DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) { echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"; }

echo "\n=== hoogste versie ===\n";
echo $db->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn() . "\n";

echo "\n=== recall-tabellen aanwezig? ===\n";
$t = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'recall%'")->fetchAll(PDO::FETCH_COLUMN);
print_r($t);
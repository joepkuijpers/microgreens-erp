<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== alles >= 049, gesorteerd op datum ===\n";
foreach ($db->query("SELECT version, status, applied_at FROM schema_migrations
                     WHERE version >= '049' ORDER BY applied_at DESC, version") as $r) {
    printf("%s  %-9s %s\n", $r['version'], $r['status'], $r['applied_at'] ?? 'NULL');
}
echo "\nTotaal rijen: " . $db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn() . "\n";
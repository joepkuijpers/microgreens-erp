<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$db->exec("INSERT OR IGNORE INTO schema_migrations (version, status)
           VALUES ('066', 'applied')");

echo "Ledger: 066 → applied\n";

// Verificatie
$row = $db->query("SELECT version, status FROM schema_migrations WHERE version='066'")->fetch(PDO::FETCH_ASSOC);
print_r($row);
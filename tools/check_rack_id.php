<?php
// tools/check_rack_id.php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== PRAGMA table_info(production_batches) — rack_id ===\n";
$stmt = $db->query("PRAGMA table_info(production_batches)");
foreach ($stmt as $row) {
    if ($row['name'] === 'rack_id') {
        echo "  type: {$row['type']}\n";
        echo "  notnull: {$row['notnull']}\n";
        echo "  dflt_value: " . ($row['dflt_value'] ?? 'NULL') . "\n";
    }
}

echo "\n=== PRAGMA table_info(finished_inventory) — production_batch_id ===\n";
$stmt = $db->query("PRAGMA table_info(finished_inventory)");
$has = false;
foreach ($stmt as $row) {
    if ($row['name'] === 'production_batch_id') {
        $has = true;
        echo "  type: {$row['type']}\n";
        echo "  notnull: {$row['notnull']}\n";
    }
}
if (!$has) echo "  → kolom BESTAAT NIET\n";

echo "\n=== schema_migrations versie 049 ===\n";
$stmt = $db->prepare("SELECT version, description, status, applied_at FROM schema_migrations WHERE version = '049'");
$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row) {
    echo "  status: {$row['status']}\n";
    echo "  applied_at: " . ($row['applied_at'] ?? 'NULL') . "\n";
    echo "  description: {$row['description']}\n";
} else {
    echo "  → geen rij gevonden\n";
}

echo "\n=== Huidige MAX(version) ===\n";
$stmt = $db->query("SELECT MAX(version) AS mx FROM schema_migrations");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
echo "  MAX = {$row['mx']}\n";

echo "\nKlaar.\n";
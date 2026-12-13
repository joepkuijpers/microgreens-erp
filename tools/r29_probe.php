<?php
// tools/r29_probe.php — R29 HACCP-retentie verkenning
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=ON');

$tables = [
    'production_batches',
    'batch_materials',
    'water_measurements',
    'utility_logs',
];

echo "=== R29 PROBE — retentie-tabellen ===\n";
echo "DB: $dbPath\n\n";

foreach ($tables as $t) {
    echo "--- $t ---\n";
    $stmt = $db->query("PRAGMA table_info($t)");
    $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($cols)) {
        echo "  TABEL BESTAAT NIET\n\n";
        continue;
    }
    foreach ($cols as $c) {
        printf("  %-30s %-12s %s\n", $c['name'], $c['type'], $c['notnull'] ? 'NOT NULL' : '');
    }
    // Check of retention_kolom al bestaat
    $hasRetention = false;
    foreach ($cols as $c) {
        if (stripos($c['name'], 'retention') !== false || stripos($c['name'], 'archived') !== false) {
            $hasRetention = true;
            echo "  >> RETENTIE-KOLOM GEVONDEN: {$c['name']}\n";
        }
    }
    if (!$hasRetention) {
        echo "  >> GEEN retentie/archived-kolom — ALTER vereist\n";
    }
    // Rijtelling
    $count = $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    echo "  Rijen: $count\n\n";
}

echo "=== KLAAR ===\n";
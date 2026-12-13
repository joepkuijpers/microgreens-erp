<?php
// tools/r29_screen.php — B36-logica via CLI, toont echte fout
error_reporting(E_ALL);
ini_set('display_errors', '1');

$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tables = ['production_batches','batch_materials','water_measurements','utility_logs'];
foreach ($tables as $t) {
    try {
        $r = $db->query("SELECT COUNT(*) AS totaal,
            SUM(retention_until IS NOT NULL AND retention_until >  datetime('now')) AS actief,
            SUM(retention_until IS NOT NULL AND retention_until <= datetime('now')) AS verlopen,
            SUM(retention_until IS NULL) AS geen_datum
            FROM $t")->fetch(PDO::FETCH_ASSOC);
        printf("%-22s OK  totaal=%d geen_datum=%d\n", $t, $r['totaal'], $r['geen_datum']);
    } catch (Exception $e) {
        echo "$t FOUT: " . $e->getMessage() . "\n";
    }
}

// Taalfunctie + header-structuur checken
echo "\n--- header.php structuur ---\n";
foreach (['function db', 'function __', '$modules', '$group_map'] as $needle) {
    $found = false;
    foreach (glob('app/includes/*.php') as $f) {
        if (stripos(file_get_contents($f), $needle) !== false) { $found = true; break; }
    }
    printf("  %-14s %s\n", $needle, $found ? 'gevonden' : 'ONTBREEKT');
}
echo "=== KLAAR ===\n";
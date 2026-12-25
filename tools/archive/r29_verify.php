<?php
// tools/r29_verify.php — R29 verificatie: backfill + trigger-werking
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=ON');

echo "=== R29 VERIFICATIE ===\n\n";

// 1. Backfill-bewijs: retention_until per tabel
$tables = ['production_batches', 'batch_materials', 'water_measurements', 'utility_logs'];
foreach ($tables as $t) {
    $row = $db->query("SELECT COUNT(*) t, SUM(retention_until IS NOT NULL) filled,
        MIN(retention_until) mn, MAX(retention_until) mx FROM $t")->fetch(PDO::FETCH_ASSOC);
    printf("%-22s totaal=%d  ingevuld=%d  %s → %s\n",
        $t, $row['t'], $row['filled'], $row['mn'] ?? '-', $row['mx'] ?? '-');
}

// 2. Trigger-bewijs: verse INSERT op water_measurements, dan retention_until checken
echo "\n--- Trigger-test (water_measurements) ---\n";
$today = date('Y-m-d');
$now = date('H:i:s');
$db->exec("INSERT INTO water_measurements (log_date, log_time, source_type, notes)
    VALUES ('$today','$now','TEST_R29','R29 trigger-test')");
$newId = $db->lastInsertId();
echo "  INSERT lastInsertId = $newId\n";

$check = $db->query("SELECT log_date, retention_until FROM water_measurements WHERE id=$newId")->fetch(PDO::FETCH_ASSOC);
echo "  log_date        = {$check['log_date']}\n";
echo "  retention_until = {$check['retention_until']}\n";

$verwacht = date('Y-m-d H:i:s', strtotime($check['log_date'] . ' +24 months'));
if ($check['retention_until'] === $verwacht) {
    echo "  >> BEWEZEN: trigger heeft automatisch +24 maanden gezet\n";
} else {
    echo "  >> LET OP: verwacht $verwacht, gekregen {$check['retention_until']}\n";
}

// 3. Opschonen testrij (verse data, geen heractivering nodig)
$db->exec("DELETE FROM water_measurements WHERE id=$newId");
echo "  Testrij $newId verwijderd.\n";

echo "\n=== KLAAR ===\n";
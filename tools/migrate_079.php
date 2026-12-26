<?php
declare(strict_types=1);

// Migratie 079 (sessie 17): drop legacy-kolommen rack_position/rack_id
// op production_batches + de 2 achterhaalde bewakingstriggers.
// Back-up: backup_pre079.sqlite (root, 3,05 MB) — gedraaid vóór deze migratie.

$dbPath = __DIR__ . '/../database/MicrogreensERP_Live.sqlite';
if (!file_exists($dbPath)) { exit("STOP: Live-DB niet gevonden\n"); }
echo "DB: $dbPath\n";

$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_TIMEOUT => 5,
]);
$pdo->exec("PRAGMA foreign_keys = ON");

// 1. Eerst de triggers droppen (ze refereren rack_id)
foreach (['trg_pb_rack_id_valid', 'trg_pb_rack_id_valid_upd'] as $t) {
    $pdo->exec("DROP TRIGGER IF EXISTS $t");
    echo "Trigger gedropt: $t\n";
}

// 1b. Indexen op de legacy-kolommen droppen (eerst ophalen, dan pas exec)
$indexes = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='index' AND tbl_name='production_batches' AND sql IS NOT NULL")
               ->fetchAll(PDO::FETCH_ASSOC);
foreach ($indexes as $i) {
    if (preg_match('/rack_position|rack_id/', (string)$i['sql'])) {
        $pdo->exec("DROP INDEX IF EXISTS " . $i['name']);
        echo "Index gedropt: {$i['name']}\n";
    }
}
// 2. Kolommen droppen (alleen als ze nog bestaan)
$cols = $pdo->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$colNames = array_column($cols, 'name');
foreach (['rack_position', 'rack_id'] as $col) {
    if (in_array($col, $colNames, true)) {
        $pdo->exec("ALTER TABLE production_batches DROP COLUMN $col");
        echo "Kolom gedropt: $col\n";
    } else {
        echo "Kolom al weg: $col\n";
    }
}

// 3. Registreren in schema_migrations
$pdo->exec("INSERT INTO schema_migrations (version, description, status, applied_at)
            VALUES (79, 'Legacy-kolommen rack_position/rack_id + 2 rack_id-triggers gedroopt (sessie 17)', 'applied', datetime('now'))");
echo "Geregistreerd als migratie 079\nKLAAR.\n";
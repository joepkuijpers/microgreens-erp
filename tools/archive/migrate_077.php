<?php
// Migratie 077: legacy-FK's naar grow_batches opruimen (sessie 14)
// 1. DROP physical_units (0 rijen, dood bewezen)
// 2. DROP spatial_allocations (0 rijen, dood bewezen)
// 3. labor_entries: batch_id-kolom droppen (patroon 075/076)
//    Triggers die labor_entries refereren worden tijdelijk gedropt en na de rename teruggezet.

$dbPath = __DIR__ . '/../database/MicrogreensERP_Live.sqlite';
echo 'DB: ', $dbPath, PHP_EOL;

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=OFF');
$db->beginTransaction();


// 1 + 2: dode tabellen
$maxV = $db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn();
if ($maxV >= 77) { echo 'migratie 077 al toegepast, stop', PHP_EOL; exit; }
$db->exec('DROP TABLE IF EXISTS spatial_allocations'); // eerst: FK ernaartoe
$db->exec('DROP TABLE IF EXISTS physical_units');

// 3a: triggers die labor_entries refereren opslaan + droppen
$triggers = [];
foreach ($db->query("SELECT name, sql FROM sqlite_master WHERE type='trigger' AND sql LIKE '%labor_entries%'") as $t) {
    $triggers[] = ['name' => $t['name'], 'sql' => $t['sql']];
    $db->exec('DROP TRIGGER IF EXISTS "' . $t['name'] . '"');
    echo 'trigger gedropt: ', $t['name'], PHP_EOL;
}

// 3b: labor_entries zonder batch_id
$db->exec("CREATE TABLE labor_entries_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_date TEXT,
    hours_worked REAL,
    activity TEXT,
    gross_hourly_rate REAL,
    notes TEXT,
    operator_name TEXT,
    production_batch_id INTEGER,
    worker_type TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (production_batch_id) REFERENCES production_batches(id)
)");
$db->exec("INSERT INTO labor_entries_new
    (id, work_date, hours_worked, activity, gross_hourly_rate, notes, operator_name, production_batch_id, worker_type, created_at)
    SELECT id, work_date, hours_worked, activity, gross_hourly_rate, notes, operator_name, production_batch_id, worker_type, created_at
    FROM labor_entries");
$db->exec('DROP TABLE labor_entries');
$db->exec('ALTER TABLE labor_entries_new RENAME TO labor_entries');

// 3c: triggers terugzetten (originele CREATE-definities uit sqlite_master)
foreach ($triggers as $t) {
    $db->exec($t['sql']);
    echo 'trigger terug: ', $t['name'], PHP_EOL;
}

// registratie
$db->exec("INSERT INTO schema_migrations (version, description, status, applied_at)
    VALUES (77, 'Legacy-FKs naar grow_batches: DROP physical_units + spatial_allocations; labor_entries.batch_id verwijderd (sessie 14)', 'applied', datetime('now'))");

$db->commit();
$db->exec('PRAGMA foreign_keys=ON');
echo 'migratie 077 OK', PHP_EOL;
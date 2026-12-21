<?php
$db = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("PRAGMA foreign_keys=OFF");
echo 'DB= ' . realpath(__DIR__ . '/../database/MicrogreensERP_Live.sqlite') . "\n";

// check: niet dubbel uitvoeren
foreach ($db->query("PRAGMA table_info(schema_migrations)") as $c) {
    echo 'schema_migrations col: ' . $c['name'] . "\n";
}
$rows = $db->query("SELECT * FROM schema_migrations ORDER BY 1 DESC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
print_r($rows);
$db->beginTransaction();

$db->exec("CREATE TABLE brix_measurement_sessions_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    batch_id INTEGER NOT NULL,
    measured_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    purpose TEXT NOT NULL,
    growth_stage TEXT,
    plant_part TEXT NOT NULL,
    sampling_method TEXT NOT NULL,
    instrument_identifier TEXT NOT NULL,
    instrument_resolution REAL CHECK (instrument_resolution IS NULL OR instrument_resolution > 0),
    temperature_compensation INTEGER NOT NULL DEFAULT 0 CHECK (temperature_compensation IN (0,1)),
    calibration_passed INTEGER NOT NULL CHECK (calibration_passed IN (0,1)),
    time_since_irrigation_minutes INTEGER CHECK (time_since_irrigation_minutes IS NULL OR time_since_irrigation_minutes >= 0),
    observer TEXT,
    measurement_mode TEXT NOT NULL DEFAULT 'experimental' CHECK (measurement_mode IN ('experimental','routine')),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (batch_id) REFERENCES production_batches(id) ON UPDATE CASCADE ON DELETE RESTRICT
)");

$db->exec("INSERT INTO brix_measurement_sessions_new SELECT * FROM brix_measurement_sessions");
$db->exec("DROP TABLE brix_measurement_sessions");
$db->exec("ALTER TABLE brix_measurement_sessions_new RENAME TO brix_measurement_sessions");

$db->commit();
$db->exec("PRAGMA foreign_keys=ON");

echo 'MAX(schema_migrations) na afloop... ';
// registratie — kolomnamen checken we eerst:
foreach ($db->query("PRAGMA table_info(schema_migrations)") as $c) {
    echo $c['name'] . ' ';
}
echo "\n";
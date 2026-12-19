<?php
// tools/apply_068.php — P-G9 / R69: batch_materials (Optie B, gemengde batches)
// Run op Live:  $env:ERP_ENV="production"; php tools/apply_068.php
declare(strict_types=1);

require_once __DIR__ . '/../app/includes/config.php'; // db() + ERP_DB
$db = db();
echo "DB: " . ERP_DB . "\n";

$db->exec("PRAGMA foreign_keys=ON");

$ddl = "CREATE TABLE IF NOT EXISTS batch_materials (
    id          INTEGER PRIMARY KEY,
    batch_id    INTEGER NOT NULL REFERENCES production_batches(id) ON DELETE CASCADE,
    seed_lot_id INTEGER NOT NULL REFERENCES seed_lots(id),
    grams       REAL    NOT NULL CHECK (grams > 0),
    created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);";
$db->exec($ddl);
$db->exec("CREATE INDEX IF NOT EXISTS idx_bm_batch ON batch_materials(batch_id);");
$db->exec("CREATE INDEX IF NOT EXISTS idx_bm_lot   ON batch_materials(seed_lot_id);");

// Bewijs 1: tabel aanwezig
$exists = $db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='batch_materials'")->fetchColumn();
echo "batch_materials: " . ($exists ? "AANWEZIG" : "ONTBREEKT") . "\n";

// Bewijs 2: kolommen (PRAGMA, nooit gokken)
$cols = $db->query("PRAGMA table_info(batch_materials)")->fetchAll(PDO::FETCH_ASSOC);
$names = array_map(fn($r) => $r['name'], $cols);
echo "kolommen: " . implode(', ', $names) . "\n";

// Bewijs 3: FK-integriteit
$viol = $db->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "FK-check: " . (count($viol) ? "FOUTEN " . count($viol) : "OK") . "\n";
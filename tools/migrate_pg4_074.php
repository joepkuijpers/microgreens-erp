<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL;
echo "START migratie 074 — FK-herstel invoice_items (073-nasleep, lege inactieve tabel)" . PHP_EOL;

$pdo = db();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    $pdo->exec("PRAGMA foreign_keys=OFF");
    $pdo->beginTransaction();

    $create = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='invoice_items'")->fetchColumn();
    $needle = 'REFERENCES "packaging_units_old_073"(id)';
    $count = substr_count($create, $needle);
    if ($count !== 1) { throw new Exception("Anker '{$needle}' niet exact 1x in invoice_items (count={$count}) — STOP"); }
    $newCreate = str_replace($needle, 'REFERENCES packaging_units(id)', $create);
    echo "  invoice_items: DDL gecorrigeerd (count=1)" . PHP_EOL;

    $cnt = $pdo->query("SELECT COUNT(*) FROM invoice_items")->fetchColumn();
    echo "  rijen in invoice_items: {$cnt} (verwacht: 0)" . PHP_EOL;

    $pdo->exec("ALTER TABLE invoice_items RENAME TO invoice_items_old_074");
    $pdo->exec($newCreate);
    if ($cnt > 0) { $pdo->exec("INSERT INTO invoice_items SELECT * FROM invoice_items_old_074"); }
    $pdo->exec("DROP TABLE invoice_items_old_074");
    echo "  invoice_items gerebuild" . PHP_EOL;

    $pdo->prepare("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES ('074', 'P-G4 FK-herstel nasleep 073: invoice_items.packaging_unit_id -> packaging_units (lege inactieve tabel)', 'applied', datetime('now'))")->execute();
    echo "  schema_migrations: 074 geregistreerd" . PHP_EOL;

    $pdo->commit();
    echo "COMMIT OK" . PHP_EOL;
} catch (Exception $e) {
    $pdo->rollBack();
    echo "ROLLBACK: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
$pdo->exec("PRAGMA foreign_keys=ON");

echo PHP_EOL . "=== VERIFICATIE ===" . PHP_EOL;
$vio = $pdo->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "foreign_key_check schendingen: " . count($vio) . " (verwacht: 0)" . PHP_EOL;
$rest = $pdo->query("SELECT type, name FROM sqlite_master WHERE name LIKE '%_old_07%' OR sql LIKE '%_old_07%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Restanten: " . count($rest) . " (verwacht: 0)" . PHP_EOL;
foreach ($rest as $r) { echo "  RESTANT: [{$r['type']}] {$r['name']}" . PHP_EOL; }
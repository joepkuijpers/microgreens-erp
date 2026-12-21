<?php
// migrate_076.php — sessie 12: FK's op tray_assignments (patroon 075: new + copy + rename)
// 1 rij in tabel (batch 100003, locatie 1) — copy-stap is gratis.
$db = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = OFF');
echo 'DB= ' . realpath(__DIR__ . '/../database/MicrogreensERP_Live.sqlite') . "\n";

try {
    $db->beginTransaction();

    // 1) Nieuwe tabel met FK's
    $db->exec("
        CREATE TABLE tray_assignments_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            batch_id INTEGER NOT NULL,
            rack_location_id INTEGER NOT NULL,
            assigned_at TEXT DEFAULT CURRENT_TIMESTAMP,
            released_at TEXT,
            status TEXT DEFAULT 'occupied',
            notes TEXT,
            tray_count INTEGER DEFAULT 1,
            UNIQUE(batch_id, rack_location_id),
            FOREIGN KEY (batch_id) REFERENCES production_batches(id),
            FOREIGN KEY (rack_location_id) REFERENCES rack_locations(id)
        )
    ");

    // 2) Data kopiëren
    $db->exec("
        INSERT INTO tray_assignments_new
            (id, batch_id, rack_location_id, assigned_at, released_at, status, notes, tray_count)
        SELECT id, batch_id, rack_location_id, assigned_at, released_at, status, notes, tray_count
        FROM tray_assignments
    ");

    // 3) Rename
    $db->exec('DROP TABLE tray_assignments');
    $db->exec('ALTER TABLE tray_assignments_new RENAME TO tray_assignments');

    // 4) Registratie
    $db->prepare("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES (?, ?, 'applied', datetime('now'))")
       ->execute(['076', 'tray_assignments FK batch_id -> production_batches(id), rack_location_id -> rack_locations(id) (R101 verharding, sessie 12)']);

    $db->commit();
    echo "MIGRATIE 076 OK\n";
} catch (Exception $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    die("FOUT — migratie teruggedraaid: " . $e->getMessage() . "\nHerstel via backup_pre076.sqlite indien nodig.\n");
}

// 5) Bewijs na de run
echo "\n=== PRAGMA foreign_key_list(tray_assignments) ===\n";
foreach ($db->query('PRAGMA foreign_key_list(tray_assignments)')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    echo "  from={$r['from']}  to={$r['table']}.{$r['to']}  on_update={$r['on_update']}  on_delete={$r['on_delete']}\n";
}
echo "Rijen: " . $db->query('SELECT COUNT(*) FROM tray_assignments')->fetchColumn() . "\n";
echo "MAX(schema_migrations): " . $db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() . "\n";
echo 'foreign_keys pragma: ' . $db->query('PRAGMA foreign_keys')->fetchColumn() . "\n";
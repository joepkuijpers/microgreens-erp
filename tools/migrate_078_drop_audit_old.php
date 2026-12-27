<?php
// migrate_078_drop_audit_old.php — O1: audit_events_old_archived definitief droppen
// Dry run standaard; --go voert uit.
$db = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=ON');
$tabel = 'audit_events_old_archived';
$bestaat = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$tabel'")->fetch();
if (!$bestaat) { echo "Tabel $tabel bestaat niet — niets te doen.\n"; exit(0); }

$aantal = $db->query("SELECT COUNT(*) FROM $tabel")->fetchColumn();
echo "Tabel: $tabel | rijen: $aantal\n";
echo "Max versie in schema_migrations: " . $db->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn() . "\n";

if (in_array('--go', $argv, true)) {
    $db->beginTransaction();
    $db->exec("DROP TABLE $tabel");
    $db->prepare("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES ('078', 'O1: audit_events_old_archived droppen', 'applied', datetime('now','localtime'))")->execute();
     $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->commit();
    echo "GEDROPPD. Migratie 078 geregistreerd.\n";
} else {
    echo "DRY RUN — niets gewijzigd. Draai opnieuw met --go om uit te voeren.\n";
}
<?php
/**
 * Migratie 054 - P-B6/R15: current_phase live houden via triggers op de
 * zes downstream-tabellen. Eén gedeelde CASE (token {B} = batch-id).
 */
require_once __DIR__ . '/../../app/includes/config.php';
$db = new PDO('sqlite:' . ERP_DB);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = ON');

$CASE = "UPDATE production_batches SET current_phase = (CASE
    WHEN (SELECT COUNT(*) FROM sales s WHERE s.batch_id = {B}) > 0 THEN 7
    WHEN (SELECT COUNT(*) FROM packaging_units pu
            JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
            JOIN harvests h ON h.id = fi.harvest_id
            JOIN germination_records g ON g.id = h.germination_record_id
            WHERE g.production_batch_id = {B}) > 0 THEN 6
    WHEN (SELECT COUNT(*) FROM freeze_dry_processes fdp
            JOIN production_outputs po ON po.id = fdp.production_output_id
            WHERE po.batch_id = {B}) > 0 THEN 5
    WHEN (SELECT COUNT(*) FROM germination_records g
            JOIN harvests h ON h.germination_record_id = g.id
            WHERE g.production_batch_id = {B}) > 0 THEN 4
    WHEN (SELECT COUNT(*) FROM labor_entries le
            WHERE le.production_batch_id = {B}) > 0 THEN 3
    WHEN (SELECT COUNT(*) FROM germination_records g
            WHERE g.production_batch_id = {B}) > 0 THEN 2
    ELSE 1 END) WHERE id = {B}";

// per tabel: [tabel, NEW-batch-expressie, OLD-batch-expressie of null]
$defs = [
  ['germination_records', 'NEW.production_batch_id', 'OLD.production_batch_id'],
  ['labor_entries',       'NEW.production_batch_id', 'OLD.production_batch_id'],
  ['sales',               'NEW.batch_id',            'OLD.batch_id'],
  ['harvests',
     '(SELECT g.production_batch_id FROM germination_records g WHERE g.id = NEW.germination_record_id)',
     '(SELECT g.production_batch_id FROM germination_records g WHERE g.id = OLD.germination_record_id)'],
  ['freeze_dry_processes',
     '(SELECT po.batch_id FROM production_outputs po WHERE po.id = NEW.production_output_id)',
     '(SELECT po.batch_id FROM production_outputs po WHERE po.id = OLD.production_output_id)'],
  ['packaging_units',
     '(SELECT g.production_batch_id FROM finished_inventory fi JOIN harvests h ON h.id = fi.harvest_id JOIN germination_records g ON g.id = h.germination_record_id WHERE fi.id = NEW.finished_inventory_id)',
     '(SELECT g.production_batch_id FROM finished_inventory fi JOIN harvests h ON h.id = fi.harvest_id JOIN germination_records g ON g.id = h.germination_record_id WHERE fi.id = OLD.finished_inventory_id)'],
];

$db->exec('BEGIN TRANSACTION');
$n = 0;
foreach ($defs as [$t, $new, $old]) {
    // AFTER INSERT
    $body = str_replace('{B}', $new, $CASE);
    $db->exec("CREATE TRIGGER IF NOT EXISTS trg_phase_{$t}_ins AFTER INSERT ON $t BEGIN $body; END");
    // AFTER DELETE
    $body = str_replace('{B}', $old, $CASE);
    $db->exec("CREATE TRIGGER IF NOT EXISTS trg_phase_{$t}_del AFTER DELETE ON $t BEGIN $body; END");
    // AFTER UPDATE (herbereken OLD en NEW)
    $body = str_replace('{B}', $old, $CASE) . ";\n" . str_replace('{B}', $new, $CASE);
    $db->exec("CREATE TRIGGER IF NOT EXISTS trg_phase_{$t}_upd AFTER UPDATE ON $t BEGIN $body; END");
    $n += 3;
}
$db->exec('COMMIT');

$db->exec("INSERT OR IGNORE INTO schema_migrations (version, description, status, applied_at)
           VALUES ('054', 'P-B6/R15: current_phase live via triggers op 6 tabellen', 'applied', datetime('now'))");
echo "OK: 054 toegepast - $n triggers (6 tabellen x insert/delete/update)\n";

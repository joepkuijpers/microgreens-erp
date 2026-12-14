<?php
// tools/049_diagnose.php — LEZEN, geen wijzigingen
require __DIR__ . '/../config.php';
$db = db();

echo "== table_info finished_inventory ==\n";
foreach ($db->query('PRAGMA table_info(finished_inventory)') as $c) {
    printf("%-28s %-12s notnull=%d default=%s\n", $c['name'], $c['type'], $c['notnull'], $c['dflt_value']);
}

echo "\n== vulling production_batch_id ==\n";
foreach ($db->query('SELECT COUNT(*) t, SUM(production_batch_id IS NULL) n
                     FROM finished_inventory') as $r) {
    printf("totaal=%d  leeg=%d\n", $r['t'], $r['n']);
}

echo "\n== rijen zonder batch ==\n";
foreach ($db->query('SELECT id, variety, quantity, produced_at FROM finished_inventory
                     WHERE production_batch_id IS NULL ORDER BY id') as $r) {
    printf("id=%d  variety=%s  qty=%s  produced_at=%s\n",
        $r['id'], $r['variety'], $r['quantity'], $r['produced_at']);
}

echo "\n== beschikbare batches (zelfde variety) ==\n";
foreach ($db->query('SELECT id, batch_code, variety, status FROM production_batches
                     ORDER BY id') as $r) {
    printf("id=%d  %s  %s  %s\n", $r['id'], $r['batch_code'], $r['variety'], $r['status']);
}
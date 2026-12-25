<?php
// Sessie 15 — read-only: kolommen seed_inventory en seed_lots bewijzen
$db = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (['seed_inventory', 'seed_lots'] as $tabel) {
    echo "=== $tabel ===\n";
    $rows = $db->query("PRAGMA table_info($tabel)")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        echo $r['name'] . " (" . $r['type'] . ")\n";
    }
}
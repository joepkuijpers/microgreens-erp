<?php
$path = __DIR__ . '/../database/MicrogreensERP_Live.sqlite';
$db = new PDO('sqlite:' . $path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 1. Bestaan de tabellen nog?
foreach (['physical_units', 'spatial_allocations', 'labor_entries'] as $t) {
    $q = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$t'");
    echo "$t: " . ($q->fetch() ? "BESTAAT NOG" : "weg (gedropt)") . PHP_EOL;
}

// 2. FK's nog ergens richting grow_batches?
$q = $db->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND sql LIKE '%grow_batches%'");
$rows = $q->fetchAll(PDO::FETCH_ASSOC);
echo PHP_EOL . "Tabellen met verwijzing naar grow_batches: " . count($rows) . PHP_EOL;
foreach ($rows as $r) { echo $r['name'] . PHP_EOL; }
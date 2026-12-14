<?php
$dbs = [
    'Live'       => 'MicrogreensERP_Live.sqlite',
    'Development'=> 'MicrogreensERP_Development.sqlite',
    'Backup'     => 'MicrogreensERP_Backup_Before_Cleanup.sqlite',
];
foreach ($dbs as $label => $file) {
    $path = __DIR__ . '/' . $file;
    if (!file_exists($path)) { echo "$label: bestand niet gevonden\n"; continue; }
    $s = new SQLite3($path);
    $r = $s->query("PRAGMA table_info('finished_inventory')");
    $cols = [];
    while ($c = $r->fetchArray(SQLITE3_ASSOC)) { $cols[] = $c['name']; }
    $has = in_array('production_batch_id', $cols, true) ? 'JA' : 'NEE';
    echo "$label: production_batch_id = $has\n";
    $s->close();
}
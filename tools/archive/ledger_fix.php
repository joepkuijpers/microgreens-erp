<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// R49: reconstructie schema_migrations
// 057-061: geen bestanden/beschrijving gevonden -> expliciet gemarkeerd als GAT.
// 062-064: in DB aanwezig maar ontbraken in ledger.
// 066: R30 recall-mechanisme.
$rows = [
    ['057', 'GAT — geen migratiebestand/beschrijving gevonden', 'skipped'],
    ['058', 'GAT — geen migratiebestand/beschrijving gevonden', 'skipped'],
    ['059', 'GAT — geen migratiebestand/beschrijving gevonden', 'skipped'],
    ['060', 'GAT — geen migratiebestand/beschrijving gevonden', 'skipped'],
    ['061', 'GAT — geen migratiebestand/beschrijving gevonden', 'skipped'],
    ['062', 'FASE D: rack-laag (racks, rack_locations, trays.rack_id, pb.rack_id)', 'applied'],
    ['063', 'FASE D: rack_id-bewaking BEFORE-triggers (trg_pb_rack_id_valid[_upd])', 'applied'],
    ['064', 'R45: organic-gate 3-toestanden (organic_status + unavailable_reason + triggers)', 'applied'],
    ['066', 'R30: recall-mechanisme (recall_events, recall_trace, idx_recall_trace_event)', 'applied'],
];

$ins = $db->prepare("INSERT OR IGNORE INTO schema_migrations (version, description, status, applied_at)
                     VALUES (:v, :d, :s, datetime('now'))");
foreach ($rows as [$v, $d, $s]) {
    $ins->execute([':v' => $v, ':d' => $d, ':s' => $s]);
    echo "OK: $v ($s)\n";
}

echo "\n=== verificatie ===\n";
foreach ($db->query("SELECT version, status FROM schema_migrations WHERE CAST(version AS INT) >= 56 ORDER BY version") as $r) {
    echo "{$r['version']}  {$r['status']}\n";
}
echo "\nHoogste: " . $db->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn() . "\n";
echo "Totaal rijen: " . $db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn() . "\n";
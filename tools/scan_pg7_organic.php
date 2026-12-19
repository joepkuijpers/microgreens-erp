<?php
// P-G7 stap 1 — READ-ONLY scan organic-kolommen op Live
require_once __DIR__ . '/../app/includes/config.php';
$pdo = db();

$target = ['PENDING', 'CERTIFIED', 'NOT_AVAILABLE', 'CONVENTIONAL'];

$cols = [
    'seed_lots'              => 'organic_status',
    'suppliers'              => 'organic_status',
    'inventory'              => 'organic_status',
    'freeze_dry_processes'   => 'organic_status_snapshot',
];

foreach ($cols as $table => $column) {
    echo "\n=== $table.$column ===\n";
    $stmt = $pdo->prepare("SELECT COALESCE(CAST($column AS TEXT),'(NULL)') AS v, COUNT(*) AS n
                           FROM $table GROUP BY v ORDER BY n DESC");
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) { echo "  (lege tabel)\n"; continue; }
    foreach ($rows as $r) {
        $in = in_array(strtoupper($r['v']), $target, true) ? '' : '  <-- BUITEN DOELSET';
        echo sprintf("  %-20s %d%s\n", $r['v'], $r['n'], $in);
    }
}
echo "\nKlaar — geen schrijfactie uitgevoerd.\n";
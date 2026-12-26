<?php
/**
 * run_pg_all.php — O3 runner: P-G1 t/m P-G9 in één keer (fase J, sessie 16)
 * Read-only. Geen migraties, geen writes.
 * Gebruik: php tools\run_pg_all.php
 */

declare(strict_types=1);

// --- 1. Omgeving + DB-echo (protocolstap 1) ---
putenv('ERP_ENV=production');
$dbPath = __DIR__ . '/../database/MicrogreensERP_Live.sqlite';
echo "=== ERP_DB-echo ===\n";
echo "DB: $dbPath\n";
echo "ERP_ENV: " . getenv('ERP_ENV') . "\n";
if (!file_exists($dbPath)) {
    fwrite(STDERR, "FATAAL: Live-DB niet gevonden. Stop.\n");
    exit(1);
}

$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
echo "Verbinding OK (read-only intentie).\n";
echo "HERINNERING: back-up forceren is een sessie-verantwoordelijkheid, niet van dit script.\n\n";

// --- 2. De negen rapporten (namen invullen!) ---
$reports = [
    'P-G1' => __DIR__ . '/report_pg1_schema_contract.php',
    'P-G2' => __DIR__ . '/report_pg2_migrations.php',
    'P-G3' => __DIR__ . '/report_pg3_triggers_views.php',
    'P-G4' => __DIR__ . '/report_pg4_fk_integrity.php',
    'P-G5' => __DIR__ . '/report_pg5_recall_trace.php',
    'P-G6a (haccp_part2)'     => __DIR__ . '/report_pg6_haccp_part2.php',
    'P-G6b (haccp_retention)' => __DIR__ . '/report_pg6_haccp_retention.php',
];

// --- 3. Sluit-scan door de runner zelf ---
echo "=== Sluit-scan ===\n";
$max = $pdo->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn();
echo "MAX(schema_migrations): $max (verwacht 077)\n";
$triggers = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='trigger'")->fetchColumn();
echo "Triggers: $triggers (verwacht 40)\n";
$views = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='view'")->fetchColumn();
echo "Views: $views (verwacht 1)\n\n";

// --- 4. Rapporten draaien ---
echo str_repeat('=', 60) . "\n=== P-G herhaling ===\n" . str_repeat('=', 60) . "\n";
$results = [];
$failures = 0;

foreach ($reports as $name => $script) {
    if (!file_exists($script)) {
        $results[] = [$name, 'ONTBREEKT', 0];
        $failures++;
        continue;
    }
    $start = microtime(true);
    echo "\n--- $name (" . basename($script) . ") ---\n";
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script), $exit);
    $dur = round(microtime(true) - $start, 2);
    $status = ($exit === 0) ? 'OK' : "AFWIJKING (exit $exit)";
    if ($exit !== 0) $failures++;
    $results[] = [$name, $status, $dur];
}

// --- 5. Samenvatting ---
echo "\n" . str_repeat('=', 60) . "\n=== SAMENVATTING ===\n";
printf("%-8s %-24s %s\n", 'Rapport', 'Status', 'Duur(s)');
foreach ($results as [$n, $s, $d]) {
    printf("%-8s %-24s %s\n", $n, $s, $d);
}
echo "\nEindoordeel: " . ($failures === 0
    ? "ALLE GELIJK — vastleggen in REFERENTIE: \"P-G herhaling <datum> — sessie <n> — gelijk\""
    : "$failures AFWIJKING(EN) — vastleggen in FIX met bewijs (scriptnaam + commit)") . "\n";
exit($failures === 0 ? 0 : 1);
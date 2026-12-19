<?php
require_once __DIR__ . '/../app/includes/config.php';
$pdo = db();

// DB-pad-regel bovenin elke migratie-output (vaste regel uit de roadmap)
echo "ERP_ENV-DB: " . ERP_DB . "\n\n";

$rows = $pdo->query("
    SELECT version, description, status, applied_at
    FROM schema_migrations
    ORDER BY version ASC
")->fetchAll(PDO::FETCH_ASSOC);

printf("%-8s %-55s %-12s %s\n", "VERSIE", "OMSCHRIJVING", "STATUS", "APPLIED_AT");
echo str_repeat("-", 110) . "\n";
foreach ($rows as $r) {
    printf("%-8s %-55s %-12s %s\n",
        $r['version'], substr($r['description'], 0, 55),
        $r['status'], $r['applied_at'] ?? '-');
}

$max = $pdo->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn();
echo "\nMAX(schema_migrations) = {$max}\n";
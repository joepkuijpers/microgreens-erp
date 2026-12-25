<?php
// tools/inspect_bm.php — wat is er al? (P-G9 diagnose)
// Run: $env:ERP_ENV="production"; php tools/inspect_bm.php
declare(strict_types=1);
require_once __DIR__ . '/../app/includes/config.php';
$db = db();
echo "DB: " . ERP_DB . "\n\n";

$ddl = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='batch_materials'")->fetchColumn();
echo "bestaande DDL:\n" . ($ddl ?: "(tabel bestaat NIET)") . "\n\n";

$cols = $db->query("PRAGMA table_info(batch_materials)")->fetchAll(PDO::FETCH_ASSOC);
if ($cols) {
    foreach ($cols as $c) {
        echo "  kolom: {$c['name']}  ({$c['type']})\n";
    }
}
$n = $db->query("SELECT COUNT(*) FROM batch_materials")->fetchColumn();
echo "\nrijen in batch_materials: $n\n";
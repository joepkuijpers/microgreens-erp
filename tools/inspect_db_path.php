<?php
// tools/inspect_db_path.php — hoe bepaalt config.php het DB-pad?
// Run: $env:ERP_ENV="production"; php tools/inspect_db_path.php
declare(strict_types=1);
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV  = " . (getenv('ERP_ENV') ?: '(niet gezet)') . "\n";
echo "ERP_ROOT = " . (defined('ERP_ROOT') ? ERP_ROOT : '(niet gedefinieerd)') . "\n";
echo "ERP_DB   = " . (defined('ERP_DB') ? ERP_DB : '(niet gedefinieerd)') . "\n";
echo "bestaat  = " . (defined('ERP_DB') && file_exists(ERP_DB) ? "JA" : "NEE") . "\n";

echo "\n--- config.php bron (pad/DB-regels) ---\n";
$src = file(__DIR__ . '/../app/includes/config.php', FILE_IGNORE_NEW_LINES);
foreach ($src as $i => $line) {
    if (preg_match('/ERP_DB|ERP_ROOT|ERP_ENV|\.sqlite|Development|Live|db_connection|db_connect/i', $line)) {
        echo ($i + 1) . ": " . trim($line) . "\n";
    }
}
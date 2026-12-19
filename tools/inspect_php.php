<?php
// tools/inspect_php.php — R20: welke PHP draait waar?
// Run: $env:ERP_ENV="production"; php tools/inspect_php.php
declare(strict_types=1);
echo "=== CLI (dit proces) ===\n";
echo "PHP_VERSION      = " . PHP_VERSION . "\n";
echo "php.ini          = " . (php_ini_loaded_file() ?: '(geen)') . "\n";
echo "php binary       = " . PHP_BINARY . "\n";
echo "extension_dir    = " . ini_get('extension_dir') . "\n";
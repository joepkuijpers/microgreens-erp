<?php
// tools/inspect_ts.php — R20: is de CLI-PHP thread-safe? (gecorrigeerd)
// Run: php tools/inspect_ts.php
echo "version = " . PHP_VERSION . "\n";
echo "ZTS     = " . (PHP_ZTS ? "JA (thread-safe)" : "NEE (NTS)") . "\n";
$dir = dirname(PHP_BINARY);
echo "map     = $dir\n";
echo "php8apache2_4.dll aanwezig? " . (file_exists($dir . '\php8apache2_4.dll') ? "JA" : "NEE") . "\n";
<?php
// tools/find_apache.php — waar draait Apache echt? (via de browser)
// Open: http://localhost/microgreens/tools/find_apache.php
header('Content-Type: text/plain; charset=utf-8');
echo "PHP (Apache) = " . PHP_VERSION . "\n\n";

echo "--- document_root / server ---\n";
echo "DOCUMENT_ROOT = " . ($_SERVER['DOCUMENT_ROOT'] ?? '?') . "\n";
echo "SERVER_SOFTWARE = " . ($_SERVER['SERVER_SOFTWARE'] ?? '?') . "\n";

echo "\n--- php.ini ---\n";
echo "php.ini = " . (php_ini_loaded_file() ?: '(geen)') . "\n";

echo "\n--- Apache-omgeving (paden) ---\n";
foreach ($_SERVER as $k => $v) {
    if (preg_match('/^(APR_|APACHE|DOCUMENT|SERVER_ROOT|CONTEXT_PREFIX|HTTP_|SCRIPT_)/i', $k)) {
        // toon alleen pad-achtige / nuttige sleutels
    }
}
// Apache zet de serverroot vaak in de omgeving van de module:
$env = getenv();
foreach (['APACHE_LOG_DIR','APACHE_PID_FILE','APACHE_RUN_DIR','APACHE_LOCK_DIR','APACHE_SERVER_ROOT'] as $key) {
    $val = $env[$key] ?? getenv($key);
    if ($val) echo "$key = $val\n";
}

echo "\n--- phpinfo (filter) ---\n";
ob_start(); phpinfo(INFO_GENERAL); $info = ob_get_clean();
foreach (explode("\n", strip_tags($info)) as $line) {
    if (preg_match('/Server Root|Loaded Configuration|Server API|HTTP_ROOT|DOCUMENT_ROOT/i', $line)) {
        echo trim($line) . "\n";
    }
}
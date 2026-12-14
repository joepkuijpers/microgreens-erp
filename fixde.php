<?php
$f = __DIR__ . '/b14_water_irrigation.php';
$t = file_get_contents($f);
$t = str_replace("ini_set('display_errors', 0);", "ini_set('display_errors', 1);", $t);
file_put_contents($f, $t);
echo "display_errors now: " . (strpos($t,"display_errors', 1")!==false ? "1 (zichtbaar)" : "1 NOT set") . PHP_EOL;
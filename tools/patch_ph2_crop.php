<?php
$f = __DIR__ . '/../brix_measurement_details.php';
$src = file_get_contents($f);
$q = chr(39);
$old = "htmlspecialchars((string)" . chr(36) . "session[" . $q . "crop" . $q . "])";
$new = "htmlspecialchars((string)" . chr(36) . "session[" . $q . "crop_type" . $q . "])";
if (strpos($src, $old) !== false) {
    $src = str_replace($old, $new, $src);
    echo "Replaced: crop -> crop_type", PHP_EOL;
} else {
    echo "NOT FOUND: crop ref", PHP_EOL;
}
file_put_contents($f, $src);

<?php
// tools/show_pb.php — toont regels met nummer rond een punt.
$f = __DIR__ . '/../b08_freeze_dry.php';
$lines = file($f);
$from = 175; $to = 200;
for ($i = $from; $i <= $to && $i <= count($lines); $i++) {
    printf("%4d: %s\n", $i, rtrim($lines[$i-1]));
}
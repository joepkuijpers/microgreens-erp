<?php
// tools/check_arrow.php — toont bytes na 'Gezaaid ' om mojibake te zien.
$txt = file_get_contents(__DIR__ . '/../app/includes/header.php');
$pos = strpos($txt, 'Gezaaid ');
if ($pos === false) { echo "Gezaaid niet gevonden\n"; exit; }
$seg = substr($txt, $pos, 12);
echo "Ruwe bytes na 'Gezaaid ': " . bin2hex($seg) . "\n";
echo "Getoond: " . $seg . "\n";
// Goede UTF-8 pijl '→' = e2 86 92. Kapot = 3f (vraagteken) of 3f 27.
if (strpos($seg, "\xe2\x86\x92") !== false) echo "-> OK: echte UTF-8 pijl aanwezig.\n";
elseif (strpos($seg, "\x3f") !== false) echo "-> KAPOT: vraagteken op plek van pijl (mojibake).\n";
else echo "-> Onbekend, bekijk hex hierboven.\n";
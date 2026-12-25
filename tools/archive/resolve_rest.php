<?php
// tools/resolve_rest.php — los resterende conflicten op: overal JOUW kant (Stashed).
// Reden: de stash is het op Live bewezen werkende bestand. Syntax-check per bestand.
$files = [
  'b07.php','b08_freeze_dry.php','b13.php','b13_energy.php','b13_utility.php',
  'b14.php','b14_water_irrigation.php','b30_admin_time.php','b31_archive.php',
  'dashboard_full.php','settings/climate_toggle.php',
];
$root = __DIR__ . '/..';
foreach ($files as $rel) {
    $f = "$root/$rel";
    if (!file_exists($f)) { echo "$rel: ontbreekt\n"; continue; }
    $lines = file($f); $out = []; $mode = 'keep'; $n = 0;
    foreach ($lines as $ln) {
        if (preg_match('/^<<<<<<< /', $ln)) { $mode = 'ours'; $n++; continue; }
        if (preg_match('/^=======$/', $ln)) { $mode = 'theirs'; continue; }
        if (preg_match('/^>>>>>>> /', $ln)) { $mode = 'keep'; continue; }
        if ($mode === 'ours') $out[] = $ln;        // alleen jouw kant houden
        elseif ($mode === 'keep') $out[] = $ln;
    }
    file_put_contents($f, implode('', $out));
    $syntax = shell_exec("php -l " . escapeshellarg($f) . " 2>&1");
    $ok = strpos($syntax, 'No syntax errors') !== false;
    echo sprintf("%-32s %d blok(s)  %s\n", $rel, $n, $ok ? 'OK' : 'SYNTAX-FOUT');
    if (!$ok) echo "    $syntax\n";
}
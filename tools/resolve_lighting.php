<?php
// tools/resolve_lighting.php — lighting_engine.php, beide blokken = jouw kant.
$f = __DIR__ . '/../app/includes/lighting_engine.php';
$choices = [1, 1];
$lines = file($f); $out = []; $idx = -1; $mode = 'keep';
foreach ($lines as $ln) {
    if (preg_match('/^<<<<<<< /', $ln)) { $idx++; $mode = 'ours'; continue; }
    if (preg_match('/^=======$/', $ln)) { $mode = 'theirs'; continue; }
    if (preg_match('/^>>>>>>> /', $ln)) { $mode = 'keep'; continue; }
    if ($mode === 'keep') { $out[] = $ln; continue; }
    $pick = $choices[$idx] ?? 1;
    if ($mode === 'ours' && $pick === 1) $out[] = $ln;
    if ($mode === 'theirs' && $pick === 2) $out[] = $ln;
}
file_put_contents($f, implode('', $out));
echo "lighting_engine.php: " . ($idx + 1) . " blokken opgelost.\n";
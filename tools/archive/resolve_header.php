<?php
// tools/resolve_header.php — kiest per conflictblok in header.php.
// Keuzes: 1 = jouw kant (Stashed), 2 = remote (Updated upstream).
$f = __DIR__ . '/../app/includes/header.php';
$choices = [1, 1, 1, 1, 2];  // blok 1-4 jouw, blok 5 remote (emoji)
$lines = file($f);
$out = []; $idx = -1; $mode = 'keep';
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
echo "header.php: " . ($idx + 1) . " blokken opgelost.\n";
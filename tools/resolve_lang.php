<?php
// tools/resolve_lang.php — lost taalconflicten op door BEIDE kanten te houden.
// Veilig voor assoc-arrays met unieke keys (jouw b35/b36 vs remote-keys).
$dir = __DIR__ . '/../app/languages';
foreach (['de','en','es','fr','it','nl'] as $lang) {
    $f = "$dir/$lang.php";
    if (!file_exists($f)) { echo "$lang: ontbreekt\n"; continue; }
    $lines = file($f);
    $out = []; $inOurs = false; $inTheirs = false; $markers = 0;
    foreach ($lines as $ln) {
        if (preg_match('/^<<<<<<< /', $ln)) { $inOurs = true; $markers++; continue; }
        if (preg_match('/^=======$/', $ln)) { $inOurs = false; $inTheirs = true; continue; }
        if (preg_match('/^>>>>>>> /', $ln)) { $inTheirs = false; continue; }
        $out[] = $ln; // inhoud van beide blokken blijft staan
    }
    file_put_contents($f, implode('', $out));
    echo "$lang: $markers conflictblok(ken) opgelost (beide kanten gehouden)\n";
}
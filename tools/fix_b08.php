<?php
// tools/fix_b08.php — verwijdert de losse catch-regel na de runningProcesses-catch.
$f = __DIR__ . '/../b08_freeze_dry.php';
$lines = file($f);
$out = []; $skipNext = false;
foreach ($lines as $ln) {
    if ($skipNext && strpos($ln, '} catch (Exception $e) { $machines = []; }') !== false) {
        $skipNext = false;   // deze overtollige regel overslaan
        continue;
    }
    $skipNext = (strpos($ln, '} catch (Exception $e) { $runningProcesses = []; }') !== false);
    $out[] = $ln;
}
file_put_contents($f, implode('', $out));
echo "b08_freeze_dry.php: losse catch-regel verwijderd.\n";
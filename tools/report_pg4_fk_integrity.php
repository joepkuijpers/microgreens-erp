<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL . PHP_EOL;

// 1 · PRAGMA foreign_key_check (standaardbewijs)
echo "=== PRAGMA foreign_key_check ===" . PHP_EOL;
$vio = db()->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "Schendingen: " . count($vio) . " (verwacht: 0)" . PHP_EOL;
foreach ($vio as $v) { echo "  SCHENDING: tabel {$v['table']} rowid {$v['rowid']} → parent {$v['parent']}" . PHP_EOL; }

// 2 · Telling per FK: kind-kolom → oudertabel.ouder-kolom
echo PHP_EOL . "=== FK-TELLING PER RELATIE (kind-kant) ===" . PHP_EOL;
$tables = db()->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$totalFk = 0; $totalOrphans = 0;
foreach ($tables as $t) {
    $fks = db()->query("PRAGMA foreign_key_list({$t['name']})")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($fks as $fk) {
        $totalFk++;
        // orphans: LEFT JOIN op kind-tabel
        $q = "SELECT COUNT(*) c FROM [{$t['name']}] k LEFT JOIN [{$fk['table']}] p ON k.[{$fk['from']}] = p.[{$fk['to']}] WHERE k.[{$fk['from']}] IS NOT NULL AND p.[{$fk['to']}] IS NULL";
        $orph = db()->query($q)->fetchColumn();
        $status = $orph > 0 ? "  <-- ORPHANS!" : "";
        if ($orph > 0) $totalOrphans++;
        printf("  %-28s %-22s -> %-22s %-12s orphans=%d%s\n", $t['name'], $fk['from'], $fk['table'] . '.' . $fk['to'], $fk['on_update'] ?? '', $orph, $status);
    }
}
echo PHP_EOL . "Totaal FK-relaties: {$totalFk} | relaties met orphans: {$totalOrphans}" . PHP_EOL;

// 3 · BROKEN-ouder-audit (beide kanten — patroon uit sessie 4)
echo PHP_EOL . "=== BROKEN-OUDER-AUDIT (ouder-kant) ===" . PHP_EOL;
$broken = 0;
foreach ($tables as $t) {
    $fks = db()->query("PRAGMA foreign_key_list({$t['name']})")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($fks as $fk) {
        // oudertabel bestaat?
        $p = db()->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
        $p->execute([$fk['table']]);
        if (!$p->fetch()) {
            echo "  BROKEN: {$t['name']}.{$fk['from']} -> oudertabel '{$fk['table']}' BESTAAT NIET" . PHP_EOL; $broken++; continue;
        }
        // ouder-kolom bestaat?
        $cols = db()->query("PRAGMA table_info([{$fk['table']}])")->fetchAll(PDO::FETCH_ASSOC);
        $hasCol = false; foreach ($cols as $c) { if (strcasecmp($c['name'], $fk['to']) === 0) { $hasCol = true; } }
        if (!$hasCol) { echo "  BROKEN: {$t['name']}.{$fk['from']} -> kolom '{$fk['table']}.{$fk['to']}' BESTAAT NIET" . PHP_EOL; $broken++; }
    }
}
echo "BROKEN-ouder-gevallen: {$broken} (verwacht: 0 — de 5 uit 068 zijn hersteld in 069)" . PHP_EOL;
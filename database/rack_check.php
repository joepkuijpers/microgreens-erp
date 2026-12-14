<?php
/**
 * P-A3 · rack_check.php
 * Rack-naam-inventarisatie over join-tabellen (R10, R11)
 * Gebruik: php database\rack_check.php
 * Read-only: alleen SELECT, geen wijzigingen.
 */

$db_path = __DIR__ . '/MicrogreensERP_Live.sqlite';
if (!file_exists($db_path)) {
    $db_path = dirname(__DIR__) . '/MicrogreensERP_Live.sqlite';
}
if (!file_exists($db_path)) {
    die("FOUT: Database niet gevonden. Gevonden op: $db_path\n");
}

$sdb = new SQLite3($db_path);
$sdb->exec('PRAGMA foreign_keys=ON');

// ─── 1. Waarheid: welke racks bestaan er echt? ───
$racks_table = null;
$r = $sdb->query("SELECT name FROM sqlite_master WHERE type='table' AND name='racks'");
if ($r->fetchArray()) { $racks_table = 'racks'; }

if (!$racks_table) {
    die("FOUT: tabel 'racks' niet gevonden — kan rack-namen niet verifiëren.\n");
}

// Naam-kolom van racks automatisch opzoeken
$name_col = null;
$cols = [];
$res = $sdb->query("PRAGMA table_info('racks')");
while ($c = $res->fetchArray(SQLITE3_ASSOC)) { $cols[] = $c['name']; }
foreach (['name','rack_name','rackname','title'] as $cand) {
    if (in_array($cand, $cols, true)) { $name_col = $cand; break; }
}
if (!$name_col) {
    die("FOUT: geen duidelijke naam-kolom in 'racks'. Gevonden kolommen: " . implode(', ', $cols) . "\n");
}

// Alle echte rack-namen in een set
$real = [];
$res = $sdb->query("SELECT DISTINCT \"$name_col\" AS n FROM racks WHERE \"$name_col\" IS NOT NULL");
while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $real[trim($row['n'])] = true; }
$real_count = count($real);

echo "══════════════════════════════════════════════════════\n";
echo " P-A3 · rack_check.php — Rack-naam-inventarisatie (R10/R11)\n";
echo "══════════════════════════════════════════════════════\n";
echo " Database: $db_path\n";
echo " Echte racks in 'racks.$name_col': $real_count\n";
echo " Echte rack-namen: " . implode(', ', array_keys($real)) . "\n";
echo "──────────────────────────────────────────────────────\n";

// ─── 2. Vind alle tabellen met een rack_id TEXT-kolom ───
$tabellen = [];
$res = $sdb->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $tabellen[] = $row['name']; }

$problems = [];
$scanned = 0;

foreach ($tabellen as $table) {
    if ($table === 'racks') { continue; }
    $cols = [];
    $res = $sdb->query("PRAGMA table_info('$table')");
    $has_rack_id = false;
    while ($c = $res->fetchArray(SQLITE3_ASSOC)) {
        if (strtolower($c['name']) === 'rack_id') { $has_rack_id = true; break; }
    }
    if (!$has_rack_id) { continue; }
    $scanned++;

    // Alle gebruikte rack-namen in deze tabel
    $used = [];
    $res = $sdb->query("SELECT DISTINCT rack_id FROM '$table' WHERE rack_id IS NOT NULL AND CAST(rack_id AS TEXT) != ''");
    while ($row = $res->fetchArray(SQLITE3_NUM)) { $used[] = trim($row[0]); }

    // Welke bestaan NIET in racks?
    $dangling = [];
    foreach ($used as $u) {
        if (!isset($real[$u])) { $dangling[] = $u; }
    }

    if (!empty($dangling)) {
        $problems[] = ['table' => $table, 'dangling' => $dangling, 'used' => $used];
    }
}

echo " Tabellen met rack_id gecontroleerd: $scanned\n";
echo " Tabellen met WEES-namen (niet in racks): " . count($problems) . "\n";
echo "──────────────────────────────────────────────────────\n";

if (empty($problems)) {
    echo " GEEN wees-namen. Elke rack_id komt voor in 'racks'.\n";
} else {
    foreach ($problems as $i => $p) {
        echo "\n[" . ($i + 1) . "] {$p['table']}.rack_id\n";
        echo "    gebruikte namen: " . implode(', ', $p['used']) . "\n";
        echo "    NIET in racks  : " . implode(', ', $p['dangling']) . "\n";
    }
    echo "\n──────────────────────────────────────────────────────\n";
    echo " ACTIE: Wees-namen = rack hernoemd/verwijderd, data blijft\n";
    echo "   verwijzen (R11). Opties: racks-record toevoegen, of namen\n";
    echo "   corrigeren, of rack-laag op id zetten (P-D2).\n";
}

// ─── 3. Info: racks die nergens gebruikt worden ───
$used_all = [];
foreach ($tabellen as $table) {
    if ($table === 'racks') { continue; }
    $res = $sdb->query("PRAGMA table_info('$table')");
    $has = false;
    while ($c = $res->fetchArray(SQLITE3_ASSOC)) { if (strtolower($c['name'])==='rack_id'){ $has=true; break; } }
    if (!$has) { continue; }
    $res = $sdb->query("SELECT DISTINCT rack_id FROM '$table' WHERE rack_id IS NOT NULL AND CAST(rack_id AS TEXT) != ''");
    while ($row = $res->fetchArray(SQLITE3_NUM)) { $used_all[trim($row[0])] = true; }
}
$unused = [];
foreach (array_keys($real) as $rn) { if (!isset($used_all[$rn])) { $unused[] = $rn; } }
if (!empty($unused)) {
    echo "\nINFO — racks in 'racks' die nergens gebruikt worden: " . implode(', ', $unused) . "\n";
}

echo "\n";
$sdb->close();
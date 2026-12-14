<?php
/**
 * P-A4 · contract_check.php
 * Toetst schema-contract (R12) tegen de live database.
 * Gebruik: php database\contract_check.php
 * Read-only: alleen PRAGMA, geen wijzigingen.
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

function table_cols(SQLite3 $sdb, string $t): array {
    $out = [];
    $res = $sdb->query("PRAGMA table_info('$t')");
    while ($c = $res->fetchArray(SQLITE3_ASSOC)) { $out[$c['name']] = $c; }
    return $out;
}
function table_exists(SQLite3 $sdb, string $t): bool {
    $r = $sdb->querySingle("SELECT name FROM sqlite_master WHERE type='table' AND name='$t'");
    return $r ? true : false;
}

$pass = 0;
$fail = [];

function check(bool $ok, string $label, int &$pass, array &$fail): void {
    if ($ok) { $pass++; echo "  [OK]   $label\n"; }
    else { $fail[] = $label; echo "  [FOUT] $label\n"; }
}

echo "══════════════════════════════════════════════════════\n";
echo " P-A4 · contract_check.php — Schema-contract (R12)\n";
echo "══════════════════════════════════════════════════════\n";
echo " Database: $db_path\n";
echo "──────────────────────────────────────────────────────\n";

// ── POSITIEF: kolom MOET bestaan ──
echo "\nA. Verplichte kolommen:\n";
$must = [
    ['inventory', 'item_name'],
    ['suppliers', 'certificate_expiry'],
    ['climate_data', 'rack_id'],
    ['production_outputs', 'produced_at'],
    ['finished_inventory', 'production_batch_id'],
    ['racks', 'name'],
];
foreach ($must as [$t, $c]) {
    if (!table_exists($sdb, $t)) { check(false, "$t.$c (tabel $t ontbreekt)", $pass, $fail); continue; }
    check(isset(table_cols($sdb, $t)[$c]), "$t.$c bestaat", $pass, $fail);
}

// ── NEGATIEF: kolom mag NIET bestaan ──
echo "\nB. Verboden kolommen:\n";
$forbidden = [
    ['production_batches', 'is_active'],
    ['production_outputs', 'output_id'],
    ['production_outputs', 'created_at'],
    ['inventory', 'name'],
    ['suppliers', 'certification_expiry'],
];
foreach ($forbidden as [$t, $c]) {
    if (!table_exists($sdb, $t)) { check(true, "$t.$c afwezig (tabel $t er niet)", $pass, $fail); continue; }
    check(!isset(table_cols($sdb, $t)[$c]), "$t.$c NIET aanwezig", $pass, $fail);
}

// ── RACK-LAAG: racks.name + wees-controle ──
echo "\nC. Rack-laag (R10/R11):\n";
if (table_exists($sdb, 'racks')) {
    $real = [];
    $res = $sdb->query("SELECT DISTINCT name FROM racks WHERE name IS NOT NULL");
    while ($row = $res->fetchArray(SQLITE3_NUM)) { $real[trim($row[0])] = true; }
    echo "  racks.name = " . implode(', ', array_keys($real)) . "\n";

    $tabellen = [];
    $res = $sdb->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $tabellen[] = $row['name']; }

    foreach ($tabellen as $t) {
        if ($t === 'racks') { continue; }
        if (!isset(table_cols($sdb, $t)['rack_id'])) { continue; }
        $res = $sdb->query("SELECT DISTINCT rack_id FROM '$t' WHERE rack_id IS NOT NULL AND CAST(rack_id AS TEXT) != ''");
        $dangling = [];
        while ($row = $res->fetchArray(SQLITE3_NUM)) {
            $v = trim($row[0]);
            if (!isset($real[$v])) { $dangling[] = $v; }
        }
        check(empty($dangling), "$t.rack_id → alle namen in racks" .
            ($dangling ? " (wees: " . implode(', ', $dangling) . ")" : ""), $pass, $fail);
    }
} else {
    check(false, "racks-tabel bestaat", $pass, $fail);
}

// ── RAPPORT ──
echo "\n──────────────────────────────────────────────────────\n";
echo " Gecheckt: " . ($pass + count($fail)) . " · OK: $pass · FOUT: " . count($fail) . "\n";
if (!empty($fail)) {
    echo " Aandachtspunten:\n";
    foreach ($fail as $f) { echo "   - $f\n"; }
} else {
    echo " Schema-contract volledig nageleefd.\n";
}
echo "\n";
$sdb->close();
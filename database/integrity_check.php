<?php
/**
 * P-A1 · integrity_check.php
 * Detecteert TEXT-kolommen met FK/numerieke inhoud (R6)
 * Gebruik: php database\integrity_check.php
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

function looks_like_fk_column(string $col_name): bool {
    $lower = strtolower($col_name);
    return $lower === 'id'
        || str_ends_with($lower, '_id')
        || str_ends_with($lower, '_ids')
        || preg_match('/_\d+_id$/', $lower);
}

$issues = [];
$tabellen = [];
$result = $sdb->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    $tabellen[] = $row['name'];
}
$total = count($tabellen);

foreach ($tabellen as $table) {
    $cols = [];
    $res = $sdb->query("PRAGMA table_info('$table')");
    while ($col = $res->fetchArray(SQLITE3_ASSOC)) { $cols[] = $col; }

    $fk_columns = [];
    $res = $sdb->query("PRAGMA foreign_key_list('$table')");
    while ($fk = $res->fetchArray(SQLITE3_ASSOC)) {
        $fk_columns[$fk['from']] = ['table' => $fk['table'], 'column' => $fk['to']];
    }

    foreach ($cols as $col) {
        $col_name = $col['name'];
        $col_type = strtoupper($col['type']);
        if ($col_type !== 'TEXT' && $col_type !== '') { continue; }
        if ($col_name === 'id' && $col['pk'] === 1) { continue; }

        $reasons = [];
        if (isset($fk_columns[$col_name])) {
            $fk = $fk_columns[$col_name];
            $reasons[] = "FK → {$fk['table']}.{$fk['column']} maar type=TEXT";
        }
        if (looks_like_fk_column($col_name)) {
            $reasons[] = "Naam suggereert FK-verwijzing";
        }

        $sample = $sdb->querySingle("SELECT COUNT(*) FROM '$table' WHERE \"$col_name\" IS NOT NULL AND \"$col_name\" != ''");
        if ($sample > 0) {
            $numeric_count = $sdb->querySingle(
                "SELECT COUNT(*) FROM '$table' WHERE \"$col_name\" IS NOT NULL AND \"$col_name\" != '' AND CAST(\"$col_name\" AS TEXT) = CAST(CAST(\"$col_name\" AS REAL) AS TEXT)"
            );
            if ($numeric_count > 0 && $numeric_count == $sample) {
                $reasons[] = "Alle $sample rijen numeriek (had INTEGER moeten zijn)";
            } elseif ($numeric_count > 0) {
                $pct = round(($numeric_count / $sample) * 100);
                $reasons[] = "$numeric_count/$sample rijen ($pct%) numeriek (gemengd)";
            }
        }

        if (!empty($reasons)) {
            $issues[] = ['table' => $table, 'column' => $col_name, 'type' => $col_type ?: '(geen type)', 'reasons' => $reasons];
        }
    }
}

echo "══════════════════════════════════════════════════════\n";
echo " P-A1 · integrity_check.php — TEXT/FK-scan (R6)\n";
echo "══════════════════════════════════════════════════════\n";
echo " Database: $db_path\n";
echo " Tabellen gecontroleerd: $total\n";
echo " Verdachte kolommen gevonden: " . count($issues) . "\n";
echo "──────────────────────────────────────────────────────\n";

if (empty($issues)) {
    echo " GEEN verdachte TEXT-kolommen. Schema schoon.\n";
} else {
    foreach ($issues as $i => $issue) {
        echo "\n[" . ($i + 1) . "] {$issue['table']}.{$issue['column']}  (type: {$issue['type']})\n";
        foreach ($issue['reasons'] as $r) { echo "    -> $r\n"; }
    }
    echo "\n──────────────────────────────────────────────────────\n";
    echo " ACTIE: Evalueer elke kolom. Overweeg:\n";
    echo "   - Type wijzigen naar INTEGER (via migratie)\n";
    echo "   - FK-constraint toevoegen\n";
    echo "   - Of: bewust TEXT laten + documenteren in schema-contract\n";
}

echo "\n";

// ─── STEEKPROEF: wat zit er echt in de verdachte kolommen? ───
echo "\n--- STEEKPROEF (wat zit er echt in?) ---\n";
$check = [
    ['production_batches', 'rack_id'],
    ['climate_data', 'rack_id'],
    ['sensor_readings', 'sensor_id'],
    ['user_activity_log', 'user_id'],
];
foreach ($check as [$t, $c]) {
    $n = $sdb->querySingle("SELECT COUNT(*) FROM '$t'");
    $s = $sdb->query("SELECT \"$c\" FROM '$t' WHERE \"$c\" IS NOT NULL AND \"$c\" != '' LIMIT 3");
    $vals = [];
    while ($r = $s->fetchArray(SQLITE3_NUM)) { $vals[] = "'" . $r[0] . "'"; }
    echo "$t.$c  (rijen: $n)  voorbeeld: " . implode(', ', $vals) . "\n";
}

$sdb->close();
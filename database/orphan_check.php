<?php
/**
 * P-A2 · orphan_check.php
 * Orphan-scan over elke HARDE FK-kolom (R7)
 * Gebruik: php database\orphan_check.php
 * Read-only: doet alleen SELECT, geen wijzigingen.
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

$tabellen = [];
$result = $sdb->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    $tabellen[] = $row['name'];
}

$orphans = [];
$fk_count = 0;

foreach ($tabellen as $table) {
    // Haal alle HARDE FK's van deze tabel op
    $res = $sdb->query("PRAGMA foreign_key_list('$table')");
    while ($fk = $res->fetchArray(SQLITE3_ASSOC)) {
        $fk_count++;
        $child_col   = $fk['from'];   // kolom in deze (kind-)tabel
        $parent_table = $fk['table'];  // ouder-tabel
        $parent_col   = $fk['to'];     // kolom in ouder-tabel

        // Orphan = kind-rij met waarde die niet NULL/leeg is,
        // en NIET voorkomt in de ouder-tabel.
        $sql = "SELECT COUNT(*) FROM \"$table\" c
                WHERE c.\"$child_col\" IS NOT NULL
                  AND CAST(c.\"$child_col\" AS TEXT) != ''
                  AND NOT EXISTS (
                      SELECT 1 FROM \"$parent_table\" p
                      WHERE p.\"$parent_col\" = c.\"$child_col\"
                  )";
        $n = $sdb->querySingle($sql);

        if ($n > 0) {
            // Voorbeeld-waarden van de wegzwijkende verwijzingen
            $s = $sdb->query("SELECT DISTINCT c.\"$child_col\" FROM \"$table\" c
                WHERE c.\"$child_col\" IS NOT NULL
                  AND CAST(c.\"$child_col\" AS TEXT) != ''
                  AND NOT EXISTS (
                      SELECT 1 FROM \"$parent_table\" p
                      WHERE p.\"$parent_col\" = c.\"$child_col\"
                  ) LIMIT 5");
            $vals = [];
            while ($r = $s->fetchArray(SQLITE3_NUM)) { $vals[] = "'" . $r[0] . "'"; }

            $orphans[] = [
                'child'  => "$table.$child_col",
                'parent' => "$parent_table.$parent_col",
                'count'  => $n,
                'vals'   => $vals,
            ];
        }
    }
}

echo "══════════════════════════════════════════════════════\n";
echo " P-A2 · orphan_check.php — Orphan-scan (R7)\n";
echo "══════════════════════════════════════════════════════\n";
echo " Database: $db_path\n";
echo " Harde FK's gecontroleerd: $fk_count\n";
echo " FK's met orphans gevonden: " . count($orphans) . "\n";
echo "──────────────────────────────────────────────────────\n";

if (empty($orphans)) {
    echo " GEEN orphans. Elke harde FK verwijst naar bestaande ouders.\n";
} else {
    foreach ($orphans as $i => $o) {
        echo "\n[" . ($i + 1) . "] {$o['child']}  →  {$o['parent']}\n";
        echo "    orphans: {$o['count']}   voorbeeld-waarden: " . implode(', ', $o['vals']) . "\n";
    }
    echo "\n──────────────────────────────────────────────────────\n";
    echo " ACTIE: Elke orphan = verwijzing naar niet-bestaande ouder.\n";
    echo "   - Eerst back-up, dan repareren of wissen (R7: NOT NULL kan\n";
    echo "     alleen wissen → overweeg NULL-toestaan of soft-delete).\n";
}

echo "\n";
$sdb->close();
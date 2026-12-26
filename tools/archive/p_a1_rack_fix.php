<?php
// p_a1_rack_fix.php — R11: "Rack A" -> "RACK-A" (back-up + UPDATE + check)
require_once __DIR__ . '/app/includes/header.php';
echo "<pre>\n";

// 1) BACK-UP: DB-pad opzoeken en kopiëren met tijdstempel
$dbFile = $db->query("PRAGMA database_list")->fetch(PDO::FETCH_ASSOC)['file'];
echo "DB-bestand: $dbFile\n";
if ($dbFile && file_exists($dbFile)) {
    $bak = $dbFile . '.bak_' . date('Ymd_His');
    copy($dbFile, $bak);
    echo "Back-up gemaakt: $bak\n";
} else {
    echo "⚠ DB-pad niet gevonden — AFBREKEN (geen back-up).\n"; echo "</pre>"; exit;
}

// 2) UPDATE: alleen de exacte typo, niet de goede waarden aanraken
$upd = $db->prepare("UPDATE production_batches SET rack_id = 'RACK-A'
                     WHERE rack_id = 'Rack A'");
$upd->execute();
echo "Rijen bijgewerkt: " . $upd->rowCount() . "\n";

// 3) VERIFICATIE: mag geen ontkoppelde rack_id meer geven
$bad = (int)$db->query("SELECT COUNT(*) FROM production_batches
        WHERE rack_id IS NOT NULL
          AND rack_id NOT IN (SELECT name FROM racks)")->fetchColumn();
echo $bad === 0
   ? "✔ OK: 0 ontkoppelde rack_id meer.\n"
   : "⚠ Nog $bad ontkoppeld — handmatig kijken.\n";

echo "\n--- batch id=3 nu ---\n";
foreach ($db->query("SELECT id, rack_id FROM production_batches WHERE id=3") as $r)
    printf("  batch id=%s  rack_id=[%s]\n", $r['id'], $r['rack_id']);
echo "</pre>";
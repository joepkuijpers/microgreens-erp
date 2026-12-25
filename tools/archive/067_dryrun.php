<?php
// tools/067_dryrun.php — ALLEEN LEZEN. Wijzigt niets. Veilig om herhaald te draaien.
// Doel: vóór de 067-rebuild zien of alles schoon is. GO/NO-GO-advies bovenaan.
// Uitvoeren: set ERP_ENV=production && php tools\067_dryrun.php

$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo "DB: $dbPath\n";
echo "ERP_ENV: " . (getenv('ERP_ENV') ?: '(niet gezet -> Development)') . "\n\n";

$blockers = [];

// 1. huidig type van rack_id
$cols = $db->query("PRAGMA table_info(production_batches)")->fetchAll(PDO::FETCH_ASSOC);
$cur = null;
foreach ($cols as $c) if ($c['name'] === 'rack_id') $cur = strtoupper($c['type']);
echo "1. rack_id-type nu: " . ($cur ?? 'ONTBREKEND') . "\n";
if ($cur === 'INTEGER') { echo "   -> al INTEGER, rebuild niet nodig.\n"; exit(0); }
if ($cur === null) { $blockers[] = "rack_id-kolom ontbreekt (draai eerst 062)"; }

// 2. niet-numerieke waarden die NULL worden
$bad = $db->query("SELECT COUNT(*) c FROM production_batches
    WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*'")->fetch(PDO::FETCH_ASSOC)['c'];
echo "2. Niet-numerieke rack_id (worden NULL): $bad\n";
if ($bad > 0) {
    $blockers[] = "$bad rij(en) met niet-numerieke rack_id verliezen hun rack-verwijzing";
    echo "   Voorbeelden:\n";
    $ex = $db->query("SELECT id, rack_id FROM production_batches
        WHERE rack_id IS NOT NULL AND rack_id NOT GLOB '[0-9]*' LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ex as $r) echo "     id={$r['id']} rack_id='{$r['rack_id']}'\n";
}

// 3. geldige numerieke rack_id's: bestaan ze in racks?
$orphan = $db->query("SELECT COUNT(*) c FROM production_batches pb
    WHERE pb.rack_id GLOB '[0-9]*' AND pb.rack_id NOT IN (SELECT id FROM racks)")->fetch(PDO::FETCH_ASSOC)['c'];
echo "3. Numerieke rack_id zonder bijbehorend rack (wezigen): $orphan\n";
if ($orphan > 0) $blockers[] = "$orphan numerieke rack_id wijzen naar onbestaand rack";

// 4. trigger- en index-inventaris (moet na rebuild gelijk zijn)
$trigs = $db->query("SELECT name FROM sqlite_master WHERE type='trigger'
    AND tbl_name='production_batches' AND sql IS NOT NULL ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$idxs  = $db->query("SELECT name FROM sqlite_master WHERE type='index'
    AND tbl_name='production_batches' AND sql IS NOT NULL ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
echo "4. Triggers nu: " . count($trigs) . " | Indexen nu: " . count($idxs) . "\n";
echo "   Triggers: " . implode(', ', $trigs) . "\n";
echo "   Indexen:  " . (count($idxs) ? implode(', ', $idxs) : '(geen)') . "\n";

// 5. FK-integriteit van de hele DB (read-only)
$fk = $db->query("PRAGMA foreign_key_check")->fetchAll(PDO::FETCH_ASSOC);
echo "5. FK-schendingen (hele DB): " . count($fk) . "\n";
foreach ($fk as $r) echo "     " . json_encode($r) . "\n";
if (count($fk) > 0) $blockers[] = count($fk) . " FK-schending(en) — eerst oplossen";

// ─── ADVIES ────────────────────────────────────────────────────────
echo "\n=== ADVIES ===\n";
if (!$blockers) {
    echo "GO — rebuild is veilig. Draai tools\\067_rack_id_int.php.\n";
} else {
    echo "NO-GO — los eerst op:\n";
    foreach ($blockers as $b) echo "  - $b\n";
}
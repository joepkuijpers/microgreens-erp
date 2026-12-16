<?php
// Migratie 069 — P-G7 rest: organic-domein afmaken
// Test: Development eerst (nieuw PowerShell-venster, geen $env:ERP_ENV)
// Live: nieuwe sessie met $env:ERP_ENV="production"

require_once __DIR__ . '/../app/includes/config.php';
$pdo = db();

echo "DB-pad: " . ERP_DB . "\n";   // VERIFICIEER: juiste DB (Development vs Live)

// ---------- Voorcheck ----------
$version = $pdo->query("SELECT version, status, applied_at FROM schema_migrations WHERE version='069'")->fetch();
if ($version) { die("069 bestaat al: {$version['status']} @ {$version['applied_at']}\n"); }

$pdo->exec("PRAGMA foreign_keys=OFF");

$pdo->beginTransaction();
try {

// helper: triggers+indexen op én rond een tabel (incl. bodies die ernaar verwijzen)
function collect_deps($pdo, $table) {
  return $pdo->query("SELECT type, name, tbl_name, sql FROM sqlite_master
                      WHERE type IN ('trigger','index') AND sql IS NOT NULL
                        AND (tbl_name = '$table' OR sql LIKE '%$table%')
                        AND name NOT LIKE 'sqlite_autoindex%'")->fetchAll();
}
function drop_deps($pdo, $deps) {
  foreach ($deps as $d) $pdo->exec("DROP " . strtoupper($d['type']) . " IF EXISTS \"" . $d['name'] . "\"");
}
function restore_deps($pdo, $deps) {
  foreach ($deps as $d) $pdo->exec($d['sql']);
}

// ---------- 0. Herstel 068-restanten: fase-triggers met oude tabelnaam ----------
$broken = $pdo->query("SELECT name, sql FROM sqlite_master
                       WHERE type='trigger' AND sql LIKE '%fdp_old_068%'")->fetchAll();
foreach ($broken as $b) {
  $pdo->exec("DROP TRIGGER IF EXISTS \"" . $b['name'] . "\"");
  $fixed = str_replace('"fdp_old_068"', 'freeze_dry_processes', $b['sql']);
  $pdo->exec($fixed);
  echo "fase-trigger hersteld: " . $b['name'] . "\n";
}
echo "068-restanten hersteld: " . count($broken) . " triggers\n";

// ---------- 0b. Scan: restverwijzingen naar suppliers_old_068 ----------
$left = $pdo->query("SELECT type, name, tbl_name FROM sqlite_master
                     WHERE sql LIKE '%suppliers_old_068%' AND name NOT LIKE 'sqlite_autoindex%'")->fetchAll();
foreach ($left as $l) {
  echo "restant suppliers_old_068: " . $l['type'] . " " . $l['name'] . " (op " . $l['tbl_name'] . ")\n";
}
$known = ['seed_lots','inventory','seed_inventory','cleaning_agents','cleaning_logs',
          'trg_seed_lots_cert_ins','trg_seed_lots_na_ins'];
foreach ($left as $l) {
  if (!in_array($l['tbl_name'], $known) && !in_array($l['name'], $known)) {
    throw new Exception("STOP: onbehandeld restant " . $l['type'] . " " . $l['name'] . " op " . $l['tbl_name']);
  }
}

$pdo->exec("DROP VIEW IF EXISTS v_batch_yield");

// ---------- 1. freeze_dry_processes: DEFAULT 'unknown' -> 'CONVENTIONAL' ----------
$ddl = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='freeze_dry_processes'")->fetchColumn();
$newDdl = str_replace("organic_status_snapshot TEXT DEFAULT 'unknown'",
                      "organic_status_snapshot TEXT DEFAULT 'CONVENTIONAL'", $ddl);
if ($newDdl === $ddl) { throw new Exception("STOP: DEFAULT-tekst niet aangetroffen in freeze_dry_processes."); }

$deps = collect_deps($pdo, 'freeze_dry_processes');
drop_deps($pdo, $deps);
$pdo->exec("ALTER TABLE freeze_dry_processes RENAME TO freeze_dry_processes_old_069");
$pdo->exec($newDdl);
$pdo->exec("INSERT INTO freeze_dry_processes SELECT * FROM freeze_dry_processes_old_069");
$pdo->exec("DROP TABLE freeze_dry_processes_old_069");
restore_deps($pdo, $deps);
echo "freeze_dry_processes: gerebuild, deps hersteld (" . count($deps) . ")\n";

// ---------- 2. seed_lots: normalisatie + CHECK + FK-fix ----------
$pdo->exec("UPDATE seed_lots SET organic_status = UPPER(TRIM(organic_status))");
$pdo->exec("UPDATE seed_lots SET organic_status = 'CERTIFIED' WHERE organic_status = 'ORGANIC'");
$pdo->exec("UPDATE seed_lots SET organic_status = 'PENDING' WHERE organic_status IN ('UNKNOWN','') OR organic_status IS NULL");
echo "seed_lots: data genormaliseerd\n";

$ddl = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='seed_lots'")->fetchColumn();
$ddl = str_replace('"suppliers_old_068"', 'suppliers', $ddl);
$newDdl = preg_replace("/\)\s*$/",
  ", CHECK (organic_status IN ('PENDING','CERTIFIED','NOT_AVAILABLE','CONVENTIONAL')))", $ddl, 1);
if ($newDdl === $ddl) { throw new Exception("STOP: sluitende haak seed_lots niet gevonden."); }

$deps = collect_deps($pdo, 'seed_lots');
drop_deps($pdo, $deps);
$pdo->exec("ALTER TABLE seed_lots RENAME TO seed_lots_old_069");
$pdo->exec($newDdl);
$pdo->exec("INSERT INTO seed_lots SELECT * FROM seed_lots_old_069");
$pdo->exec("DROP TABLE seed_lots_old_069");
restore_deps($pdo, $deps);
echo "seed_lots: CHECK + FK-fix gezet, deps hersteld (" . count($deps) . ")\n";

// ---------- 2b. FK-fix seed_inventory, cleaning_agents, cleaning_logs ----------
foreach (['seed_inventory','cleaning_agents','cleaning_logs'] as $tbl) {
  $ddl = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='$tbl'")->fetchColumn();
  if (strpos($ddl, 'suppliers_old_068') === false) { echo "$tbl: geen restant (overgeslagen)\n"; continue; }
  $newDdl = str_replace('"suppliers_old_068"', 'suppliers', $ddl);
  $deps = collect_deps($pdo, $tbl);
  drop_deps($pdo, $deps);
  $pdo->exec("ALTER TABLE $tbl RENAME TO {$tbl}_old_069");
  $pdo->exec($newDdl);
  $pdo->exec("INSERT INTO $tbl SELECT * FROM {$tbl}_old_069");
  $pdo->exec("DROP TABLE {$tbl}_old_069");
  restore_deps($pdo, $deps);
  echo "$tbl: FK-referentie hersteld, deps hersteld (" . count($deps) . ")\n";
}

// ---------- 3. seed_lots: BEFORE UPDATE-triggers ----------
$pdo->exec("CREATE TRIGGER trg_seed_lots_cert_upd
BEFORE UPDATE ON seed_lots
FOR EACH ROW WHEN NEW.organic_status = 'CERTIFIED'
  AND (NEW.certificate_number IS NULL OR NEW.certificate_valid_until IS NULL
       OR NEW.certificate_valid_until < date('now'))
BEGIN
  SELECT RAISE(ABORT, 'CERTIFIED vereist geldig certificaat (seed_lots UPDATE)');
END;");
$pdo->exec("CREATE TRIGGER trg_seed_lots_na_upd
BEFORE UPDATE ON seed_lots
FOR EACH ROW WHEN NEW.organic_status = 'NOT_AVAILABLE'
  AND (NEW.unavailable_reason IS NULL OR TRIM(NEW.unavailable_reason) = '')
BEGIN
  SELECT RAISE(ABORT, 'NOT_AVAILABLE vereist unavailable_reason (seed_lots UPDATE)');
END;");
echo "seed_lots: 2 UPDATE-triggers aangemaakt\n";

// ---------- 4. inventory: CHECK + DEFAULT + FK-fix ----------
$ddl = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='inventory'")->fetchColumn();
$ddl = str_replace('REFERENCES "suppliers_old_068"(id)', 'REFERENCES suppliers(id)', $ddl);
$newDdl = str_replace("organic_status TEXT DEFAULT 'UNKNOWN'",
  "organic_status TEXT DEFAULT 'PENDING' CHECK (organic_status IN ('PENDING','CERTIFIED','NOT_AVAILABLE','CONVENTIONAL'))",
  $ddl);
if ($newDdl === $ddl) { throw new Exception("STOP: organic_status-kolomdefinitie inventory niet aangetroffen."); }

$deps = collect_deps($pdo, 'inventory');
drop_deps($pdo, $deps);
$pdo->exec("ALTER TABLE inventory RENAME TO inventory_old_069");
$pdo->exec($newDdl);
$pdo->exec("INSERT INTO inventory SELECT * FROM inventory_old_069");
$pdo->exec("DROP TABLE inventory_old_069");
restore_deps($pdo, $deps);
echo "inventory: CHECK + DEFAULT 'PENDING' + FK-fix gezet, deps hersteld (" . count($deps) . ")\n";

// ---------- 5. batch_materials: FK op inventory_id (SOFT -> HARD) ----------
$ddl = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='batch_materials'")->fetchColumn();
$orph = $pdo->query("SELECT COUNT(*) FROM batch_materials bm
                     LEFT JOIN seed_inventory si ON si.id = bm.inventory_id
                     WHERE bm.inventory_id IS NOT NULL AND si.id IS NULL")->fetchColumn();
if ($orph > 0) { throw new Exception("batch_materials heeft $orph orphans op inventory_id — eerst opruimen."); }
$newDdl = preg_replace("/inventory_id\s+INTEGER\s*,/",
  "inventory_id INTEGER REFERENCES seed_inventory(id),", $ddl, 1, $count);
if ($count !== 1) { throw new Exception("STOP: kolomdefinitie inventory_id niet uniek gevonden in batch_materials (matches=$count)."); }

$deps = collect_deps($pdo, 'batch_materials');
drop_deps($pdo, $deps);
$pdo->exec("ALTER TABLE batch_materials RENAME TO batch_materials_old_069");
$pdo->exec($newDdl);
$pdo->exec("INSERT INTO batch_materials SELECT * FROM batch_materials_old_069");
$pdo->exec("DROP TABLE batch_materials_old_069");
restore_deps($pdo, $deps);
echo "batch_materials: FK op inventory_id gezet, deps hersteld (" . count($deps) . ")\n";

$pdo->exec("CREATE VIEW v_batch_yield AS
SELECT
    pb.id AS batch_id,
    pb.batch_code,
    pb.status,
    pb.current_phase,
    pb.planned_quantity,
    COUNT(DISTINCT h.id) AS harvest_count,
    COALESCE(SUM(h.weight_grams), 0) AS total_harvest_grams,
    COUNT(DISTINCT pu.id) AS packaging_count,
    COUNT(DISTINCT fi.id) AS finished_inventory_count,
    CASE
        WHEN pb.planned_quantity > 0
        THEN ROUND(COALESCE(SUM(h.weight_grams), 0) * 100.0 / pb.planned_quantity, 1)
        ELSE NULL
    END AS yield_pct
FROM production_batches pb
LEFT JOIN germination_records gr ON gr.production_batch_id = pb.id
LEFT JOIN harvests h ON h.germination_record_id = gr.id
LEFT JOIN finished_inventory fi ON fi.harvest_id = h.id
LEFT JOIN packaging_units pu ON pu.finished_inventory_id = fi.id
GROUP BY pb.id");
echo "view v_batch_yield: hersteld\n";

// ---------- 6. registratie ----------
$stmt = $pdo->prepare("INSERT INTO schema_migrations (version, description, status, applied_at)
                       VALUES ('069', ?, 'applied', datetime('now'))");
$stmt->execute(["P-G7 rest: CHECK seed_lots + UPDATE-triggers, CHECK+DEFAULT inventory, DEFAULT-fix freeze_dry, FK batch_materials.inventory_id, 068-restanten hersteld"]);
echo "schema_migrations: 069 geregistreerd\n";

$pdo->commit();
} catch (Exception $e) {
  $pdo->rollBack();
  die("ROLLBACK uitgevoerd: " . $e->getMessage() . "\n");
}

$pdo->exec("PRAGMA foreign_keys=ON");

// ---------- Verificatie (buiten de transactie) ----------
echo "\n--- VERIFICATIE ---\n";
foreach (['freeze_dry_processes','seed_lots','inventory','batch_materials'] as $t) {
  $sql = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='" . $t . "'")->fetchColumn();
  echo $t . ": " . (strpos($sql, "'PENDING','CERTIFIED','NOT_AVAILABLE','CONVENTIONAL'") !== false ? "CHECK aanwezig" : "GEEN CHECK!") . "\n";
}
$n = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='trigger' AND tbl_name='seed_lots'")->fetchColumn();
echo "Trigger-telling seed_lots: " . $n . "\n";
$fks = $pdo->query("PRAGMA foreign_key_list(batch_materials)")->fetchAll();
echo "FK-telling batch_materials: " . count($fks) . "\n";
$orph = $pdo->query("SELECT COUNT(*) FROM batch_materials bm LEFT JOIN seed_inventory si ON si.id=bm.inventory_id WHERE bm.inventory_id IS NOT NULL AND si.id IS NULL")->fetchColumn();
echo "orphan-check batch_materials: " . $orph . "\n";
$rest = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE (sql LIKE '%old_068%' OR sql LIKE '%old_069%') AND name NOT LIKE 'sqlite_autoindex%'")->fetchColumn();
echo "restanten old_068/old_069 in schema: " . $rest . "\n";
echo "KLAAR.\n";
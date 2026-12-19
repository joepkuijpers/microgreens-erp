<?php
// Migratie 068 — P-G7 organic-domein uniformiseren
// Doelset: PENDING, CERTIFIED, NOT_AVAILABLE, CONVENTIONAL
// Data-migratie VÓÓR de CHECK. Rebuild per tabel (suppliers, freeze_dry_processes).

require_once __DIR__ . '/../app/includes/config.php';
$pdo = db();

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

function q($pdo, string $sql, array $p = []) {
    $s = $pdo->prepare($sql); $s->execute($p); return $s;
}
function scalar($pdo, string $sql, array $p = []) {
    return q($pdo, $sql, $p)->fetchColumn();
}

$TARGET_SET = "('PENDING','CERTIFIED','NOT_AVAILABLE','CONVENTIONAL')";

// ---------- 0. Pre-checks ----------
echo "DB-pad-check:\n";
echo "  sqlite versie: " . $pdo->query('SELECT sqlite_version()')->fetchColumn() . "\n";

$already = scalar($pdo, "SELECT 1 FROM schema_migrations WHERE version='068'");
if ($already) { echo "068 al applied — stop.\n"; exit(0); }

// 1. Backup-forceren
echo "\nSTAP 1: maak eerst handmatig een bestandskopie van de sqlite-database (verkenner of Copy-Item).\n";
echo "Typ 'ja' om door te gaan na de kopie: ";
$stdin = trim(fgets(STDIN));
if (strtolower($stdin) !== 'ja') { echo "Gestopt — geen schrijfactie.\n"; exit(1); }

// 2. Afhankelijkheden dumpen + tonen
echo "\nSTAP 2: afhankelijkheden dumpen\n";
$deps = [];
foreach (['suppliers', 'freeze_dry_processes'] as $t) {
    $deps[$t] = [
        'triggers' => q($pdo, "SELECT name, sql FROM sqlite_master WHERE type='trigger' AND sql IS NOT NULL AND tbl_name=?", [$t])->fetchAll(),
        'views'    => q($pdo, "SELECT name, sql FROM sqlite_master WHERE type='view' AND sql LIKE ?", ["%$t%"])->fetchAll(),
        'indexes'  => q($pdo, "SELECT name, sql FROM sqlite_master WHERE type='index' AND sql IS NOT NULL AND tbl_name=?", [$t])->fetchAll(),
    ];
    foreach ($deps[$t] as $kind => $list) {
        echo "  $t $kind: " . count($list) . "\n";
    }
}

// 3. DDL's tonen
$ddlSuppliers = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='suppliers'")->fetchColumn();
$ddlFreeze    = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='freeze_dry_processes'")->fetchColumn();
echo "\nDDL suppliers:\n$ddlSuppliers\n";
echo "\nDDL freeze_dry_processes:\n$ddlFreeze\n";

// Helper: CHECK toevoegen aan originele DDL vóór de sluitende haak
function addCheck(string $ddl, string $col, string $set): string {
    $pos = strrpos($ddl, ')');
    if ($pos === false) { throw new RuntimeException("Geen sluitende haak in DDL"); }
    $before = rtrim(substr($ddl, 0, $pos));
    if (substr($before, -1) !== ',') { $before .= ','; }
    return $before . "\n    CHECK ($col IN $set)" . substr($ddl, $pos);
}

// FK-afdwinging uit tijdens rebuild (per connectie) — seed_lots.supplier_id wijst naar suppliers
$pdo->exec("PRAGMA foreign_keys=OFF");

$pdo->beginTransaction();

try {
    // ---------- 4. Data-migratie VÓÓR CHECK ----------
    echo "\nSTAP 4: data-migratie\n";
    $n = $pdo->exec("UPDATE suppliers SET organic_status='CERTIFIED' WHERE organic_status='ORGANIC'");
    echo "  suppliers ORGANIC->CERTIFIED: $n rij(en)\n";

    $n = $pdo->exec("UPDATE freeze_dry_processes SET organic_status_snapshot=
        CASE organic_status_snapshot
            WHEN 'organic' THEN 'CERTIFIED'
            WHEN 'conventional' THEN 'CONVENTIONAL'
            WHEN 'unknown' THEN 'PENDING'
            ELSE organic_status_snapshot END
        WHERE organic_status_snapshot NOT IN $TARGET_SET");
    echo "  freeze_dry_processes genormaliseerd: $n rij(en)\n";

    // ---------- 5. Rebuild suppliers ----------
    echo "\nSTAP 5: rebuild suppliers\n";
    foreach ($deps['suppliers']['triggers'] as $trg) {
        $pdo->exec("DROP TRIGGER IF EXISTS " . $trg['name']);
        echo "  trigger gedropt: {$trg['name']}\n";
    }
    foreach ($deps['suppliers']['indexes'] as $idx) {
        $pdo->exec("DROP INDEX IF EXISTS " . $idx['name']);
        echo "  index gedropt: {$idx['name']}\n";
    }
    $newSuppliers = str_replace("DEFAULT 'UNKNOWN'", "DEFAULT 'PENDING'", $ddlSuppliers);
    $newSuppliers = addCheck($newSuppliers, 'organic_status', $TARGET_SET);
    echo "  nieuwe DDL:\n$newSuppliers\n";
    $pdo->exec("ALTER TABLE suppliers RENAME TO suppliers_old_068");
    $pdo->exec($newSuppliers);
    $pdo->exec("INSERT INTO suppliers (id, name, contact_email, certificate_code, certificate_expiry, organic_status, is_skal_validated)
                SELECT id, name, contact_email, certificate_code, certificate_expiry, organic_status, is_skal_validated
                FROM suppliers_old_068");
    $pdo->exec("DROP TABLE suppliers_old_068");
    echo "  suppliers herbouwd, rijen: " . scalar($pdo, "SELECT COUNT(*) FROM suppliers") . "\n";
    foreach ($deps['suppliers']['triggers'] as $trg) {
        $pdo->exec($trg['sql']);
        echo "  trigger teruggezet: {$trg['name']}\n";
    }
    foreach ($deps['suppliers']['indexes'] as $idx) {
        $pdo->exec($idx['sql']);
        echo "  index teruggezet: {$idx['name']}\n";
    }

    // ---------- 6. Rebuild freeze_dry_processes ----------
    echo "\nSTAP 6: rebuild freeze_dry_processes\n";
    foreach ($deps['freeze_dry_processes']['triggers'] as $trg) {
        $pdo->exec("DROP TRIGGER IF EXISTS " . $trg['name']);
        echo "  trigger gedropt: {$trg['name']}\n";
    }
    $newFreeze = addCheck($ddlFreeze, 'organic_status_snapshot', $TARGET_SET);
    $pdo->exec("ALTER TABLE freeze_dry_processes RENAME TO fdp_old_068");
    $pdo->exec($newFreeze);
    $cols = [];
    foreach ($pdo->query("PRAGMA table_info(fdp_old_068)") as $c) { $cols[] = $c['name']; }
    $colList = implode(', ', $cols);
    $pdo->exec("INSERT INTO freeze_dry_processes ($colList) SELECT $colList FROM fdp_old_068");
    $pdo->exec("DROP TABLE fdp_old_068");
    echo "  freeze_dry_processes herbouwd, rijen: " . scalar($pdo, "SELECT COUNT(*) FROM freeze_dry_processes") . "\n";
    foreach ($deps['freeze_dry_processes']['triggers'] as $trg) {
        $pdo->exec($trg['sql']);
        echo "  trigger teruggezet: {$trg['name']}\n";
    }

    // ---------- 7. Migratie registreren ----------
    $pdo->exec("INSERT INTO schema_migrations (version, description, status, applied_at) VALUES ('068', 'P-G7 organic-domein uniform', 'applied', datetime('now'))");
    echo "\n068 geregistreerd.\n";

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "\nROLLED BACK: " . $e->getMessage() . "\n";
    exit(1);
}

$pdo->exec("PRAGMA foreign_keys=ON");

// ---------- 8. Verificatie ----------
echo "\nSTAP 8: verificatie\n";
foreach (['suppliers.organic_status', 'freeze_dry_processes.organic_status_snapshot'] as $pair) {
    [$t, $c] = explode('.', $pair);
    $s = q($pdo, "SELECT $c v, COUNT(*) n FROM $t GROUP BY v");
    echo "  $pair:\n";
    while ($r = $s->fetch()) echo "    {$r['v']} = {$r['n']}\n";
}
echo "\nKlaar. Daarna: CHECK-constraints controleren + browserbewijs.\n";
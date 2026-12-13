<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B36', 'read');

require_once __DIR__ . '/app/includes/header.php';
$tables = [
    'production_batches',
    'batch_materials',
    'water_measurements',
    'utility_logs',
];

$rows = [];
foreach ($tables as $t) {
    $r = db()->query("SELECT
            COUNT(*) AS totaal,
            SUM(retention_until IS NOT NULL AND retention_until >  datetime('now')) AS actief,
            SUM(retention_until IS NOT NULL AND retention_until <= datetime('now')) AS verlopen,
            SUM(retention_until IS NULL) AS geen_datum,
            MIN(CASE WHEN retention_until <= datetime('now') THEN retention_until END) AS laatste_verloop
        FROM $t")->fetch(PDO::FETCH_ASSOC);
    $rows[$t] = $r;
}
?>
<h1><?= __('module_b36') ?></h1>
<p class="muted">HACCP-retentietermijn = 24 maanden na herkomstdatum. Verlopen gegevens worden niet fysiek verwijderd (traceerbaarheid).</p>

<table class="grid">
    <thead>
        <tr>
            <th>Tabel</th><th>Totaal</th><th>Actief</th>
            <th>Verlopen</th><th>Geen datum</th><th>Laatste verloop</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $t => $r): ?>
        <tr>
            <td><?= htmlspecialchars($t) ?></td>
            <td><?= (int)$r['totaal'] ?></td>
            <td><?= (int)$r['actief'] ?></td>
            <td class="<?= (int)$r['verlopen'] > 0 ? 'warn' : '' ?>"><?= (int)$r['verlopen'] ?></td>
            <td class="<?= (int)$r['geen_datum'] > 0 ? 'muted' : '' ?>"><?= (int)$r['geen_datum'] ?></td>
            <td><?= $r['laatste_verloop'] ? htmlspecialchars($r['laatste_verloop']) : '—' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
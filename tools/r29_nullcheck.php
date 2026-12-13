<?php
// tools/r29_nullcheck.php — welke rijen hebben geen retentiedatum?
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== production_batches zonder started_at ===\n";
$rows = $db->query("SELECT id, batch_code, status, started_at, is_demo
    FROM production_batches WHERE started_at IS NULL OR started_at = ''")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    printf("  id=%-3s code=%-14s status=%-12s is_demo=%s\n",
        $r['id'], $r['batch_code'], $r['status'] ?? '-', $r['is_demo']);
}
echo "  Aantal: " . count($rows) . "\n";

echo "\n=== batch_materials zonder afleidbare datum ===\n";
$rows = $db->query("SELECT bm.id, bm.batch_id, pb.started_at
    FROM batch_materials bm
    LEFT JOIN production_batches pb ON pb.id = bm.batch_id
    WHERE bm.retention_until IS NULL")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    printf("  bm.id=%-3s batch_id=%-4s parent.started_at=%s\n",
        $r['id'], $r['batch_id'] ?? 'NULL', $r['started_at'] ?? 'GEEN PARENT');
}
echo "  Aantal: " . count($rows) . "\n";
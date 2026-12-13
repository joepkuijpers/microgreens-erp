<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("PRAGMA foreign_keys=ON");

$eventId = (int)($argv[1] ?? 1);
$stmt = $db->prepare("
    SELECT sl.id AS lot_id, sl.variety, pb.batch_code,
           pb.started_at AS production_date, sl.organic_status
    FROM recall_trace rt
    JOIN production_batches pb ON pb.id = rt.production_batch_id
    JOIN batch_materials bm    ON bm.batch_id = pb.id
    JOIN seed_inventory si     ON si.id = bm.inventory_id
    JOIN seed_lots sl          ON sl.id = si.seed_lot_id
    WHERE rt.recall_event_id = :event_id
      AND rt.direction = 'BACKWARD'
");
$stmt->execute([':event_id' => $eventId]);

$rows = $stmt->fetchAll();
if (!$rows) { echo "Geen resultaten voor event_id=$eventId\n"; exit; }

foreach ($rows as $r) {
    printf("lot=%-4s %-20s %-12s %s  %s\n",
        $r['lot_id'], $r['variety'], $r['batch_code'],
        $r['production_date'], $r['organic_status']);
}
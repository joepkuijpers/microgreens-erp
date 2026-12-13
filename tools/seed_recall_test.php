<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("PRAGMA foreign_keys=ON");

echo "DB: $dbPath\n";

$db->exec("INSERT INTO recall_events (event_code, reason, initiated_by)
           VALUES ('RCL-2026-001', 'Test: mogelijke besmetting zaadlot', 1)");
$eventId = (int)$db->lastInsertId();

$batchId = (int)$db->query("SELECT id FROM production_batches LIMIT 1")->fetchColumn();
if (!$batchId) { echo "Geen batches gevonden.\n"; exit; }

$db->exec("INSERT INTO recall_trace (recall_event_id, production_batch_id, direction)
           VALUES ($eventId, $batchId, 'BACKWARD')");

echo "OK: event_id=$eventId, batch_id=$batchId\n";
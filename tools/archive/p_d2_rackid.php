<?php
require_once __DIR__ . '/app/db_connect.php';
$db->exec("UPDATE production_batches
           SET rack_id = (SELECT id FROM racks WHERE racks.name = production_batches.rack_id)
           WHERE rack_id IS NOT NULL");
$los = $db->query("SELECT DISTINCT rack_id FROM production_batches
                   WHERE rack_id IS NOT NULL
                   AND rack_id NOT IN (SELECT CAST(id AS TEXT) FROM racks)")
           ->fetchAll(PDO::FETCH_ASSOC);
echo $los ? "Nog los: " . implode(', ', array_column($los,'rack_id')) . "\n"
          : "Alle rack_id numeriek en gematcht\n";
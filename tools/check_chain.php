<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 1. Echte kolomnamen dumpen
$tables = ['production_batches','batch_materials','seed_inventory','seed_lots'];
foreach ($tables as $t) {
    echo "\n=== $t ===\n";
    $cols = $db->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_ASSOC);
    echo implode(', ', array_column($cols, 'name')) . "\n";
}

// 2. Keten stap-voor-stap op batch 3
echo "\n=== KETEN batch_id=3 ===\n";
$steps = [
    "SELECT id, batch_code FROM production_batches WHERE id=3",
    "SELECT * FROM batch_materials WHERE production_batch_id=3",
    "SELECT * FROM seed_inventory LIMIT 3",
    "SELECT * FROM seed_lots LIMIT 3",
];
foreach ($steps as $sql) {
    echo "\n> $sql\n";
    $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    echo $rows ? "Rijen: " . count($rows) . "\n" : "GEEN RIJEN\n";
    if ($rows) print_r($rows);
}
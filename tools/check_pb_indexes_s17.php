<?php
declare(strict_types=1);
$pdo = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
foreach ($pdo->query("SELECT name, sql FROM sqlite_master WHERE type='index' AND tbl_name='production_batches'") as $i) {
    echo $i['name'] . ' | ' . ($i['sql'] ?? '(auto-index)') . "\n";
}
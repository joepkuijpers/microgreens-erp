<?php
declare(strict_types=1);
putenv('ERP_ENV=production');
$pdo = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
echo "=== batch_materials ===\n";
foreach ($pdo->query('PRAGMA table_info(batch_materials)') as $row) {
    echo $row['name'] . ' (' . $row['type'] . ")\n";
}
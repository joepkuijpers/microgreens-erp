<?php
declare(strict_types=1);
putenv('ERP_ENV=production');
$pdo = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$sql = "SELECT type, name FROM sqlite_master
        WHERE (name LIKE '%\\_old\\_%' ESCAPE '\\' OR name LIKE '%\\_old')
          AND name NOT LIKE 'utility_thresholds'";
foreach ($pdo->query($sql) as $r) {
    echo $r['type'] . ': ' . $r['name'] . "\n";
}
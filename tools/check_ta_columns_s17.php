<?php
declare(strict_types=1);
$pdo = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

echo "=== kolommen tray_assignments ===\n";
foreach ($pdo->query("PRAGMA table_info(tray_assignments)") as $c) {
    printf("%-20s %s %s\n", $c['name'], $c['type'], $c['notnull'] ? 'NOT NULL' : '');
}

echo "\n=== voorbeeldrijen ===\n";
foreach ($pdo->query("SELECT * FROM tray_assignments LIMIT 3") as $r) {
    print_r($r);
}
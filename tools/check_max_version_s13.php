<?php
$path = __DIR__ . '/../database/MicrogreensERP_Live.sqlite';
if (!file_exists($path)) { fwrite(STDERR, "DB niet gevonden: $path\n"); exit(1); }
$db = new PDO('sqlite:' . $path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $db->query("SELECT MAX(version) AS maxv FROM schema_migrations");
echo "MAX(version): " . $stmt->fetch(PDO::FETCH_ASSOC)['maxv'] . PHP_EOL;

$stmt2 = $db->query("SELECT * FROM schema_migrations ORDER BY version DESC LIMIT 3");
while ($r = $stmt2->fetch(PDO::FETCH_ASSOC)) {
    echo implode(' | ', $r) . PHP_EOL;
}
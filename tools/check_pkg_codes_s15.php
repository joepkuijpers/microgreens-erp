<?php
$db = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach ($db->query("SELECT id, package_code, status FROM packaging_units ORDER BY id DESC LIMIT 5") as $r) {
    echo $r['id'] . " - " . $r['package_code'] . " (" . $r['status'] . ")\n";
}
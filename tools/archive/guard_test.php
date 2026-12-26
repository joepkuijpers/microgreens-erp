<?php
require_once __DIR__ . '/app/db_connect.php';
try {
    $db->prepare("INSERT INTO production_batches (batch_code, status, rack_id) VALUES ('GUARD-1','ACTIEF',999)")->execute();
    echo "VERKEERD: bewaking niet actief\n";
} catch (PDOException $e) { echo "GOED: ongeldige rack_id geblokkeerd\n"; }
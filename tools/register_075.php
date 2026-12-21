<?php
$db = new PDO('sqlite:' . __DIR__ . '/../database/MicrogreensERP_Live.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo 'DB= ' . realpath(__DIR__ . '/../database/MicrogreensERP_Live.sqlite') . "\n";

$max = $db->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn();
if ($max >= '075') { exit("075 staat al geregistreerd — gestopt.\n"); }

$db->exec("INSERT INTO schema_migrations (version, description, status, applied_at)
           VALUES ('075', 'brix_measurement_sessions FK van grow_batches -> production_batches (FK blokkeerde elke brix-INSERT, sessie 9)', 'applied', datetime('now'))");

echo 'Nieuwe MAX(version): ' . $db->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn() . "\n";
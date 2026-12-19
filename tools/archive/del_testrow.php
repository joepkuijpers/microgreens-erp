<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "Verwijderd: " . db()->exec("DELETE FROM inventory WHERE item_name = 'test' AND id = 1") . " rij(en)" . PHP_EOL;
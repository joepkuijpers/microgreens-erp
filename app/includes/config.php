<?php
// config.php — EÉN plek voor alle paden. Bij verhuizing: alleen dit bestand.
// ERP_DB is ERP_ENV-gestuurd (conform config/database_path.php + REFERENTIE §37):
//   ERP_ENV niet gezet of "development" -> Development (veilige lokale default)
//   ERP_ENV = "production"              -> Live (productie)
// Dit zorgt dat db() (browser) en db_connect.php (CLI) dezelfde DB kiezen.
if (!defined('ERP_ROOT')) {
    define('ERP_ROOT', dirname(__DIR__, 2));

    $erpEnv  = strtolower((string)(getenv('ERP_ENV') ?: 'development'));
    $erpFile = ($erpEnv === 'production')
        ? 'MicrogreensERP_Live.sqlite'
        : 'MicrogreensERP_Development.sqlite';
    define('ERP_DB', ERP_ROOT . '/database/' . $erpFile);

    define('ERP_KDRIVE', 'C:/Users/joepk/kDrive Joep Kuijpers/GoeiGroen/ERP_backup');
}
require_once __DIR__ . '/db_connection.php';
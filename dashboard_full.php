<?php
error_reporting(0);
ini_set('display_errors', 0);
session_start();

$DB_PATH = __DIR__ . '/database/MicrogreensERP_Live.sqlite';

// Language Setup
if (isset($_GET['lang'])) $_SESSION['lang'] = $_GET['lang'];
$lang = $_SESSION['lang'] ?? 'nl';
$next = ($lang == 'nl') ? 'en' : 'nl';

$T = [
    'nl' => [
        't' => 'Dashboard', 'b' => 'Batches', 'o' => 'Oogst', 'c' => 'Reiniging', 'u' => 'Utility',
        'w' => 'Systeem', 'ok' => 'Alles OK', 'warn' => 'Let op',
        'sys_ok' => 'Alle systemen OK.', 'sys_det' => 'Geen lage voorraden, certificaten geldig, klimaat stabiel.',
        'clean_alert' => 'Reiniging niet gevalideerd: '
    ],
    'en' => [
        't' => 'Dashboard', 'b' => 'Batches', 'o' => 'Harvest', 'c' => 'Cleaning', 'u' => 'Utility',
        'w' => 'System', 'ok' => 'All OK', 'warn' => 'Warning',
        'sys_ok' => 'All systems OK.', 'sys_det' => 'No low stock, valid certs, stable climate.',
        'clean_alert' => 'Cleaning not validated: '
    ]
];
$lang_t = $T[$lang] ?? $T['nl'];;

// §20: SQLite3 op eigen variabele $sdb
$sdb = new SQLite3($DB_PATH);
$sdb->exec('PRAGMA foreign_keys=ON;');

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_dashboard_full');

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_dashboard_full');

// --- WATCHDOG LOGIC (B28) ---
$wd_alerts = [];
$wd_status = 'ok';

// 1. Inventory — kolom is item_name (niet name)
$res = $sdb->query("SELECT item_name, quantity, unit FROM inventory WHERE quantity < 10 AND is_active = 1");
if ($res) {
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $prefix = ($lang === 'nl') ? "! Lage voorraad: " : "! Low stock: ";
        $wd_alerts[] = $prefix . $row['item_name'] . " (" . $row['quantity'] . " " . $row['unit'] . ")";
    }
}

// 2. Suppliers — kolom is certificate_expiry (niet certification_expiry)
$res = $sdb->query("SELECT name, certificate_expiry FROM suppliers WHERE certificate_expiry <= date('now', '+30 days')");
if ($res) {
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $isExpired = strtotime($row['certificate_expiry']) < time();
        $statusTxt = $isExpired ? (($lang === 'nl') ? "VERLOPEN" : "EXPIRED") : (($lang === 'nl') ? "Verloopt binnenkort" : "Expiring soon");
        $prefix = ($lang === 'nl') ? "! Certificaat $statusTxt: " : "! Certificate $statusTxt: ";
        $wd_alerts[] = $prefix . $row['name'];
    }
}

// 3. Climate — tabel is climate_data (niet measurements), kolom is rack_id (geen room)
$res = $sdb->query("SELECT rack_id, temperature, humidity FROM climate_data ORDER BY timestamp DESC LIMIT 5");
if ($res) {
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $bad = false; $reasons = [];
        if (isset($row['temperature']) && ($row['temperature'] < 18 || $row['temperature'] > 24)) {
            $bad = true; $reasons[] = "Temp:" . $row['temperature'] . "C";
        }
        if (isset($row['humidity']) && ($row['humidity'] < 40 || $row['humidity'] > 70)) {
            $bad = true; $reasons[] = ($lang === 'nl' ? "RV:" : "RH:") . $row['humidity'] . "%";
        }
        if ($bad) {
            $rack = !empty($row['rack_id']) ? $row['rack_id'] : "?";
            $prefix = ($lang === 'nl') ? "! Klimaat Rack $rack: " : "! Climate Rack $rack: ";
            $wd_alerts[] = $prefix . implode(', ', $reasons);
            break;
        }
    }
}

// 4. Cleaning
$res = $sdb->query("SELECT object_type, object_name, product_name FROM cleaning_logs WHERE is_validated = 0 LIMIT 3");
if ($res) {
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $wd_alerts[] = $lang_t['clean_alert'] . $row['object_type'] . " " . $row['object_name'] . " (" . $row['product_name'] . ")";
        $wd_status = 'warn';
    }
}

if (!empty($wd_alerts)) $wd_status = 'warn';

// --- DASHBOARD STATS ---
$stats = ['b' => 0, 'o' => 0, 'c' => 0];
$h_alerts = [];
$st = 'ok';
$r = $sdb->querySingle("SELECT COUNT(*) FROM production_batches WHERE status NOT IN ('COMPLETED','CANCELLED')");
if ($r !== false) $stats['b'] = (int)$r;
$r = $sdb->querySingle("SELECT COUNT(*) FROM production_outputs");
if ($r !== false) $stats['o'] = (int)$r;
$r = $sdb->querySingle("SELECT COUNT(*) FROM cleaning_logs");
if ($r !== false) $stats['c'] = (int)$r;

// Utility laatste waarde
$last_utility = $sdb->querySingle("SELECT reading_value FROM utility_logs ORDER BY log_date DESC, log_time DESC LIMIT 1");
$last_utility_unit = $sdb->querySingle("SELECT unit FROM utility_logs ORDER BY log_date DESC, log_time DESC LIMIT 1");

// Lokale alerts
$r = $sdb->query("SELECT object_type, object_name FROM cleaning_logs WHERE is_validated = 0 LIMIT 2");
if ($r) {
    while ($row = $r->fetchArray(SQLITE3_ASSOC)) {
        $h_alerts[] = $lang_t['clean_alert'] . $row['object_type'] . " " . $row['object_name'];
        $st = 'warn';
    }
}
?>

<style>
body{font-family:sans-serif;margin:0;background:#f4f6f8;color:#333;}
.right{display:flex;gap:15px;align-items:center;justify-content:flex-end;padding:10px 20px;}
.lang{border:1px solid #ccc;padding:4px 8px;border-radius:4px;text-decoration:none;color:#333;font-size:13px;}
.wd{position:relative;cursor:pointer;display:flex;align-items:center;gap:6px;font-size:13px;}
.dot{width:8px;height:8px;border-radius:50%;display:inline-block;}
.d-ok{background:#27ae60;} .d-w{background:#e67e22;}
.dd{display:none;position:absolute;top:25px;right:0;width:250px;background:#fff;border:1px solid #ddd;padding:10px;box-shadow:0 4px 10px rgba(0,0,0,0.1);z-index:100;}
.wd:hover .dd{display:block;}
.ai{color:#c0392b;background:#fdedec;padding:4px;margin-top:4px;font-size:12px;border-left:3px solid #e74c3c;}
.container{padding:20px;max-width:1200px;margin:0 auto;}
.grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:20px;}
.card{background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 5px rgba(0,0,0,0.05);border-top:4px solid #3498db;text-align:center;text-decoration:none;color:inherit;display:block;}
.card:hover{opacity:0.9;}
.card h3{margin:0 0 10px;color:#7f8c8d;font-size:14px;text-transform:uppercase;}
.val{font-size:28px;font-weight:bold;color:#2c3e50;}
.wpanel{margin-top:30px;border:1px solid #ccc;padding:20px;border-radius:6px;background:#fff;}
.wpanel h4{margin-top:0;color:#2c3e50;}
ul{margin:5px 0;padding-left:20px;}
li{margin-bottom:5px;}
</style>

    <h1>[DASHBOARD] <?= $lang_t['t'] ?></h1>
    <div class="right">
        <div class="wd">
            <span class="dot <?= $st=='ok'?'d-ok':'d-w' ?>"></span>
            <span><?= $st=='ok'?$lang_t['ok']:$lang_t['warn'] ?></span>
            <div class="dd">
                <strong><?= $lang_t['w'] ?></strong>
                <?php if(empty($h_alerts)): ?>
                    <div style="color:green;margin-top:5px;font-size:12px;"><?= $lang_t['ok'] ?></div>
                <?php else: ?>
                    <?php foreach($h_alerts as $a): ?>
                        <div class="ai"><?= htmlspecialchars($a) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

<div class="container">
    <div class="grid">
        <a class="card" href="b01_seed_inventory.php"><h3><?= $lang_t['b'] ?></h3><div class="val"><?= $stats['b'] ?></div></a>
        <a class="card" href="b07_harvest.php" style="border-top-color:#27ae60;"><h3><?= $lang_t['o'] ?></h3><div class="val"><?= $stats['o'] ?></div></a>
        <a class="card" href="b12_cleaning.php" style="border-top-color:#e67e22;"><h3><?= $lang_t['c'] ?></h3><div class="val"><?= $stats['c'] ?></div></a>
        <a class="card" href="b13_utility.php" style="border-top-color:#8b5cf6;">
            <h3><?= $lang_t['u'] ?></h3>
            <div class="val"><?= ($last_utility !== false && $last_utility !== null) ? number_format((float)$last_utility, 2, ',', '.') : '-' ?></div>
            <div style="font-size:0.8rem;color:#666;margin-top:5px;"><?= $last_utility_unit ?: 'Utility' ?></div>
        </a>
    </div>

    <div class="wpanel">
        <h4>Watchdog (B28) <span style="color: <?= $wd_status=='ok'?'green':'orange' ?>;">●</span></h4>
        <?php if (empty($wd_alerts)): ?>
            <p style="color:green; margin:0;">
                <strong><?= $lang_t['sys_ok'] ?></strong><br>
                <small style="color:#666;"><?= $lang_t['sys_det'] ?></small>
            </p>
        <?php else: ?>
            <ul style="color:#c0392b;">
                <?php foreach ($wd_alerts as $alert): ?>
                    <li><?= htmlspecialchars($alert) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
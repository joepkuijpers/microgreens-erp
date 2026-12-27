<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B14', 'view');

error_reporting(E_ALL);
ini_set('display_errors', 1); // tijdelijk: R44-bewijs
ini_set('log_errors', 1);

$DB_PATH = __DIR__ . '/database/MicrogreensERP_Live.sqlite';
$sdb = new SQLite3($DB_PATH);
$sdb->exec('PRAGMA foreign_keys=ON;');
require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('b14_water_title');

$actor = $_SESSION['user_name'] ?? 'Joep';

$lang = $_SESSION['lang'] ?? 'nl';
if (isset($_GET['lang'])) { $_SESSION['lang'] = $_GET['lang']; $lang = $_GET['lang']; }
$T = [
    'nl'=>['t'=>'Water & Irrigatie (B14)','tab1'=>'Waterkwaliteit','tab2'=>'Irrigatie Log','ph'=>'pH','ec'=>'EC (mS)','temp'=>'°C','src'=>'Bron','save'=>'Opslaan','hist'=>'Geschiedenis','zone'=>'Zone','dur'=>'Duur (min)','vol'=>'Volume (L)','ok'=>'Opgeslagen!','date'=>'Datum','op'=>'Uitvoerder','note'=>'Notities','rack'=>'Rack','none'=>'Geen','warn'=>'Buiten band','err'=>'Check'],
    'en'=>['t'=>'Water & Irrigation (B14)','tab1'=>'Water Quality','tab2'=>'Irrigation Log','ph'=>'pH','ec'=>'EC (mS)','temp'=>'°C','src'=>'Source','save'=>'Save','hist'=>'History','zone'=>'Zone','dur'=>'Duration (min)','vol'=>'Volume (L)','ok'=>'Saved!','date'=>'Date','op'=>'Operator','note'=>'Notes','rack'=>'Rack','none'=>'None','warn'=>'Out of range','err'=>'Check'],
];
$t = $T[$lang];
$msg = "";
$activeTab = $_GET['tab'] ?? 'water';

$old_water = []; $old_irr = [];
$ph_min = 5.5; $ph_max = 6.5; $ec_max = 1.5;

// Racklijst voor dropdowns (rack_code, consistent met derive_batch)
$racks = [];
$res = $sdb->query("SELECT DISTINCT rack_code FROM rack_locations ORDER BY rack_code");
while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $racks[] = $row['rack_code']; }

// Batch-afleiding: rack + tijdstip -> production_batches (B03-brug)
function derive_batch($sdb, $rack_id, $log_date, $log_time) {
    if (empty($rack_id)) return ['code'=>'', 'multi'=>false];
    $ts = trim($log_date . ' ' . $log_time);
    $stmt = $sdb->prepare(
        "SELECT pb.batch_code FROM production_batches pb
         JOIN tray_assignments ta ON ta.batch_id = pb.id
         JOIN rack_locations rl ON rl.id = ta.rack_location_id
         WHERE rl.rack_code = :rack AND ta.status = 'occupied'
           AND :ts BETWEEN pb.started_at AND COALESCE(pb.completed_at, datetime('now','localtime'))
         ORDER BY pb.started_at DESC LIMIT 2"
    );
   $stmt->bindValue(':rack', $rack_id, SQLITE3_TEXT);
    $stmt->bindValue(':ts', $ts, SQLITE3_TEXT);
    $stmt->execute();
    $codes = [];
    $result = $stmt->execute();
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $codes[] = $row['batch_code']; }
    if (empty($codes)) return ['code'=>'', 'multi'=>false];
    return ['code'=>$codes[0], 'multi'=>count($codes) > 1];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['type'] === 'water') {
        $old_water = [
            'date'   => $_POST['date'] ?? '',
            'rack'   => $_POST['rack'] ?? '',
            'source' => $_POST['source'] ?? 'TAP',
            'ph'     => $_POST['ph'] ?? '',
            'ec'     => $_POST['ec'] ?? '',
            'temp'   => $_POST['temp'] ?? '',
            'notes'  => $_POST['notes'] ?? '',
        ];
        $stmt = $sdb->prepare("INSERT INTO water_measurements
            (log_date,log_time,source_type,ph_value,ec_value,temperature,operator_name,notes,rack_id)
            VALUES (:d,time('now','localtime'),:s,:p,:e,:t,:o,:n,:r)");
        $stmt->bindValue(':d', $old_water['date'], SQLITE3_TEXT);
        $stmt->bindValue(':s', $old_water['source'], SQLITE3_TEXT);
        $stmt->bindValue(':p', $old_water['ph'], SQLITE3_FLOAT);
        $stmt->bindValue(':e', $old_water['ec'], SQLITE3_FLOAT);
        $stmt->bindValue(':t', $old_water['temp'], SQLITE3_FLOAT);
        $stmt->bindValue(':o', $actor, SQLITE3_TEXT);
        $stmt->bindValue(':n', $old_water['notes'], SQLITE3_TEXT);
        $stmt->bindValue(':r', $old_water['rack'], SQLITE3_TEXT);
        if ($stmt->execute()) { $msg = "<div class='alert alert-success'>".$t['ok']."</div>"; $old_water = []; }
        else { $msg = "<div class='alert alert-danger'>Fout bij opslaan.</div>"; }
    } elseif ($_POST['type'] === 'irrigation') {
        $old_irr = [
            'date'     => $_POST['date'] ?? '',
            'rack'     => $_POST['rack'] ?? '',
            'zone'     => $_POST['zone'] ?? 'Zone A',
            'duration' => $_POST['duration'] ?? '',
            'volume'   => $_POST['volume'] ?? '',
            'notes'    => $_POST['notes'] ?? '',
        ];
        $stmt = $sdb->prepare("INSERT INTO irrigation_logs
            (log_date,log_time,zone_name,duration_min,volume_liters,operator_name,notes,rack_id)
            VALUES (:d,time('now','localtime'),:z,:dur,:v,:o,:n,:r)");
        $stmt->bindValue(':d', $old_irr['date'], SQLITE3_TEXT);
        $stmt->bindValue(':z', $old_irr['zone'], SQLITE3_TEXT);
        $stmt->bindValue(':dur', $old_irr['duration'], SQLITE3_INTEGER);
        $stmt->bindValue(':v', $old_irr['volume'], SQLITE3_FLOAT);
        $stmt->bindValue(':o', $actor, SQLITE3_TEXT);
        $stmt->bindValue(':n', $old_irr['notes'], SQLITE3_TEXT);
        $stmt->bindValue(':r', $old_irr['rack'], SQLITE3_TEXT);
        if ($stmt->execute()) { $msg = "<div class='alert alert-success'>".$t['ok']."</div>"; $old_irr = []; }
        else { $msg = "<div class='alert alert-danger'>Fout bij opslaan.</div>"; }
    }
}
?>
<!DOCTYPE html>
<html lang="<?=$lang?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?=$t['t']?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .card { box-shadow: 0 2px 4px rgba(0,0,0,0.1); border: none; margin-bottom: 20px; }
        .nav-tabs .nav-link.active { font-weight: bold; border-top: 3px solid #0d6efd; }
        .status-ok { color: green; font-weight: bold; }
        .status-warn { color: orange; font-weight: bold; }
        .status-err { color: red; font-weight: bold; }
        thead th { position: sticky; top: 0; background: #fff; z-index: 1; }
    </style>
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2>💧 <?=$t['t']?></h2>
    </div>

    <?=$msg?>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link <?=$activeTab=='water'?'active':''?>" href="?tab=water"><?=$t['tab1']?></a></li>
        <li class="nav-item"><a class="nav-link <?=$activeTab=='irrigation'?'active':''?>" href="?tab=irrigation"><?=$t['tab2']?></a></li>
    </ul>

    <?php if ($activeTab=='water'): ?>
    <div class="card">
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="type" value="water">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label"><?=$t['date']?></label>
                        <input type="date" name="date" class="form-control" value="<?=htmlspecialchars($old_water['date'] ?? date('Y-m-d'))?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><?=$t['rack']?></label>
                        <select name="rack" class="form-select">
                            <option value=""><?=$t['none']?></option>
                            <?php foreach ($racks as $rk): ?>
                            <option value="<?=htmlspecialchars($rk)?>" <?=($old_water['rack'] ?? '')===$rk?'selected':''?>><?=htmlspecialchars($rk)?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?=$t['src']?></label>
                        <select name="source" class="form-select">
                            <option value="TAP" <?=($old_water['source'] ?? 'TAP')==='TAP'?'selected':''?>>Kraanwater</option>
                            <option value="RESERVOIR" <?=($old_water['source'] ?? 'TAP')==='RESERVOIR'?'selected':''?>>Reservoir</option>
                            <option value="RUNOFF" <?=($old_water['source'] ?? 'TAP')==='RUNOFF'?'selected':''?>>Afvoer</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?=$t['ph']?> <small class="text-muted">(<?=$ph_min?>-<?=$ph_max?>)</small></label>
                        <input type="number" step="0.1" name="ph" class="form-control" placeholder="7.0" value="<?=htmlspecialchars($old_water['ph'] ?? '')?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?=$t['ec']?> <small class="text-muted">(max <?=$ec_max?>)</small></label>
                        <input type="number" step="0.1" name="ec" class="form-control" placeholder="0.0" value="<?=htmlspecialchars($old_water['ec'] ?? '')?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?=$t['temp']?></label>
                        <input type="number" step="0.1" name="temp" class="form-control" placeholder="20" value="<?=htmlspecialchars($old_water['temp'] ?? '')?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label"><?=$t['op']?></label>
                        <input type="text" class="form-control" value="<?=htmlspecialchars($actor)?>" readonly>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label"><?=$t['note']?></label>
                        <textarea name="notes" class="form-control" rows="2"><?=htmlspecialchars($old_water['notes'] ?? '')?></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary"><?=$t['save']?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5><?=$t['hist']?></h5></div>
        <div class="card-body table-responsive" style="max-height:420px;overflow:auto;">
            <table class="table table-striped table-hover">
                <thead><tr><th>Datum</th><th>Tijd</th><th>Rack</th><th>Batch</th><th>Bron</th><th>pH</th><th>EC</th><th>Temp</th><th>Uitvoerder</th><th>Status</th></tr></thead>
                <tbody>
                <?php
                $res = $sdb->query("SELECT id,log_date,log_time,source_type,ph_value,ec_value,temperature,operator_name,rack_id FROM water_measurements ORDER BY log_date DESC, log_time DESC LIMIT 20");
                while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
                    $status = 'status-ok';
                    if (!is_null($r['ph_value']) && ($r['ph_value'] < $ph_min || $r['ph_value'] > $ph_max)) $status = 'status-warn';
                    if (!is_null($r['ec_value']) && $r['ec_value'] > $ec_max) $status = 'status-err';
                    $b = derive_batch($sdb, $r['rack_id'], $r['log_date'], $r['log_time']);
                    $batchHtml = $b['code'] === ''
                        ? '<span class="text-muted">—</span>'
                        : htmlspecialchars($b['code']) . ($b['multi'] ? ' <span title="meerdere mogelijk">⚠️</span>' : '');
                    echo "<tr>";
                    echo "<td>".htmlspecialchars($r['log_date'])."</td>";
                    echo "<td>".htmlspecialchars($r['log_time'])."</td>";
                    echo "<td>".htmlspecialchars($r['rack_id'] ?: '—')."</td>";
                    echo "<td>".$batchHtml."</td>";
                    echo "<td>".htmlspecialchars($r['source_type'])."</td>";
                    echo "<td class='$status'>".htmlspecialchars($r['ph_value'])."</td>";
                    echo "<td class='$status'>".htmlspecialchars($r['ec_value'])."</td>";
                    echo "<td>".htmlspecialchars($r['temperature'])."</td>";
                    echo "<td>".htmlspecialchars($r['operator_name'])."</td>";
                    echo "<td><span class='$status'>".($status=='status-ok'?'OK':($status=='status-warn'?$t['warn']:$t['err']))."</span></td>";
                    echo "</tr>";
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($activeTab=='irrigation'): ?>
    <div class="card">
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="type" value="irrigation">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label"><?=$t['date']?></label>
                        <input type="date" name="date" class="form-control" value="<?=htmlspecialchars($old_irr['date'] ?? date('Y-m-d'))?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><?=$t['zone']?></label>
                        <select name="zone" class="form-select">
                            <option value="Zone A" <?=($old_irr['zone'] ?? 'Zone A')==='Zone A'?'selected':''?>>Zone A</option>
                            <option value="Zone B" <?=($old_irr['zone'] ?? 'Zone A')==='Zone B'?'selected':''?>>Zone B</option>
                            <option value="Room 1" <?=($old_irr['zone'] ?? 'Zone A')==='Room 1'?'selected':''?>>Room 1</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><?=$t['rack']?></label>
                        <select name="rack" class="form-select">
                            <option value=""><?=$t['none']?></option>
                            <?php foreach ($racks as $rk): ?>
                            <option value="<?=htmlspecialchars($rk)?>" <?=($old_irr['rack'] ?? '')===$rk?'selected':''?>><?=htmlspecialchars($rk)?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?=$t['dur']?></label>
                        <input type="number" name="duration" class="form-control" placeholder="5" value="<?=htmlspecialchars($old_irr['duration'] ?? '')?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?=$t['vol']?></label>
                        <input type="number" step="0.1" name="volume" class="form-control" placeholder="10.5" value="<?=htmlspecialchars($old_irr['volume'] ?? '')?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label"><?=$t['op']?></label>
                        <input type="text" class="form-control" value="<?=htmlspecialchars($actor)?>" readonly>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label"><?=$t['note']?></label>
                        <textarea name="notes" class="form-control" rows="2"><?=htmlspecialchars($old_irr['notes'] ?? '')?></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary"><?=$t['save']?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5><?=$t['hist']?></h5></div>
        <div class="card-body table-responsive" style="max-height:420px;overflow:auto;">
            <table class="table table-striped table-hover">
                <thead><tr><th>Datum</th><th>Tijd</th><th>Rack</th><th>Batch</th><th>Zone</th><th>Duur</th><th>Volume</th><th>Uitvoerder</th></tr></thead>
                <tbody>
                <?php
                $res = $sdb->query("SELECT id,log_date,log_time,zone_name,duration_min,volume_liters,operator_name,rack_id FROM irrigation_logs ORDER BY log_date DESC, log_time DESC LIMIT 20");
                while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
                    $b = derive_batch($sdb, $r['rack_id'], $r['log_date'], $r['log_time']);
                    $batchHtml = $b['code'] === ''
                        ? '<span class="text-muted">—</span>'
                        : htmlspecialchars($b['code']) . ($b['multi'] ? ' <span title="meerdere mogelijk">⚠️</span>' : '');
                    echo "<tr>";
                    echo "<td>".htmlspecialchars($r['log_date'])."</td>";
                    echo "<td>".htmlspecialchars($r['log_time'])."</td>";
                    echo "<td>".htmlspecialchars($r['rack_id'] ?: '—')."</td>";
                    echo "<td>".$batchHtml."</td>";
                    echo "<td>".htmlspecialchars($r['zone_name'])."</td>";
                    echo "<td>".htmlspecialchars($r['duration_min'])." min</td>";
                    echo "<td>".htmlspecialchars($r['volume_liters'])." L</td>";
                    echo "<td>".htmlspecialchars($r['operator_name'])."</td>";
                    echo "</tr>";
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
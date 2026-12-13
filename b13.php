<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B13', 'view');

error_reporting(0);
ini_set('display_errors', 0);
session_start();
$DB_PATH = __DIR__ . '/database/MicrogreensERP_Live.sqlite';
$db = new SQLite3($DB_PATH);

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_b13');

if (isset($_GET['lang'])) $_SESSION['lang'] = $_GET['lang'];
$lang = $_SESSION['lang'] ?? 'nl';
$T = [
    'nl' => [
        'title' => 'Smart Utility (B13-B19)', 'meter' => 'Meter', 'val' => 'Stand', 'submit' => 'Opslaan',
        'cost' => 'Geschatte Kosten', 'alert' => '⚠️ Alert', 'chart' => 'Verbruik Laatste 7 Dagen',
        'success' => 'Opgeslagen! Kosten: €', 'back' => 'Terug', 'daily_avg' => 'Gem. Dagverbruik',
        'total_cost' => 'Totale Kosten (Maand)', 'no_data' => 'Nog geen data'
    ],
    'en' => [
        'title' => 'Smart Utility (B13-B19)', 'meter' => 'Meter', 'val' => 'Reading', 'submit' => 'Save',
        'cost' => 'Est. Cost', 'alert' => '⚠️ Alert', 'chart' => 'Usage Last 7 Days',
        'success' => 'Saved! Cost: €', 'back' => 'Back', 'daily_avg' => 'Avg Daily Usage',
        'total_cost' => 'Total Cost (Month)', 'no_data' => 'No data yet'
    ]
];
$t = $T[$lang];
$msg = "";

// --- VERWERKEN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['meter_id'])) {
    $meter_id = intval($_POST['meter_id']);
    $type = $_POST['utility_type'];
    $raw = str_replace(',', '.', $_POST['reading_value']);
    $value = floatval($raw);
    $unit = $_POST['unit'];
    $date = date('Y-m-d');
    $time = date('H:i:s');

    if ($meter_id > 0 && $value > 0) {
        $stmt = $db->prepare("INSERT INTO utility_logs (meter_id, utility_type, reading_value, unit, log_date, log_time) VALUES (:mid, :type, :val, :unit, :date, :time)");
        $stmt->bindValue(':mid', $meter_id, PDO::PARAM_INT);
        $stmt->bindValue(':type', $type, PDO::PARAM_STR);
        $stmt->bindValue(':val', $value, PDO::PARAM_STR);
        $stmt->bindValue(':unit', $unit, PDO::PARAM_STR);
        $stmt->bindValue(':date', $date, PDO::PARAM_STR);
        $stmt->bindValue(':time', $time, PDO::PARAM_STR);

        if ($stmt->execute()) {
            $rate = $db->prepare("SELECT price_per_unit FROM utility_rates WHERE meter_type = ?");
            $rate->execute([$type]);
            $cost = $value * (float)$rate->fetchColumn();
            $msg = "<div class='alert success'>✅ " . $t['success'] . number_format($cost, 2) . "</div>";

            $thr = $db->prepare("SELECT max_daily_usage FROM utility_thresholds WHERE meter_type = ?");
            $thr->execute([$type]);
            $threshold = $thr->fetchColumn();
            if ($threshold && $value > $threshold) {
                $msg .= "<div class='alert warning'>" . $t['alert'] . ": " . htmlspecialchars($type) . " verbruik ($value) boven drempel ($threshold)!</div>";
            }
        }
    }
}

// --- DATA OPHALEN ---
$meters = $db->query("SELECT id, meter_type, location, unit FROM meters")->fetchAll();

// Grafiek Data (Laatste 7 dagen per type)
$chartData = []; $labels = [];
$types = ['Electricity', 'Water', 'Gas', 'Heat'];
$chartStmt = $db->prepare("SELECT SUM(reading_value) FROM utility_logs WHERE utility_type = ? AND log_date = ?");
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d-m', strtotime($d));
    foreach ($types as $type) {
        $chartStmt->execute([$type, $d]);
        $val = $chartStmt->fetchColumn();
        $chartData[$type][] = $val ? $val : 0;
    }
}
$chartLabelsJson = json_encode($labels);
$chartDataJson = json_encode($chartData);

// Kosten Totaal (Huidige Maand)
$currentMonth = date('Y-m');
$totalCost = 0;
$res = $db->prepare("SELECT l.reading_value, r.price_per_unit FROM utility_logs l JOIN utility_rates r ON l.utility_type = r.meter_type WHERE l.log_date LIKE ?");
$res->execute([$currentMonth . '%']);
while ($row = $res->fetch()) { $totalCost += ($row['reading_value'] * $row['price_per_unit']); }
?>

">


<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
    body{font-family:sans-serif;background:#f4f6f8;margin:0;padding:20px;color:#333;}
    .container{max-width:900px;margin:0 auto;background:#fff;padding:25px;border-radius:10px;box-shadow:0 4px 15px rgba(0,0,0,0.1);}
    h2{color:#8b5cf6;border-bottom:2px solid #eee;padding-bottom:10px;}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px;}
    @media(max-width:700px){.grid{grid-template-columns:1fr;}}
    .card{background:#f9f9f9;padding:15px;border-radius:8px;border-left:4px solid #8b5cf6;}
    .card h3{margin:0 0 10px 0;font-size:0.9rem;color:#666;}
    .card .val{font-size:1.5rem;font-weight:bold;color:#2c3e50;}
    label{display:block;margin-top:15px;font-weight:bold;}
    input,select{width:100%;padding:10px;margin-top:5px;border:1px solid #ddd;border-radius:5px;box-sizing:border-box;}
    button{background:#8b5cf6;color:white;border:none;padding:12px;width:100%;margin-top:20px;border-radius:5px;cursor:pointer;font-size:1rem;}
    button:hover{background:#7c3aed;}
    .alert{padding:10px;margin:10px 0;border-radius:5px;}
    .alert.success{background:#d4edda;color:#155724;border:1px solid #c3e6cb;}
    .alert.warning{background:#fff3cd;color:#856404;border:1px solid #ffeeba;}
    .back{display:block;margin-top:20px;text-align:center;color:#666;text-decoration:none;}
</style>


<div class="container">
    <h2><?= htmlspecialchars($t['title']) ?></h2>
    <?= $msg ?>
    <form method="POST">
        <label><?= $t['meter'] ?></label>
        <select name="meter_id" required>
            <?php foreach ($meters as $m): ?>
                <option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['meter_type'] . ' - ' . $m['location']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="hidden" name="utility_type" value="Electricity">
        <input type="hidden" name="unit" value="kWh">
        <label><?= $t['val'] ?></label>
        <input type="text" name="reading_value" required>
        <button type="submit"><?= $t['submit'] ?></button>
    </form>

    <h3 style="margin-top:30px;"><?= $t['chart'] ?></h3>
    <canvas id="chart"></canvas>
    <p style="margin-top:20px;"><?= $t['total_cost'] ?>: €<?= number_format($totalCost, 2) ?></p>
    <a href="dashboard_full.php" class="back"><?= $t['back'] ?></a>
</div>

<script>
const ctx = document.getElementById('chart');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?= $chartLabelsJson ?>,
        datasets: Object.entries(<?= $chartDataJson ?>).map(([k, v]) => ({ label: k, data: v, tension: 0.3 }))
    }
}
window.onload = function(){
    updateForm();
    var ctx = document.getElementById('usageChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= $chartLabelsJson ?>,
            datasets: [
                {label:'Electricity', data:<?= json_encode($chartData['Electricity']) ?>, backgroundColor:'#fbbf24'},
                {label:'Water', data:<?= json_encode($chartData['Water']) ?>, backgroundColor:'#3b82f6'},
                {label:'Gas', data:<?= json_encode($chartData['Gas']) ?>, backgroundColor:'#ef4444'},
                {label:'Heat', data:<?= json_encode($chartData['Heat']) ?>, backgroundColor:'#f97316'}
            ]
        },
        options: {responsive:true, scales:{y:{beginAtZero:true}}}
    });
};
</script>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>

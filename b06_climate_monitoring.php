<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B06', 'view');

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_b06');

// Filters
$sensor_filter = $_GET['sensor'] ?? '';
$periode = $_GET['periode'] ?? '7d';

// Sensor-list voor dropdown
$sensors = $db->query("SELECT DISTINCT sensor_id FROM sensor_readings ORDER BY sensor_id")->fetchAll(PDO::FETCH_COLUMN);

// Laatste meting per sensor
$latest_where = '';
$latest_params = [];
if ($sensor_filter) {
    $latest_where = "WHERE sensor_id = ?";
    $latest_params[] = $sensor_filter;
}
$latest_sql = "SELECT sensor_id, recorded_at, temperature_c, humidity_percent, light_lux
               FROM sensor_readings sr
               WHERE recorded_at = (SELECT MAX(recorded_at) FROM sensor_readings WHERE sensor_id = sr.sensor_id)
               $latest_where
               ORDER BY sensor_id";
$stmt = $db->prepare($latest_sql);
$stmt->execute($latest_params);
$latest = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Dagelijkse aggregatie (laatste 7 dagen)
$days = 7;
$agg_where = "WHERE recorded_at >= datetime('now', '-$days days')";
$agg_params = [];
if ($sensor_filter) {
    $agg_where .= " AND sensor_id = ?";
    $agg_params[] = $sensor_filter;
}
$agg_sql = "SELECT sensor_id,
                   date(recorded_at) AS dag,
                   MIN(temperature_c) AS temp_min,
                   ROUND(AVG(temperature_c),1) AS temp_gem,
                   MAX(temperature_c) AS temp_max,
                   ROUND(AVG(humidity_percent),1) AS vocht_gem,
                   ROUND(AVG(light_lux),0) AS lux_gem,
                   COUNT(*) AS metingen
            FROM sensor_readings
            $agg_where
            GROUP BY sensor_id, date(recorded_at)
            ORDER BY dag DESC, sensor_id";
$stmt2 = $db->prepare($agg_sql);
$stmt2->execute($agg_params);
$agg = $stmt2->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><?= __('climate_title') ?></h2>

<!-- Filters -->
<div class="filter-bar" style="margin-bottom:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
    <form method="GET" style="display:flex;gap:8px;align-items:center;">
        <label style="font-size:0.9em;color:#64748b;"><?= __('climate_sensor') ?>:</label>
        <select name="sensor" onchange="this.form.submit()" style="padding:4px 8px;border-radius:4px;border:1px solid #cbd5e1;">
            <option value=""><?= __('climate_all_sensors') ?></option>
            <?php foreach ($sensors as $s): ?>
            <option value="<?= htmlspecialchars($s) ?>" <?= $sensor_filter===$s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<!-- Laatste meting per sensor -->
<h3 style="margin:16px 0 8px;color:#334155;"><?= __('climate_latest') ?></h3>
<table class="data-table" style="width:100%;border-collapse:collapse;margin-bottom:24px;">
    <thead>
        <tr style="background:#f1f5f9;text-align:left;">
            <th style="padding:8px;"><?= __('climate_sensor') ?></th>
            <th style="padding:8px;"><?= __('climate_time') ?></th>
            <th style="padding:8px;text-align:right;">🌡 <?= __('climate_temp') ?></th>
            <th style="padding:8px;text-align:right;">💧 <?= __('climate_humidity') ?></th>
            <th style="padding:8px;text-align:right;">☀️ <?= __('climate_light') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($latest)): ?>
        <tr><td colspan="5" style="padding:16px;text-align:center;color:#94a3b8;"><?= __('climate_no_data') ?></td></tr>
        <?php else: ?>
        <?php foreach ($latest as $l): ?>
        <tr style="border-bottom:1px solid #e2e8f0;">
            <td style="padding:8px;font-weight:600;"><?= htmlspecialchars($l['sensor_id']) ?></td>
            <td style="padding:8px;color:#64748b;"><?= htmlspecialchars($l['recorded_at']) ?></td>
            <td style="padding:8px;text-align:right;"><?= $l['temperature_c'] !== null ? number_format($l['temperature_c'],1,',','.').' °C' : '—' ?></td>
            <td style="padding:8px;text-align:right;"><?= $l['humidity_percent'] !== null ? number_format($l['humidity_percent'],0,',','.') . ' %' : '—' ?></td>
            <td style="padding:8px;text-align:right;"><?= $l['light_lux'] !== null ? number_format($l['light_lux'],0,',','.') . ' lux' : '—' ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<!-- Dagoverzicht -->
<h3 style="margin:16px 0 8px;color:#334155;"><?= __('climate_daily_overview') ?></h3>
<table class="data-table" style="width:100%;border-collapse:collapse;">
    <thead>
        <tr style="background:#f1f5f9;text-align:left;">
            <th style="padding:8px;"><?= __('energy_date') ?></th>
            <th style="padding:8px;"><?= __('climate_sensor') ?></th>
            <th style="padding:8px;text-align:right;">🌡 <?= __('climate_temp') ?> (min/gem/max)</th>
            <th style="padding:8px;text-align:right;">💧 <?= __('climate_humidity') ?></th>
            <th style="padding:8px;text-align:right;">☀️ <?= __('climate_light') ?></th>
            <th style="padding:8px;text-align:right;"><?= __('climate_readings') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($agg)): ?>
        <tr><td colspan="6" style="padding:16px;text-align:center;color:#94a3b8;"><?= __('climate_no_data') ?></td></tr>
        <?php else: ?>
        <?php foreach ($agg as $a): ?>
        <tr style="border-bottom:1px solid #e2e8f0;">
            <td style="padding:8px;"><?= htmlspecialchars($a['dag']) ?></td>
            <td style="padding:8px;font-weight:600;"><?= htmlspecialchars($a['sensor_id']) ?></td>
            <td style="padding:8px;text-align:right;white-space:nowrap;"><?= number_format($a['temp_min'],1,',','.') ?> / <strong><?= number_format($a['temp_gem'],1,',','.') ?></strong> / <?= number_format($a['temp_max'],1,',','.') ?> °C</td>
            <td style="padding:8px;text-align:right;"><?= number_format($a['vocht_gem'],0,',','.') ?> %</td>
            <td style="padding:8px;text-align:right;"><?= number_format($a['lux_gem'],0,',','.') ?> lux</td>
            <td style="padding:8px;text-align:right;color:#64748b;"><?= $a['metingen'] ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<div class="next-step-bar" style="margin-top:24px;display:flex;justify-content:space-between;">
    <a href="dashboard.php" style="color:#64748b;text-decoration:none;">&larr; <?= __('back_dashboard') ?></a>
</div>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
<?php
require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_b13');

// Periode-filter
$periode = $_GET['periode'] ?? 'alle';
$where = '';
$params = [];
if ($periode === 'maand') {
    $where = "WHERE log_date >= date('now','start of month')";
}

// Samenvatting per type
$summary_sql = "SELECT UPPER(utility_type) AS type, 
                       SUM(reading_value) AS totaal, 
                       unit
                FROM utility_logs $where
                GROUP BY UPPER(utility_type), unit
                ORDER BY type";
$summary = $db->query($summary_sql)->fetchAll(PDO::FETCH_ASSOC);

// Alle rijen
$rows_sql = "SELECT id, log_date, log_time, utility_type, meter_id, 
                    reading_value, unit, source_type, batch_id, notes
             FROM utility_logs $where
             ORDER BY log_date DESC, log_time DESC";
$rows = $db->query($rows_sql)->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><?= __('energy_title') ?></h2>

<!-- Filters -->
<div class="filter-bar" style="margin-bottom:16px;display:flex;gap:12px;align-items:center;">
    <a href="?periode=alle" class="btn <?= $periode==='alle' ? 'btn-active' : 'btn-secondary' ?>"><?= __('energy_all') ?></a>
    <a href="?periode=maand" class="btn <?= $periode==='maand' ? 'btn-active' : 'btn-secondary' ?>"><?= __('energy_this_month') ?></a>
</div>

<!-- Samenvatting -->
<?php if (!empty($summary)): ?>
<div class="summary-cards" style="display:flex;gap:16px;margin-bottom:20px;flex-wrap:wrap;">
    <?php foreach ($summary as $s): ?>
    <div class="card" style="flex:1;min-width:140px;padding:16px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;">
        <div style="font-size:0.85em;color:#64748b;text-transform:uppercase;"><?= htmlspecialchars($s['type']) ?></div>
        <div style="font-size:1.6em;font-weight:700;color:#1e293b;"><?= number_format($s['totaal'], 2, ',', '.') ?></div>
        <div style="font-size:0.85em;color:#64748b;"><?= htmlspecialchars($s['unit']) ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Tabel -->
<table class="data-table" style="width:100%;border-collapse:collapse;">
    <thead>
        <tr style="background:#f1f5f9;text-align:left;">
            <th style="padding:8px;"><?= __('energy_date') ?></th>
            <th style="padding:8px;"><?= __('energy_time') ?></th>
            <th style="padding:8px;"><?= __('energy_type') ?></th>
            <th style="padding:8px;"><?= __('energy_meter') ?></th>
            <th style="padding:8px;text-align:right;"><?= __('energy_value') ?></th>
            <th style="padding:8px;"><?= __('energy_unit') ?></th>
            <th style="padding:8px;"><?= __('energy_batch') ?></th>
            <th style="padding:8px;"><?= __('energy_notes') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($rows)): ?>
        <tr><td colspan="8" style="padding:16px;text-align:center;color:#94a3b8;"><?= __('energy_no_data') ?></td></tr>
        <?php else: ?>
        <?php foreach ($rows as $r): ?>
        <tr style="border-bottom:1px solid #e2e8f0;">
            <td style="padding:8px;"><?= htmlspecialchars($r['log_date']) ?></td>
            <td style="padding:8px;"><?= htmlspecialchars($r['log_time']) ?></td>
            <td style="padding:8px;"><span class="badge" style="background:<?= strtoupper($r['utility_type'])==='WATER' ? '#dbeafe;color:#1e40af' : (strtoupper($r['utility_type'])==='GAS' ? '#fef3c7;color:#92400e' : '#f3e8ff;color:#6b21a8') ?>;padding:2px 8px;border-radius:4px;font-size:0.85em;"><?= htmlspecialchars(ucfirst(strtolower($r['utility_type']))) ?></span></td>
            <td style="padding:8px;"><?= htmlspecialchars($r['meter_id']) ?></td>
            <td style="padding:8px;text-align:right;font-weight:600;"><?= number_format($r['reading_value'], 2, ',', '.') ?></td>
            <td style="padding:8px;color:#64748b;"><?= htmlspecialchars($r['unit']) ?></td>
            <td style="padding:8px;"><?= $r['batch_id'] ? '#' . $r['batch_id'] : '—' ?></td>
            <td style="padding:8px;color:#64748b;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($r['notes'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>



<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
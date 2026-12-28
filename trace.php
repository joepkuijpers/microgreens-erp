<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B34', 'view');

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('b34_d_trace');

$melding = '';
$forward = null;   // batch -> seed lots + eindproducten
$backward = null;  // verpakking -> batch -> seed lots

$batchId = filter_input(INPUT_GET, 'batch_id', FILTER_VALIDATE_INT) ?: null;
$puId    = filter_input(INPUT_GET, 'pu_id', FILTER_VALIDATE_INT) ?: null;

try {
    // FORWARD: tracering vanaf een productiebatch
    if ($batchId) {
        $st = $db->prepare("SELECT id, batch_code, status, current_phase FROM production_batches WHERE id = ?");
        $st->execute([$batchId]);
        $batch = $st->fetch(PDO::FETCH_ASSOC);

        if ($batch) {
            // Zaaipartijen
            $st = $db->prepare("SELECT sl.id, sl.variety, sl.organic_status, sl.current_stock_grams
                                FROM germination_records gr
                                JOIN seed_inventory si ON si.id = gr.seed_inventory_id
                                JOIN seed_lots sl ON sl.id = si.seed_lot_id
                                WHERE gr.production_batch_id = ?");
            $st->execute([$batchId]);
            $forward = ['batch' => $batch, 'seed_lots' => $st->fetchAll(PDO::FETCH_ASSOC)];

            // Eindproducten + verpakkingen
            $st = $db->prepare("SELECT fi.id, fi.product_name, fi.weight_grams, fi.status,
                                       pu.id AS pu_id, pu.package_code
                                FROM finished_inventory fi
                                LEFT JOIN packaging_units pu ON pu.finished_inventory_id = fi.id
                                WHERE fi.production_batch_id = ?");
            $st->execute([$batchId]);
            $forward['products'] = $st->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $melding = "Batch $batchId niet gevonden.";
        }
    }

    // BACKWARD: tracering vanaf een verpakkingseenheid
    if ($puId) {
        $st = $db->prepare("SELECT pu.id, pu.package_code, fi.product_name, fi.production_batch_id
                            FROM packaging_units pu
                            LEFT JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
                            WHERE pu.id = ?");
        $st->execute([$puId]);
        $pu = $st->fetch(PDO::FETCH_ASSOC);

        if ($pu && $pu['production_batch_id']) {
            $st = $db->prepare("SELECT sl.id, sl.variety, sl.organic_status
                                FROM germination_records gr
                                JOIN seed_inventory si ON si.id = gr.seed_inventory_id
                                JOIN seed_lots sl ON sl.id = si.seed_lot_id
                                WHERE gr.production_batch_id = ?");
            $st->execute([(int)$pu['production_batch_id']]);
            $backward = ['pu' => $pu, 'seed_lots' => $st->fetchAll(PDO::FETCH_ASSOC)];
        } elseif ($pu) {
            $melding = "Verpakking $puId heeft geen gekoppelde productiebatch.";
        } else {
            $melding = "Verpakking $puId niet gevonden.";
        }
    }
} catch (Exception $e) {
    $melding = "Fout bij tracering: " . htmlspecialchars($e->getMessage());
}

// Recente batches en verpakkingen als startpunt
$recent_batches = $db->query("SELECT id, batch_code, status FROM production_batches ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$recent_pus = $db->query("SELECT id, package_code FROM packaging_units ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
?>
<div style="max-width: 900px; margin: 0 auto;">
    <h1>🔍 Batch- / verkooptracering</h1>
    <?php if ($melding): ?><div style="background:#f8d7da;color:#721c24;padding:12px;border-radius:5px;margin-bottom:16px;"><?= $melding ?></div><?php endif; ?>

    <div class="card" style="background:#fff;padding:20px;border-radius:8px;margin-bottom:20px;">
        <h2 style="margin-top:0;">Forward: vanaf productiebatch</h2>
        <form method="GET" style="display:flex;gap:10px;align-items:end;">
            <div style="flex:1;">
                <label><strong>Batch:</strong></label>
                <select name="batch_id" style="width:100%;padding:8px;">
                    <option value="">-- kies batch --</option>
                    <?php foreach ($recent_batches as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $batchId === (int)$b['id'] ? 'selected' : '' ?>>
                        #<?= (int)$b['id'] ?> · <?= htmlspecialchars($b['batch_code']) ?> (<?= htmlspecialchars($b['status']) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" style="background:#2980b9;color:#fff;border:none;padding:10px 18px;border-radius:4px;cursor:pointer;">Traceren →</button>
        </form>
    </div>

    <?php if ($forward): ?>
    <div class="card" style="background:#fff;padding:20px;border-radius:8px;margin-bottom:20px;">
        <h3>Batch <?= htmlspecialchars($forward['batch']['batch_code']) ?> (<?= htmlspecialchars($forward['batch']['status']) ?>)</h3>
        <h4>🌱 Zaadpartijen</h4>
        <table style="width:100%;border-collapse:collapse;">
            <thead><tr style="background:#f4f4f9;text-align:left;"><th style="padding:8px;">ID</th><th style="padding:8px;">Ras</th><th style="padding:8px;">Bio-status</th><th style="padding:8px;">Voorraad</th></tr></thead>
            <tbody>
            <?php if (empty($forward['seed_lots'])): ?><tr><td colspan="4" style="padding:10px;color:#999;">Geen zaadpartijen gekoppeld.</td></tr><?php endif; ?>
            <?php foreach ($forward['seed_lots'] as $sl): ?>
                <tr>
                    <td style="padding:8px;"><?= (int)$sl['id'] ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($sl['variety']) ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($sl['organic_status']) ?></td>
                    <td style="padding:8px;"><?= round($sl['current_stock_grams']) ?> g</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <h4>📦 Eindproducten / verpakkingen</h4>
        <table style="width:100%;border-collapse:collapse;">
            <thead><tr style="background:#f4f4f9;text-align:left;"><th style="padding:8px;">Product</th><th style="padding:8px;">Gewicht</th><th style="padding:8px;">Status</th><th style="padding:8px;">Verpakking</th></tr></thead>
            <tbody>
            <?php if (empty($forward['products'])): ?><tr><td colspan="4" style="padding:10px;color:#999;">Geen eindproducten.</td></tr><?php endif; ?>
            <?php foreach ($forward['products'] as $p): ?>
                <tr>
                    <td style="padding:8px;"><?= htmlspecialchars($p['product_name']) ?></td>
                    <td style="padding:8px;"><?= round($p['weight_grams']) ?> g</td>
                    <td style="padding:8px;"><?= htmlspecialchars($p['status']) ?></td>
                    <td style="padding:8px;">
                        <?php if ($p['pu_id']): ?>
                            <a href="?pu_id=<?= (int)$p['pu_id'] ?>" style="color:#2980b9;">#<?= (int)$p['pu_id'] ?> · <?= htmlspecialchars($p['package_code']) ?></a>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="card" style="background:#fff;padding:20px;border-radius:8px;margin-bottom:20px;">
        <h2 style="margin-top:0;">Backward: vanaf verpakking</h2>
        <form method="GET" style="display:flex;gap:10px;align-items:end;">
            <div style="flex:1;">
                <label><strong>Verpakkingseenheid:</strong></label>
                <select name="pu_id" style="width:100%;padding:8px;">
                    <option value="">-- kies verpakking --</option>
                    <?php foreach ($recent_pus as $pu): ?>
                    <option value="<?= (int)$pu['id'] ?>" <?= $puId === (int)$pu['id'] ? 'selected' : '' ?>>
                        #<?= (int)$pu['id'] ?> · <?= htmlspecialchars($pu['package_code']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" style="background:#8b5cf6;color:#fff;border:none;padding:10px 18px;border-radius:4px;cursor:pointer;">← Traceren</button>
        </form>
    </div>

    <?php if ($backward): ?>
    <div class="card" style="background:#fff;padding:20px;border-radius:8px;margin-bottom:20px;">
        <h3>Verpakking #<?= (int)$backward['pu']['id'] ?> (<?= htmlspecialchars($backward['pu']['package_code']) ?>)</h3>
        <p>Product: <strong><?= htmlspecialchars($backward['pu']['product_name'] ?? '—') ?></strong></p>
        <h4>🌱 Herkomst zaadpartijen</h4>
        <table style="width:100%;border-collapse:collapse;">
            <thead><tr style="background:#f4f4f9;text-align:left;"><th style="padding:8px;">ID</th><th style="padding:8px;">Ras</th><th style="padding:8px;">Bio-status</th></tr></thead>
            <tbody>
            <?php if (empty($backward['seed_lots'])): ?><tr><td colspan="3" style="padding:10px;color:#999;">Geen zaadpartijen gevonden.</td></tr><?php endif; ?>
            <?php foreach ($backward['seed_lots'] as $sl): ?>
                <tr>
                    <td style="padding:8px;"><?= (int)$sl['id'] ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($sl['variety']) ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($sl['organic_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<div class="next-step-bar">
    <div><a href="b34_all_modules.php" style="color:#666; text-decoration:none;">← Alle modules</a></div>
</div>
<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
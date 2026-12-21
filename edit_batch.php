<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B01', 'view');
require_once __DIR__ . '/app/includes/language.php';
require_once __DIR__ . '/app/db_connect.php';
require_once __DIR__ . '/app/includes/seed_transaction.php';

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    die(__('invalid_batch_id'));
}

$stmt = $db->prepare("
    SELECT
        id,
        crop_type AS crop,
        planned_sow_date AS sow_date,
        expected_harvest_date,
        tray_count,
        tray_type,
        status,
        started_at,
        notes
    FROM production_batches
    WHERE id = :id
");
$stmt->execute([':id' => $id]);
$batch = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$batch) {
    die(__('batch_not_found'));
}

// Zaadvoorraad: LIVE-tabel is seed_inventory (PRAGMA-bewijs: stock_grams,
// geen naam-kolom — label daarom met id; naam via seed_lots later besluit)
$inventoryItems = $db->query("
    SELECT id, stock_grams
    FROM seed_inventory
    ORDER BY id ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Huidig zaadverbruik van deze batch (batch_materials) als prefill
$matStmt = $db->prepare("
    SELECT inventory_id, quantity_used
    FROM batch_materials
    WHERE batch_id = :b
    ORDER BY id ASC
");
$matStmt->execute([':b' => $id]);
$materials = $matStmt->fetchAll(PDO::FETCH_ASSOC);
$currentInventoryId = $materials[0]['inventory_id'] ?? null;
$currentSeedAmount  = 0.0;
foreach ($materials as $m) { $currentSeedAmount += (float)$m['quantity_used']; }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $crop = trim($_POST['crop'] ?? '');
    $sowDate = trim($_POST['sow_date'] ?? '');
    $expectedHarvestDate = trim($_POST['expected_harvest_date'] ?? '');
    $trayCount = (int)($_POST['tray_count'] ?? 1);
    $trayType = trim($_POST['tray_type'] ?? '');
    $status = trim($_POST['status'] ?? 'ACTIEF');
    $newInventoryId = (int)($_POST['inventory_id'] ?? 0);
    $newSeedAmount = (float)($_POST['seed_amount'] ?? 0);

    if ($crop === '' || $sowDate === '' || $trayCount <= 0) {
        $errors[] = __('invalid_batch_input');
    }

    if (empty($errors)) {
        try {
            // 1. batch-velden (eigen transactie)
            $db->beginTransaction();
            $db->prepare("
                UPDATE production_batches
                SET crop_type = :crop,
                    planned_sow_date = :sow_date,
                    expected_harvest_date = :expected_harvest_date,
                    tray_count = :tray_count,
                    tray_type = :tray_type,
                    status = :status
                WHERE id = :id
            ")->execute([
                ':crop' => $crop,
                ':sow_date' => $sowDate,
                ':expected_harvest_date' => $expectedHarvestDate,
                ':tray_count' => $trayCount,
                ':tray_type' => $trayType,
                ':status' => $status,
                ':id' => $id
            ]);
            $db->commit();

            // 2. zaadmutatie via de ENIGE gedeelde route
            if ($newInventoryId > 0) {
                apply_seed_change($db, $id, $newInventoryId, $newSeedAmount,
                    'Zaadverbruik bijgewerkt via batchbewerking');
            }

            header('Location: b01_batch.php');
            exit;
        } catch (Exception $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            $errors[] = $e->getMessage();
        }
    }
}

include 'app/includes/header.php';
?>

<div class="main">
    <h1>✏️ <?= htmlspecialchars(__('edit_batch')) ?></h1>

    <?php if (!empty($errors)): ?>
        <div class="card" style="border-color:#dc2626;">
            <?php foreach ($errors as $err): ?>
                <p style="color:#dc2626;"><?= htmlspecialchars($err) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <form method="post">
            <p>
                <?= htmlspecialchars(__('crop')) ?><br>
                <input type="text" name="crop" value="<?= htmlspecialchars($batch['crop']) ?>" required>
            </p>

            <p>
                <?= htmlspecialchars(__('sowing_date')) ?><br>
                <input type="date" name="sow_date" value="<?= htmlspecialchars($batch['sow_date']) ?>" required>
            </p>

            <p>
                <?= htmlspecialchars(__('expected_harvest_date')) ?><br>
                <input type="date" name="expected_harvest_date" value="<?= htmlspecialchars($batch['expected_harvest_date'] ?? '') ?>">
            </p>

            <p>
                <?= htmlspecialchars(__('tray_count')) ?><br>
                <input type="number" name="tray_count" value="<?= htmlspecialchars($batch['tray_count']) ?>" min="1" required>
            </p>

            <p>
                <?= htmlspecialchars(__('tray_type')) ?><br>
                <input type="text" name="tray_type" value="<?= htmlspecialchars($batch['tray_type'] ?? '') ?>">
            </p>

            <p>
                <?= htmlspecialchars(__('seed_usage')) ?><br>
                <select name="inventory_id">
                    <option value="">-- <?= htmlspecialchars(__('choose_seed_inventory')) ?> --</option>
                    <?php foreach ($inventoryItems as $item): ?>
                        <option value="<?= htmlspecialchars((string)$item['id']) ?>" <?= ($currentInventoryId !== null && (int)$currentInventoryId === (int)$item['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars(__('seed_inventory')) ?> #<?= (int)$item['id'] ?>
                            (<?= number_format((float)$item['stock_grams'], 2, ',', '.') ?> g <?= htmlspecialchars(__('available')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <?= htmlspecialchars(__('seed_amount')) ?><br>
                <input type="number" step="0.01" name="seed_amount" value="<?= htmlspecialchars((string)$currentSeedAmount) ?>" min="0" required>
            </p>

            <p>
                <?= htmlspecialchars(__('status')) ?><br>
                <select name="status">
                    <?php foreach (['ACTIEF', 'AFGEROND', 'GEANNULEERD'] as $statusOpt): ?>
                        <option value="<?= htmlspecialchars($statusOpt) ?>" <?= ($batch['status'] === $statusOpt) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($statusOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <button class="btn" type="submit">💾 <?= htmlspecialchars(__('save')) ?></button>
                <a class="btn" href="b01_batch.php"><?= htmlspecialchars(__('back')) ?></a>
            </p>
        </form>
    </div>
</div>

<?php include 'app/includes/footer.php'; ?>
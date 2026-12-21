<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B07', 'view');

// R101-rewrite (sessie 12): schrijft uitsluitend naar tray_assignments.
// GEEN schrijfacties meer op production_batches.rack_position/rack_id.
// Bron van waarheid = tray_assignments-laag (besluit R101).

$message = '';
$error = '';
$occupiedPositions = [];

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_b07');

// ---------- 1) Locatietabel: BEWEZEN (tmp_rackloc_cols.php, sessie 12) ----------
// rack_locations: id (PK), rack_code, shelf_number, tray_position, tray_type, is_active, notes — 24 rijen
$locTable    = 'rack_locations';
$locIdCol    = 'id';
$locLabelCol = "rack_code || ' - S' || shelf_number || 'P' || tray_position";
$locFilter   = " WHERE is_active = 1"; // alleen actieve posities
// ---------- 2) POST: toewijzen via tray_assignments ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int)$_POST['batch_id'];
    $locId = (int)$_POST['rack_location_id'];

    try {
        $db->beginTransaction();

        // bezet-check binnen tray_assignments (actieve toewijzingen)
        $check = $db->prepare("SELECT id FROM tray_assignments WHERE rack_location_id = ? AND status = 'occupied' AND released_at IS NULL");
        $check->execute([$locId]);
        if ($check->fetch()) {
            throw new Exception("Positie is al bezet!");
        }

        // batch bestaat en is gestart?
        $b = $db->prepare("SELECT id, batch_code FROM production_batches WHERE id = ? AND started_at IS NOT NULL");
        $b->execute([$batchId]);
        $batch = $b->fetch(PDO::FETCH_ASSOC);
        if (!$batch) {
            throw new Exception("Batch #$batchId niet gevonden of niet gestart.");
        }

        $ins = $db->prepare("INSERT INTO tray_assignments (batch_id, rack_location_id, status, tray_count) VALUES (?, ?, 'occupied', 1)");
        $ins->execute([$batchId, $locId]);

        $db->commit();
        $message = "Batch #{$batchId} ({$batch['batch_code']}) toegewezen aan locatie {$locId}.";
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $error = "Fout bij toewijzen: " . $e->getMessage();
    }
}

// ---------- 3) Beschikbare batches: geen actieve toewijzing in tray_assignments ----------
$sqlBatches = "SELECT pb.id, pb.batch_code, pb.started_at
               FROM production_batches pb
               WHERE pb.started_at IS NOT NULL
                 AND pb.id NOT IN (SELECT batch_id FROM tray_assignments WHERE status = 'occupied' AND released_at IS NULL)
               ORDER BY pb.started_at DESC";
$availableBatches = $db->query($sqlBatches)->fetchAll(PDO::FETCH_ASSOC);

// ---------- 4) Bezetting uit tray_assignments ----------
$sqlOccupied = "SELECT ta.rack_location_id, ta.assigned_at, pb.batch_code
                FROM tray_assignments ta
                LEFT JOIN production_batches pb ON pb.id = ta.batch_id
                WHERE ta.status = 'occupied' AND ta.released_at IS NULL
                ORDER BY ta.rack_location_id ASC";
$occupiedPositions = $db->query($sqlOccupied)->fetchAll(PDO::FETCH_ASSOC);
$occupiedMap = array_column($occupiedPositions, 'batch_code', 'rack_location_id');

// ---------- 5) Vrije locaties ----------
$allLocations = $db->query("SELECT id AS loc_id, {$locLabelCol} AS loc_label FROM rack_locations{$locFilter} ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="container mt-4">
    <h2>📦 Batch Toewijzing (tray_assignments)</h2>
    <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="row">
        <div class="col-md-6">
            <div class="card"><div class="card-header">Nieuwe Toewijzing</div><div class="card-body">
                <form method="POST">
                    <div class="mb-3"><label>Kies Batch</label><select name="batch_id" class="form-select" required>
                        <option value="">-- Selecteer --</option>
                        <?php foreach ($availableBatches as $b): ?>
                            <option value="<?= (int)$b['id'] ?>">#<?= (int)$b['id'] ?> - <?= htmlspecialchars($b['batch_code']) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                    <div class="mb-3"><label>Kies Locatie</label><select name="rack_location_id" class="form-select" required>
                        <option value="">-- Selecteer --</option>
                        <?php foreach ($allLocations as $loc): ?>
                            <?php if (!isset($occupiedMap[$loc['loc_id']])): ?>
                                <option value="<?= (int)$loc['loc_id'] ?>"><?= htmlspecialchars($loc['loc_label']) ?> (Vrij)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select></div>
                    <button type="submit" name="assign_batch" class="btn btn-primary">Toewijzen</button>
                </form>
            </div></div>
        </div>
        <div class="col-md-6">
            <div class="card"><div class="card-header">Huidige Bezetting</div><div class="card-body">
                <ul class="list-group">
                    <?php foreach ($occupiedPositions as $pos): ?>
                        <li class="list-group-item d-flex justify-content-between">Locatie <?= (int)$pos['rack_location_id'] ?> <span class="badge bg-primary"><?= htmlspecialchars($pos['batch_code'] ?? 'onbekend') ?></span></li>
                    <?php endforeach; ?>
                    <?php if (empty($occupiedPositions)): ?><li class="list-group-item text-muted">Geen batches toegewezen.</li><?php endif; ?>
                </ul>
            </div></div>
        </div>
    </div>
    <div class="mt-3"><a href="dashboard_full.php" class="btn btn-secondary">← Terug</a></div>
</div>
<div class="next-step-bar">
    <div><a href="index.php" style="color:#666; text-decoration:none;">← Dashboard</a></div>
    <div><a href="b28_watchdog.php">Watchdog →</a></div>
</div>
<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
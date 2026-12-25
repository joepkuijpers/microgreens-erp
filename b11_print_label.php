<?php
require_once __DIR__ . '/app/includes/auth.php';
require_once __DIR__ . '/vendor/autoload.php';
auth_require_login();
auth_require_role('B11', 'view');

/**
 * B11 - Print Label Generator
 * Doel: Printvriendelijk label met QR-code voor traceability.
 * Usage: b11_print_label.php?label=PKG-GOLDEN-TEST-001
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/app/includes/config.php'; // geeft db() + correct absoluut ERP_DB
$db = db();
try {
    $pdo = db();

require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_b11_print_label');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("DB Fout: " . $e->getMessage()); }

$label_code = $_GET['label'] ?? '';
$data = null;
$error = '';

if (!empty($label_code)) {
    try {
        // EEN verpakking + eindproduct + batch (alleen echte kolommen)
        $stmt = $pdo->prepare("
            SELECT pu.id, pu.package_code, pu.total_weight_g, pu.expiry_date, pu.created_at,
                   fi.product_name, fi.production_batch_id, pb.batch_code
            FROM packaging_units pu
            JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
            LEFT JOIN production_batches pb ON pb.id = fi.production_batch_id
            WHERE pu.package_code = ?
            ORDER BY pu.created_at DESC LIMIT 1
        ");
        $stmt->execute([$label_code]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$data) { $error = "Label niet gevonden."; }
    } catch (Exception $e) { $error = "Fout: " . $e->getMessage(); }
}

$organic = false;
$crops = [];
if ($data && $data['production_batch_id']) {
    // Zaaipartijen van de batch (gemengd = meerdere) + certificaatstatus
    $c = $pdo->prepare("
        SELECT sl.variety, sl.organic_status, sl.certificate_number,
               sl.certificate_valid_until, bm.quantity_used
        FROM batch_materials bm
        JOIN seed_inventory si ON si.id = bm.inventory_id
        JOIN seed_lots sl       ON sl.id = si.seed_lot_id
        WHERE bm.batch_id = ?
    ");
    $c->execute([$data['production_batch_id']]);
    $crops = $c->fetchAll(PDO::FETCH_ASSOC);

    // val-door-design: BIOLOGISCH alleen als ALLE partijen CERTIFIED + geldend certificaat
    $today = date('Y-m-d');
    $organic = $crops && !array_filter($crops, function ($r) use ($today) {
        $valid = $r['certificate_valid_until'] !== null && $r['certificate_valid_until'] >= $today;
        return !($r['organic_status'] === 'CERTIFIED' && $valid);
    });

    // HTML-sleutels doorrekenen naar echte kolommen (zodat HTML-onderaan werkt)
    $data['label_code']   = $data['package_code'];
    $data['crop_type']    = $data['product_name'];
    $data['batch_code']   = $data['batch_code'] ?? '—';
    $data['best_before_date'] = $data['expiry_date'];
    $data['package_type'] = $data['product_name'];
    $data['certificate_ref'] = $organic ? ($crops[0]['certificate_number'] ?? null) : null;
}

$qr_content = "";
if ($data) {
    $qr_content = "LABEL:{$data['package_code']}\nPRODUCT:{$data['product_name']}\nWEIGHT:{$data['total_weight_g']}g\nTHT:{$data['expiry_date']}\nORGANIC:" . ($organic ? 'CERTIFIED' : 'CONVENTIONAL');
}
?>



    
    
    <style>
        body { font-family: 'Arial', sans-serif; background: #eee; padding: 20px; }
        .no-print { margin-bottom: 20px; background: #fff; padding: 15px; border-radius: 5px; }
        
        /* LABEL STIJL (A6 of 100x150mm formaat) */
        .label-container {
            width: 380px; /* ~100mm */
            height: 550px; /* ~150mm */
            background: #fff;
            border: 2px solid #000;
            padding: 15px;
            box-sizing: border-box;
            margin: 0 auto;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        
        .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 10px; }
        .header h1 { margin: 0; font-size: 24px; text-transform: uppercase; }
        .header .organic-logo { font-size: 12px; font-weight: bold; color: #006400; margin-top: 5px; }
        
        .product-info { font-size: 18px; line-height: 1.4; }
        .product-name { font-size: 28px; font-weight: bold; margin: 10px 0; text-transform: uppercase; }
        .batch-code { font-family: 'Courier New', monospace; font-size: 14px; background: #f0f0f0; padding: 2px 5px; }
        
        .details { margin-top: 10px; font-size: 16px; }
        .details div { margin-bottom: 5px; display: flex; justify-content: space-between; }
        .label-bold { font-weight: bold; }
        
        .qr-section { text-align: center; margin-top: 15px; border-top: 1px dashed #000; padding-top: 10px; }
        .qr-code {
            width: 120px; height: 120px;
            margin: 0 auto;
        }
        }
        .qr-text { font-size: 10px; margin-top: 5px; color: #555; }
        
        .footer { font-size: 10px; text-align: center; margin-top: 10px; color: #666; }
        
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none; }
            .label-container { border: 1px solid #000; margin: 0; page-break-inside: avoid; }
        }
    </style>



<div class="no-print">
    <h2>🖨️ Label Preview</h2>
    <?php if ($error): ?>
        <p style="color:red"><?= htmlspecialchars($error) ?></p>
    <?php elseif ($data): ?>
        <p><strong>Label:</strong> <?= htmlspecialchars($data['label_code']) ?></p>
        <button onclick="window.print()" style="padding:10px 20px; font-size:16px; cursor:pointer;">🖨️ Print Label</button>
        <br><br>
        <p><em>Tip: Gebruik 'Save as PDF' als je geen printer hebt aangesloten.</em></p>
    <?php else: ?>
        <form method="GET">
            <label>Label Code:</label>
            <input type="text" name="label" placeholder="Bijv. PKG-GOLDEN-TEST-001" style="padding:5px; width:200px;">
            <button type="submit">Toon Label</button>
        </form>
        <p><em>Voorbeeld: <a href="?label=PKG-GOLDEN-TEST-001">PKG-GOLDEN-TEST-001</a></em></p>
    <?php endif; ?>
</div>

<?php if ($data): ?>
<div class="label-container">
    <div>
        <div class="header">
            <h1><?= htmlspecialchars($data['crop_type']) ?></h1>
            <?php if ($organic): ?>
                <div class="organic-logo">🌱 BIOLOGISCH GETEELT</div>
                <div style="font-size:10px;">Certificaat: <?= htmlspecialchars($data['certificate_ref'] ?? 'Niet gevonden') ?></div>
            <?php else: ?>
                <div class="organic-logo">CONVENTIONEEL</div>
            <?php endif; ?>
        </div>

        <div class="product-info">
            <div class="product-name"><?= htmlspecialchars($data['crop_type']) ?></div>
            <div>Batch: <span class="batch-code"><?= htmlspecialchars($data['batch_code']) ?></span></div>
            <div>Netto Gewicht: <strong><?= number_format($data['total_weight_g'], 0) ?> gram</strong></div>
        </div>

        <div class="details">
            <div><span class="label-bold">THT Datum:</span> <span><?= $data['best_before_date'] ? date('d-m-Y', strtotime($data['best_before_date'])) : '—' ?></span></div>
            <div><span class="label-bold">Verpakt op:</span> <span><?= $data['created_at'] ? date('d-m-Y', strtotime($data['created_at'])) : '—' ?></span></div>
            <div><span class="label-bold">Verpakking:</span> <span><?= htmlspecialchars($data['package_type']) ?></span></div>
        </div>
    </div>

    <div class="qr-section">
        <div class="qr-code"><?php
            $qrOptions = new chillerlan\QRCode\QROptions;
            $qrOptions->outputInterface = chillerlan\QRCode\Output\QRMarkupSVG::class;
            $qrOptions->eccLevel = 'L';
            $qrOptions->outputBase64 = false;
            echo (new chillerlan\QRCode\QRCode($qrOptions))->render($qr_content);
        ?></div>
        <div class="qr-text">Scan voor traceability info</div>
        <div style="font-size:9px; font-family:monospace; margin-top:5px;"><?= htmlspecialchars($data['label_code']) ?></div>
    </div>
    
    <div class="footer">
        Microgreens ERP &copy; <?= date('Y') ?>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>

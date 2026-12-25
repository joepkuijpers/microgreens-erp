<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
require_once __DIR__ . '/app/includes/language.php';
require_once __DIR__ . '/app/db_connect.php';
require_once __DIR__ . '/app/includes/seed_transaction.php';

$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $batch_id      = (int)($_POST['batch_id'] ?? 0);
    $inventory_id  = (int)($_POST['inventory_id'] ?? 0);
    $quantity_used = (float)($_POST['quantity_used'] ?? 0);

    if ($batch_id <= 0 || $inventory_id <= 0 || $quantity_used < 0) {
        $errors[] = 'Ongeldige invoer.';
    }

    if (empty($errors)) {
        try {
            apply_seed_change($db, $batch_id, $inventory_id, $quantity_used,
                'Materiaalverbruik geregistreerd via materiaalformulier');
            $successMessage = 'Materiaalverbruik opgeslagen en voorraad bijgewerkt!';
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$batches = $db->query("SELECT id, batch_code AS crop FROM production_batches ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$inventory = $db->query("SELECT si.id, si.stock_grams, sl.variety FROM seed_inventory si LEFT JOIN seed_lots sl ON sl.id = si.seed_lot_id ORDER BY si.id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<h1>Materiaalverbruik registreren</h1>

<?php if (!empty($errors)): ?>
    <div class="card" style="border-color:#dc2626;">
        <?php foreach ($errors as $err): ?>
            <p style="color:#dc2626;"><?= htmlspecialchars($err) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($successMessage !== ''): ?>
    <div class="card" style="border-color:#16a34a;">
        <p style="color:#16a34a;"><?= htmlspecialchars($successMessage) ?></p>
    </div>
<?php endif; ?>

<form method="post">

Teelt:<br>
<select name="batch_id">
<?php foreach ($batches as $b) { echo "<option value='" . (int)$b['id'] . "'>" . (int)$b['id'] . " - " . htmlspecialchars($b['crop']) . "</option>"; } ?>
</select><br><br>

Voorraaditem (seed_inventory):<br>
<select name="inventory_id">
<?php foreach ($inventory as $i) { $naam = !empty($i['variety']) ? $i['variety'] . ' - ' : ''; echo "<option value='" . (int)$i['id'] . "'>" . htmlspecialchars($naam) . "#" . (int)$i['id'] . " - " . number_format((float)$i['stock_grams'], 2, ',', '.') . " g</option>"; } ?>
</select><br><br>

Hoeveel gebruikt (gram):<br>
<input type="number" step="0.01" name="quantity_used" required><br><br>

<input type="submit" value="Opslaan">
</form>

<br>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
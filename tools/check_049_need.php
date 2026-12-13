<?php
// tools/check_049_need.php
// Draai: php tools\check_049_need.php   (vanuit project-root)

$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function cols(PDO $db, string $t): array {
    $out = [];
    foreach ($db->query("PRAGMA table_info($t)") as $r) $out[] = $r['name'];
    return $out;
}

// Alleen echte SLEUTEL-kolommen (eindigen op _id), geen type-labels zoals output_type
function keyCols(array $cols, array $words): array {
    return array_values(array_filter($cols, function ($c) use ($words) {
        if (substr($c, -3) !== '_id') return false;          // must be a key
        foreach ($words as $w) {
            if (stripos($c, $w) !== false) return true;
        }
        return false;
    }));
}

echo "=== finished_inventory: echte batch-/output-SLEUTEL (kolom eindigend op _id)? ===\n";
$fi = cols($db, 'finished_inventory');
echo "  alle kolommen: " . implode(', ', $fi) . "\n";
$fiKeys = keyCols($fi, ['batch', 'output']);
echo $fiKeys
    ? "  SLEUTEL gevonden: " . implode(', ', $fiKeys) . "\n"
    : "  GEEN echte batch-/output-sleutel (output_type is alleen een label)\n";

echo "\n=== production_outputs: verbindt die batch met eindproduct? ===\n";
$po = cols($db, 'production_outputs');
echo "  kolommen: " . implode(', ', $po) . "\n";
$poBatch = keyCols($po, ['batch']);
$poFin   = keyCols($po, ['finished', 'product', 'inventory']);
echo "  batch-sleutel: " . ($poBatch ? implode(',', $poBatch) : 'GEEN') . "\n";
echo "  finished-/product-sleutel: " . ($poFin ? implode(',', $poFin) : 'GEEN') . "\n";

echo "\n=== Eindproducten in voorraad? ===\n";
$n = $db->query("SELECT COUNT(*) c FROM finished_inventory")->fetch(PDO::FETCH_ASSOC)['c'];
echo "  finished_inventory rijen: $n\n";

echo "\n=== Beslissingsadvies ===\n";
$direct   = !empty($fiKeys);                 // finished_inventory heeft al een batch-sleutel
$indirect = !empty($poBatch) && !empty($poFin); // outputs bridge batch->finished

if ($direct) {
    echo "  → Directe verwijzing bestaat al in finished_inventory. 049 = SKIPPED (dubbel).\n";
} elseif ($indirect) {
    echo "  → INDIRECT pad mogelijk via production_outputs (batch_id + product-sleutel).\n";
    echo "    Keuze: SKIPPED als FORWARD-trace via outputs volstaat;\n";
    echo "             APPLIED als directe batch->eindproduct-link gewenst is.\n";
} else {
    echo "  → GEEN pad batch->eindproduct. Voor FORWARD-recall is 049 = APPLIED nodig.\n";
}
<?php
// tools/schema_contract_report.php  — P-G1: schema_contract vs §29
// Run op Live:  $env:ERP_ENV="production"; php tools/schema_contract_report.php
declare(strict_types=1);

require_once __DIR__ . '/../app/includes/config.php'; // geeft db() + ERP_DB

function table_exists(PDO $db, string $t): bool {
    $s = $db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
    $s->execute([$t]);
    return (bool) $s->fetchColumn();
}

function columns(PDO $db, string $t): array {
    // PRAGMA names cannot be bound; $t comes from our own contract map only.
    $rows = $db->query("PRAGMA table_info(\"$t\")")->fetchAll(PDO::FETCH_ASSOC);
    return array_map(fn($r) => $r['name'], $rows);
}

// §29 contract (REFERENTIE 15-12). Pas dit aan als §29 wijzigt.
$contract = [
    'production_batches' => ['id','batch_code','status','planned_quantity','actual_quantity','quantity_unit','started_at','completed_at','notes','created_at','rack_position','rack_id','crop_id','crop_type','tray_count','tray_type','expected_harvest_date','planned_sow_date','track_color','archived_at','is_demo','current_phase','version','row_version','retention_until'],
    'packaging_units' => ['id','finished_inventory_id','package_code','total_weight_g','packaging_date','expiry_date','qr_data','status','created_at','sale_price_eur','quarantine_reason'],
    'finished_inventory' => ['id','harvest_id','product_name','weight_grams','harvest_date','expiry_date','status','output_type','is_demo','production_batch_id'],
    'seed_inventory' => ['id','seed_lot_id','supplier_id','stock_grams','added_at','cost_price_eur'],
    'seed_lots' => ['id','variety','supplier_id','organic_status','certificate_number','certificate_valid_until','initial_stock_grams','current_stock_grams','created_at','blackout_days','blackout_light_hours','crop_profile_id','unavailable_reason'],
    'suppliers' => ['id','name','contact_email','certificate_code','certificate_expiry','organic_status','is_skal_validated'],
    'erp_users' => ['id','username','display_name','password_hash','role','is_active','failed_login_attempts','locked_until','last_login_at','password_changed_at','created_at','updated_at'],
];

$db = db();
echo "DB: " . ERP_DB . "\n\n";

$drift = 0;
foreach ($contract as $table => $expected) {
    if (!table_exists($db, $table)) {
        echo "[$table] TABEL ONTBREKT\n"; $drift++; continue;
    }
    $actual = columns($db, $table);
    $missing = array_diff($expected, $actual); // §29 belooft, DB heeft niet
    $extra   = array_diff($actual, $expected); // DB heeft, §29 noemt niet
    if (!$missing && !$extra) { echo "[$table] OK\n"; continue; }
    $drift++;
    echo "[$table] DRIFT\n";
    if ($missing) echo "  mist t.o.v. §29: " . implode(', ', $missing) . "\n";
    if ($extra)   echo "  extra (niet in §29): " . implode(', ', $extra) . "\n";
}

echo "\nTotaal getabellen met drift: $drift\n";
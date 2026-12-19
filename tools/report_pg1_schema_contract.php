<?php
require_once __DIR__ . '/../app/includes/config.php';
echo "ERP_ENV-DB: " . ERP_DB . PHP_EOL . PHP_EOL;

// ---- Contract: tabel => kolommen (bewezen via PRAGMA 16-12) ----
$contract = [
    'batch_materials' => ['id','batch_id','inventory_id','quantity_used','retention_until'],
    'production_batches' => ['id','batch_code','status','planned_quantity','actual_quantity','quantity_unit','started_at','completed_at','notes','created_at','rack_position','rack_id','crop_id','crop_type','tray_count','tray_type','expected_harvest_date','planned_sow_date','track_color','archived_at','is_demo','current_phase','version','row_version','retention_until'],
    'seed_inventory' => ['id','seed_lot_id','supplier_id','stock_grams','added_at','cost_price_eur'],
    'germination_records' => ['id','seed_inventory_id','tray_id','quantity_seeds','start_date','expected_harvest_date','status','operator','production_batch_id','notes','blackout_days','blackout_light_hours'],
    'inventory' => ['id','item_name','category','quantity','unit','unit_cost','supplier_id','is_active','lot_number','expiration_date','organic_certified','supplier_batch_ref','organic_status','certificate_code','purchase_date','created_at','updated_at','organic_certificate_ref','composition'],
    'seed_lots' => ['id','variety','supplier_id','organic_status','certificate_number','certificate_valid_until','initial_stock_grams','current_stock_grams','created_at','blackout_days','blackout_light_hours','crop_profile_id','unavailable_reason'],
    'suppliers' => ['id','name','contact_email','certificate_code','certificate_expiry','organic_status','is_skal_validated'],
    'harvests' => ['id','germination_record_id','harvest_date','weight_grams','quality_status','operator','notes','is_demo'],
    'finished_inventory' => ['id','harvest_id','product_name','weight_grams','harvest_date','expiry_date','status','output_type','is_demo','production_batch_id'],
    'packaging_units' => ['id','finished_inventory_id','package_code','total_weight_g','packaging_date','expiry_date','qr_data','status','created_at','sale_price_eur','quarantine_reason'],
    'sales' => ['id','customer_name','sale_date','product','quantity','amount','status','customer_id','product_id','batch_id','harvest_id','is_demo'],
    'deliveries' => ['id','run_id','sale_id','destination','delivery_status','delivered_at','notes','created_at'],
    'customer_feedback' => ['id','customer_id','type','severity','message','status','sale_id','resolution','created_at','resolved_at','resolved_by'],
    'invoice_items' => ['id','invoice_id','packaging_unit_id','product_name','quantity','unit_price','total_price','batch_id'],
    ];

// ---- Vergelijking ----
echo "=== SCHEMA-CONTRACT-VERGELIJKING ===" . PHP_EOL;
$drift = 0;
foreach ($contract as $t => $cols) {
    $exists = db()->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='{$t}'")->fetchColumn();
    if (!$exists) { echo "  DRIFT: tabel {$t} BESTAAT NIET" . PHP_EOL; $drift++; continue; }
    $live = [];
    foreach (db()->query("PRAGMA table_info([{$t}])") as $c) { $live[] = $c['name']; }
    $missing = array_diff($cols, $live);
    $extra = array_diff($live, $cols);
    if ($missing || $extra) {
        $drift++;
        echo "  DRIFT op {$t}:" . PHP_EOL;
        foreach ($missing as $m) { echo "    ontbreekt: {$m}" . PHP_EOL; }
        foreach ($extra as $e) { echo "    extra: {$e}" . PHP_EOL; }
    } else {
        echo "  OK: {$t} (" . count($live) . " kolommen)" . PHP_EOL;
    }
}
echo PHP_EOL . "TABELLEN GECONTROLEERD: " . count($contract) . " | DRIFT: {$drift} (verwacht: 0)" . PHP_EOL;

// ---- CHECK's + DEFAULT's op de 4 organic-tabellen (bewijs 068/069 nog aanwezig) ----
echo PHP_EOL . "=== ORGANIC-CHECK's + DEFAULT's (068/069) ===" . PHP_EOL;
foreach (['suppliers' => 'organic_status', 'freeze_dry_processes' => 'organic_status_snapshot', 'seed_lots' => 'organic_status', 'inventory' => 'organic_status'] as $t => $c) {
    $sql = db()->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='{$t}'")->fetchColumn();
    $hasCheck = (strpos($sql, "CHECK") !== false && stripos($sql, $c) !== false);
    echo "  {$t}.{$c}: CHECK aanwezig: " . ($hasCheck ? "JA" : "NEE!") . PHP_EOL;
}

// ---- Spookreferenties ----
echo PHP_EOL . "=== SPOOK-REFERENTIES (_old_ in sql) ===" . PHP_EOL;
$old = db()->query("SELECT type, name FROM sqlite_master WHERE sql LIKE '%REFERENCES \"%_old_%' OR name LIKE '%_old_0%'")->fetchAll(PDO::FETCH_ASSOC);
echo "  gevonden: " . count($old) . " (verwacht: 0)" . PHP_EOL;
foreach ($old as $o) { echo "    {$o['type']} {$o['name']}" . PHP_EOL; }
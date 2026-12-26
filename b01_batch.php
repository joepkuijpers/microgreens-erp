<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B01', 'view');

require_once __DIR__ . '/app/includes/header.php';
require_once __DIR__ . '/app/includes/audit.php';
require_once __DIR__ . '/app/includes/organic_gate.php';
require_once __DIR__ . '/app/includes/auth.php';
require_once __DIR__ . '/app/includes/track_color.php';

$flash = "";
$flashType = "";
$u = auth_current_user(); $operator = is_array($u) ? ($u['display_name'] ?? 'system') : 'system';
$startTime = microtime(true);
$mode = ($_GET["mode"] ?? "now") === "planned" ? "planned" : "now";

// R101: rackbezetting uitsluitend via tray_assignments — production_batches heeft géén rack-kolommen meer (migratie 079)
// Bezetting = tray_assignments-rij met status 'occupied' (conventie uit rijen 3 en 4)
$freeLocations = $db->query("
    SELECT rl.id, rl.rack_code || ' - S' || rl.shelf_number || 'P' || rl.tray_position AS label
    FROM rack_locations rl
    WHERE rl.id NOT IN (
        SELECT ta.rack_location_id
        FROM tray_assignments ta
        WHERE ta.status = 'occupied'
    )
    ORDER BY rl.rack_code, rl.shelf_number, rl.tray_position
")->fetchAll(PDO::FETCH_ASSOC);

$seedStmt = $db->prepare("
    SELECT si.id AS inventory_id, sl.variety, sl.organic_status,
           sl.certificate_valid_until, s.name AS supplier_name,
           si.stock_grams
    FROM seed_inventory si
    JOIN seed_lots sl ON sl.id = si.seed_lot_id
    JOIN suppliers s   ON s.id = si.supplier_id
    WHERE si.stock_grams > 0
    ORDER BY sl.variety ASC
");
$seedStmt->execute();
$seedOptions = $seedStmt->fetchAll(PDO::FETCH_ASSOC);

function daysBetween(?string $a, ?string $b): ?int {
    if (!$a || !$b) return null;
    $d1 = strtotime($a); $d2 = strtotime($b);
    if ($d1 === false || $d2 === false) return null;
    return (int)round(($d2 - $d1) / 86400);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $post_mode    = ($_POST["mode"] ?? "now") === "planned" ? "planned" : "now";
    $inventory_id = (int)($_POST["inventory_id"] ?? 0);
    $rack_location_id = (int)($_POST["rack_location_id"] ?? 0);
    $tray_count   = (int)($_POST["tray_count"] ?? 0);
    $tray_type    = trim($_POST["tray_type"] ?? "1020");
    $seed_grams   = (float)($_POST["seed_grams"] ?? 0);
    $expected     = trim($_POST["expected_harvest_date"] ?? "");
    $planned_sow  = trim($_POST["planned_sow_date"] ?? "");

    $need_sow = ($post_mode === "planned") ? ($planned_sow !== "") : true;

    $errors   = [];
    $warnings = [];

    if ($inventory_id <= 0) $errors[] = __('err_choose_seed');
    if ($rack_location_id <= 0) $errors[] = __('err_choose_rack');
    if ($tray_count <= 0)   $errors[] = __('err_tray_min');
    if ($seed_grams <= 0)   $errors[] = __('err_grams_min');
    if (!$need_sow)         $errors[] = __('err_choose_sow');

    // R101: locatie moet bestaan én vrij zijn
    if ($rack_location_id > 0 && empty($errors)) {
        $locChk = $db->prepare("
            SELECT rl.id,
                   rl.rack_code || ' - S' || rl.shelf_number || 'P' || rl.tray_position AS label
            FROM rack_locations rl
            WHERE rl.id = :id
              AND rl.id NOT IN (
                  SELECT ta.rack_location_id
                  FROM tray_assignments ta
                  WHERE ta.status = 'occupied'
              )
        ");
        $locChk->execute([':id' => $rack_location_id]);
        $loc = $locChk->fetch(PDO::FETCH_ASSOC);
        if (!$loc) {
            $errors[] = __('err_choose_rack');
        }
    }

    // Verleden-datums: WAARSCHUWING, geen blokkade (backfill na stroom-/computerstoring)
    $today = date("Y-m-d");
    if ($expected !== "" && $expected < $today) {
        $warnings[] = "⚠ Oogstdatum ligt in het verleden (" . $expected . ") — controleer of dit een correctie/backfill is.";
    }
    if ($post_mode === "planned" && $planned_sow !== "" && $planned_sow < $today) {
        $warnings[] = "⚠ Zaaidatum ligt in het verleden (" . $planned_sow . ") — controleer of dit een correctie/backfill is.";
    }
    // Logische check blijft wél een blokkade
    if ($post_mode === "planned" && $planned_sow !== "" && $expected !== "" && $expected <= $planned_sow) {
        $errors[] = __('err_harvest_after_sow');
    }

    if (!empty($warnings) && empty($errors)) {
        foreach ($warnings as $w) {
            error_log("B01-WAARSCHUWING: " . $w);
        }
    }

    if (!empty($errors)) {
        $flash = implode(" ", $errors);
        $flashType = "error";
    } else {
        try {
            $db->beginTransaction();

            $gate = $db->prepare("
                SELECT sl.id AS lot_id, sl.variety, sl.organic_status,
                       sl.certificate_valid_until, s.name AS supplier_name,
                       s.is_skal_validated, si.stock_grams
                FROM seed_inventory si
                JOIN seed_lots sl ON sl.id = si.seed_lot_id
                JOIN suppliers s  ON s.id = si.supplier_id
                WHERE si.id = :id
            ");
            $gate->execute([':id' => $inventory_id]);
            $seed = $gate->fetch(PDO::FETCH_ASSOC);

            $gateResult = ['allowed'=>false, 'conventional'=>false, 'reason'=>''];
            if (!$seed) {
                $errors[] = __('err_seed_not_found');
            } else {
                $confirmed = isset($_POST["confirm_conventional"]);
                $gateResult = organicGateEvaluate($seed, $confirmed);
                if (!$gateResult["allowed"]) {
                    $errors[] = $gateResult["reason"];
                }
                if ($seed["stock_grams"] < $seed_grams) {
                    $errors[] = sprintf(__('err_no_stock'), $seed['stock_grams'], $seed_grams);
                }
            }

            if (!empty($errors)) {
                $db->rollBack();
                $flash = implode(" ", $errors);
                $flashType = "error";
            } else {
                $crop_type = $seed["variety"];
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $crop_type), 0, 3));
                if ($prefix === "") $prefix = "MG";
                $date_str = date("Ymd");
                $codeStmt = $db->prepare("SELECT COUNT(*) FROM production_batches WHERE batch_code LIKE :p");
                $codeStmt->execute([':p' => $prefix . '-' . $date_str . '-%']);
                $seq = (int)$codeStmt->fetchColumn() + 1;
                $batch_code = sprintf("%s-%s-%02d", $prefix, $date_str, $seq);

                // R13-domein: ACTIEF/AFGEROND/GEANNULEERD/QUARANTINE — gepland/actief beide ACTIEF,
                // onderscheid via started_at (NULL = nog niet gezaaid) + planned_sow_date
                $status    = "ACTIEF";
                $started   = ($post_mode === "planned") ? null : date("Y-m-d H:i:s");
                $planned   = ($post_mode === "planned") ? $planned_sow : null;
                $exp_val   = $expected !== "" ? $expected : null;
                $notes = "";
                if (!empty($gateResult["conventional"])) {
                    $notes = "⚠ CONVENTIONEEL ZAAD GEBRUIKT: " . $gateResult["reason"];
                }

                $track = (isset($_POST['track_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['track_color'])) ? $_POST['track_color'] : null;

                // INSERT ZONDER rack_id — migratie 079 heeft de kolom gedroopt
                $ins = $db->prepare("
                    INSERT INTO production_batches
                        (batch_code, status, crop_type, tray_count, tray_type,
                         expected_harvest_date, planned_sow_date, started_at, notes, track_color)
                    VALUES
                        (:code, :status, :crop, :tray_count, :tray_type,
                         :expected, :planned, :started, :notes, :track)
                ");
                $ins->execute([
                    ':track'      => $track,
                    ':code'       => $batch_code,
                    ':status'     => $status,
                    ':crop'       => $crop_type,
                    ':tray_count' => $tray_count,
                    ':tray_type'  => $tray_type,
                    ':expected'   => $exp_val,
                    ':planned'    => $planned,
                    ':started'    => $started,
                    ':notes'      => $notes !== "" ? $notes : null,
                ]);
                $batch_id = (int)$db->lastInsertId();

                // R101: rackbezetting via tray_assignments (enige bron van waarheid)
                $ta = $db->prepare("INSERT INTO tray_assignments
                    (batch_id, rack_location_id, assigned_at, status, tray_count)
                    VALUES (:b, :loc, datetime('now'), 'occupied', :tc)");
                $ta->execute([':b' => $batch_id, ':loc' => $rack_location_id, ':tc' => $tray_count]);

                $bm = $db->prepare("INSERT INTO batch_materials (batch_id, inventory_id, quantity_used) VALUES (:b, :i, :q)");
                $bm->execute([':b' => $batch_id, ':i' => $inventory_id, ':q' => $seed_grams]);

                if ($post_mode === "now") {
                    $dec = $db->prepare("UPDATE seed_inventory SET stock_grams = stock_grams - :q WHERE id = :id");
                    $dec->execute([':q' => $seed_grams, ':id' => $inventory_id]);
                }

                $regTime = round(microtime(true) - $startTime, 2);

                $dSowToHarvest = ($exp_val && ($started || $planned))
                    ? daysBetween($started ? substr($started,0,10) : $planned, $exp_val) : null;
                $dNowToHarvest = $exp_val ? daysBetween(date("Y-m-d"), $exp_val) : null;
                $dNowToSow     = $planned ? daysBetween(date("Y-m-d"), $planned) : null;

                $locLabel = $loc['label'] ?? ('locatie #' . $rack_location_id);
                $desc = "Batch {$batch_code} (" . ($post_mode === "planned" ? "gepland" : "gestart") . "): {$crop_type}, locatie {$locLabel}, {$seed_grams}g zaad uit lot '{$seed['variety']}' ({$seed['supplier_name']}).";
                if (!empty($gateResult["conventional"])) $desc .= " CONVENTIONEEL ZAAD: {$gateResult['reason']}";
                if ($dNowToHarvest !== null) $desc .= " Over {$dNowToHarvest} dagen oogst.";
                if ($dNowToSow !== null)     $desc .= " Gepland zaaien over {$dNowToSow} dagen.";
                foreach ($warnings as $w) $desc .= " " . $w;
                $desc .= " Registratietijd {$regTime}s.";

                auditLog(
                    $db, 'B01_BATCH_CREATED', 'production_batches', $batch_id, 'CREATE',
                    $desc,
                    null,
                    [
                        'batch_code' => $batch_code, 'rack_location_id' => $rack_location_id, 'seed_grams' => $seed_grams,
                        'organic_status' => $seed['organic_status'], 'conventional' => !empty($gateResult["conventional"]),
                        'mode' => $post_mode, 'planned_sow_date' => $planned, 'expected_harvest_date' => $exp_val,
                        'days_now_to_harvest' => $dNowToHarvest, 'days_now_to_sow' => $dNowToSow,
                        'days_sow_to_harvest' => $dSowToHarvest, 'registration_time_seconds' => $regTime, 'operator' => $operator,
                        'warnings' => $warnings,
                    ],
                    'seed_lot', (int)$seed["lot_id"]
                );

                $db->commit();
                $word = ($post_mode === "planned") ? __('word_planned') : __('word_started');
                $flash = sprintf(__('msg_batch_started'), $batch_code, $word, $locLabel, $regTime) .
                         (!empty($gateResult["conventional"]) ? __('msg_conventional') : "") .
                         (!empty($warnings) ? " " . implode(" ", $warnings) : "");
                $flashType = "ok";
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $flash = $e->getMessage();
            $flashType = "error";
        }
    }
}

// Sticky form: ingevulde waarden behouden bij validatiefout
$old = [
    'inventory_id'          => (int)($_POST['inventory_id'] ?? 0),
    'rack_location_id'      => (int)($_POST['rack_location_id'] ?? 0),
    'tray_count'            => (int)($_POST['tray_count'] ?? 1),
    'seed_grams'            => $_POST['seed_grams'] ?? '',
    'planned_sow_date'      => $_POST['planned_sow_date'] ?? '',
    'expected_harvest_date' => $_POST['expected_harvest_date'] ?? '',
    'track_color'           => $_POST['track_color'] ?? '',
];

?>

<div style="max-width:640px;margin:20px auto;font-family:sans-serif;">
    <h2><?= htmlspecialchars(__('b01_title')) ?></h2>

    <div style="display:flex;gap:8px;margin-bottom:18px;">
        <a href="?mode=now" style="flex:1;text-align:center;padding:12px;border-radius:8px;text-decoration:none;font-weight:bold;<?= $mode==='now' ? 'background:#2e7d32;color:#fff;' : 'background:#eee;color:#333;' ?>"><?= htmlspecialchars(__('b01_tab_now')) ?></a>
        <a href="?mode=planned" style="flex:1;text-align:center;padding:12px;border-radius:8px;text-decoration:none;font-weight:bold;<?= $mode==='planned' ? 'background:#1565c0;color:#fff;' : 'background:#eee;color:#333;' ?>"><?= htmlspecialchars(__('b01_tab_planned')) ?></a>
    </div>

    <?php if ($flash): ?>
        <div style="padding:15px;border-radius:8px;margin-bottom:20px;<?= $flashType === 'ok' ? 'background:#e8f5e9;color:#2e7d32;' : 'background:#ffebee;color:#c62828;' ?>">
            <?= htmlspecialchars($flash) ?>
        </div>
    <?php endif; ?>

    <form method="POST" style="background:#fff;padding:25px;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
        <input type="hidden" name="mode" value="<?= $mode ?>">

        <div style="margin-bottom:16px;">
            <label style="display:block;font-weight:bold;margin-bottom:6px;"><?= htmlspecialchars(__('b01_seed_label')) ?></label>
            <select name="inventory_id" required style="width:100%;padding:12px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
                <option value=""><?= htmlspecialchars(__('b01_seed_placeholder')) ?></option>
                <?php foreach ($seedOptions as $s): ?>
                    <option value="<?= (int)$s['inventory_id'] ?>" <?= $old['inventory_id'] === (int)$s['inventory_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['variety']) ?> - <?= htmlspecialchars($s['supplier_name']) ?>
                        (<?= htmlspecialchars($s['organic_status']) ?>, <?= (float)$s['stock_grams'] ?>g)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display:flex;gap:12px;margin-bottom:16px;">
            <div style="flex:1;">
                <div style="margin-bottom:14px;">
                <label style="display:block;font-weight:bold;margin-bottom:6px;">Volgkleur (optioneel)</label>
                <select name="track_color" style="width:100%;padding:10px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
                    <option value="">Geen kleur</option>
                    <option value="#7c3aed" <?= $old['track_color'] === '#7c3aed' ? 'selected' : '' ?>>🟪 Paars</option>
                    <option value="#2563eb" <?= $old['track_color'] === '#2563eb' ? 'selected' : '' ?>>🟦 Blauw</option>
                    <option value="#16a34a" <?= $old['track_color'] === '#16a34a' ? 'selected' : '' ?>>🟩 Groen</option>
                    <option value="#ea580c" <?= $old['track_color'] === '#ea580c' ? 'selected' : '' ?>>🟧 Oranje</option>
                    <option value="#dc2626" <?= $old['track_color'] === '#dc2626' ? 'selected' : '' ?>>🟥 Rood</option>
                    <option value="#db2777" <?= $old['track_color'] === '#db2777' ? 'selected' : '' ?>>🟪 Roze</option>
                    <option value="#0891b2" <?= $old['track_color'] === '#0891b2' ? 'selected' : '' ?>>🟦 Cyaan</option>
                    <option value="#ca8a04" <?= $old['track_color'] === '#ca8a04' ? 'selected' : '' ?>>🟨 Amber</option>
                </select>
                <span style="font-size:12px;color:#888;">kleur die bij deze batch blijft</span>
            </div>
            <div>
            <label style="display:block;font-weight:bold;margin-bottom:6px;"><?= htmlspecialchars(__('b01_rack')) ?></label>
                <select name="rack_location_id" required style="width:100%;padding:12px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
                    <option value=""><?= htmlspecialchars(__('b01_rack_placeholder')) ?></option>
                    <?php foreach ($freeLocations as $fl): ?>
                        <option value="<?= (int)$fl['id'] ?>" <?= $old['rack_location_id'] === (int)$fl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($fl['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1;">
                <label style="display:block;font-weight:bold;margin-bottom:6px;"><?= htmlspecialchars(__('b01_tray_count')) ?></label>
                <input type="number" name="tray_count" value="<?= $old['tray_count'] ?: 1 ?>" min="1" required style="width:100%;padding:12px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
            </div>
        </div>

        <div style="margin-bottom:16px;">
            <label style="display:block;font-weight:bold;margin-bottom:6px;"><?= htmlspecialchars(__('b01_seed_grams')) ?></label>
            <input type="number" name="seed_grams" step="0.01" min="0.01" required value="<?= htmlspecialchars((string)$old['seed_grams']) ?>" style="width:100%;padding:12px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
        </div>

        <?php if ($mode === 'planned'): ?>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-weight:bold;margin-bottom:6px;"><?= htmlspecialchars(__('b01_planned_sow')) ?></label>
            <input type="date" name="planned_sow_date" id="plannedSow" required value="<?= htmlspecialchars($old['planned_sow_date']) ?>" style="width:100%;padding:12px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
        </div>
        <?php endif; ?>

        <div style="margin-bottom:20px;">
            <label style="display:block;font-weight:bold;margin-bottom:6px;"><?= htmlspecialchars(__('b01_expected_harvest')) ?> <span style="font-weight:normal;color:#888;"><?= htmlspecialchars(__('b01_harvest_hint')) ?></span></label>
            <input type="date" name="expected_harvest_date" id="harvestDate" value="<?= htmlspecialchars($old['expected_harvest_date']) ?>" style="width:100%;padding:12px;font-size:16px;border:1px solid #ddd;border-radius:6px;">
        </div>

        <div style="margin-bottom:16px;">
            <label style="display:flex;align-items:flex-start;gap:8px;font-weight:normal;">
                <input type="checkbox" name="confirm_conventional" value="1" style="margin-top:4px;width:auto;">
                <span><?= htmlspecialchars(__('b01_confirm_conventional')) ?></span>
            </label>
        </div>

        <div id="dayInfo" style="padding:12px;background:#f0f4f8;border-radius:8px;margin-bottom:16px;font-weight:bold;color:#2c3e50;display:none;"></div>

        <button type="submit" style="width:100%;padding:16px;font-size:18px;font-weight:bold;color:#fff;background:<?= $mode==='planned' ? '#1565c0' : '#2e7d32' ?>;border:none;border-radius:8px;cursor:pointer;">
            <?= htmlspecialchars($mode==='planned' ? __('b01_btn_planned') : __('b01_btn_now')) ?>
        </button>
    </form>
</div>

<script>
(function(){
    var mode = "<?= $mode ?>";
    var harvest = document.getElementById("harvestDate");
    var sow = document.getElementById("plannedSow");
    var info = document.getElementById("dayInfo");
    var L = {
        hint: <?= json_encode(__('b01_day_hint')) ?>,
        toSow: <?= json_encode(__('b01_days_to_sow')) ?>,
        sowHarvest: <?= json_encode(__('b01_days_sow_to_harvest')) ?>,
        toHarvest: <?= json_encode(__('b01_days_to_harvest')) ?>
    };
    function fmt(tpl, n){ return tpl.replace(/%d/, n); }
    function todayStr(){ var d=new Date(); return d.getFullYear()+"-"+String(d.getMonth()+1).padStart(2,"0")+"-"+String(d.getDate()).padStart(2,"0"); }
    function days(a,b){ if(!a||!b) return null; var d1=new Date(a+"T00:00:00"), d2=new Date(b+"T00:00:00"); if(isNaN(d1)||isNaN(d2)) return null; return Math.round((d2-d1)/86400000); }
    function render(){
        var today=todayStr(); var parts=[];
        if(mode==="planned" && sow && sow.value){
            var ns=days(today, sow.value);
            if(ns!==null && ns>=0) parts.push(fmt(L.toSow, ns));
        }
        if(harvest && harvest.value){
            var anchor = (mode==="planned" && sow && sow.value) ? sow.value : today;
            var nh=days(anchor, harvest.value);
            if(nh!==null) parts.push(fmt(L.sowHarvest, nh));
            var nnow=days(today, harvest.value);
            if(nnow!==null && nnow>=0) parts.push(fmt(L.toHarvest, nnow));
        }
        if(parts.length){ info.style.display="block"; info.textContent=parts.join("   |   "); }
        else if(harvest && !harvest.value){ info.style.display="block"; info.textContent=L.hint; }
        else { info.style.display="none"; }
    }
    if(harvest) harvest.addEventListener("change", render);
    if(sow) sow.addEventListener("change", render);
    render();
})();
</script>

<div class="next-step-bar">
    <div><a href="index.php">Dashboard</a></div>
    <div><a href="b02_germination.php">Volgende: B02</a></div>
</div>

<?php require_once __DIR__ . '/app/includes/layout_end.php'; ?>
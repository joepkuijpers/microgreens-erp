<?php
require_once __DIR__ . '/app/includes/header.php';
$pageTitle = __('module_b34');

// Losse schermen buiten het menu (LE VEND) + interne modules (HOUDEN, niet in menu).
// id => [bestand, taalsleutel-omschrijving]
$los = [
    'trace'           => ['trace.php',                   'b34_d_trace'],
    'dashboard_full'  => ['dashboard_full.php',          'b34_d_dashboard_full'],
    'b04_gn_config'   => ['b04_gn_config.php',           'b34_d_gn_config'],
    'b04_tray_mgmt'   => ['b04_tray_management.php',     'b34_d_tray_mgmt'],
    'b07_tray_assign' => ['b07_tray_assignment.php',     'b34_d_tray_assign'],
    'b09_customers'   => ['b09_customers.php',           'b34_d_customers'],
    'b09_cust_order'  => ['b09_customer_order.php',      'b34_d_cust_order'],
    'b10_iot_climate' => ['b10_iot_climate.php',         'b34_d_iot_climate'],
    'b12_clean_san'   => ['b12_cleaning_sanitation.php', 'b34_d_clean_san'],
    'b13_utility'     => ['b13_utility.php',             'b34_d_utility'],
    'b13_smart_util'  => ['b13_smart_utility.php',       'b34_d_smart_util'],
    'b32_seedlots'    => ['b32_seedlots.php',            'b34_d_seedlots'],
    'b30_admin_time'  => ['b30_admin_time.php',          'b34_d_admin_time'],
];

$inMenu = array_column($modules, 'file');
$base = __DIR__;
?>
<div style="max-width:1100px; margin:0 auto;">

    <p style="color:#7f8c8d; margin-top:0;"><?php echo __('b34_intro'); ?></p>

    <!-- 1 · MENU-MODULES, gegroepeerd -->
    <h2 style="margin-top:24px;"><?php echo __('b34_in_menu'); ?></h2>

    <?php
        $byGroup = [];
        foreach ($modules as $m) {
            $g = $group_map[$m['file']] ?? 'other';
            $byGroup[$g][] = $m;
        }
    ?>

    <!-- Home apart (zoals de sidebar: geen icoon, geen groepsnaam) -->
    <?php if (!empty($byGroup['home'])): ?>
    <div style="margin-bottom:16px;">
        <h3 style="margin:0 0 8px 0; color:#2c3e50;">🏠 <?php echo __('grp_home'); ?></h3>
        <ul style="list-style:none; padding:0; margin:0;">
        <?php foreach ($byGroup['home'] as $m): ?>
            <li style="padding:4px 0;">
                <a href="<?php echo htmlspecialchars($m['file']); ?>" style="color:#2980b9; text-decoration:none;">
                    <strong><?php echo htmlspecialchars($m['id']); ?></strong> · <?php echo __($m['key']); ?>
                </a>
            </li>
        <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- De 7 echte groepen met icoon -->
    <div style="display:flex; flex-wrap:wrap; gap:24px;">
    <?php foreach ($group_meta as $gid => $meta):
        if (empty($byGroup[$gid])) continue; ?>
        <div style="flex:1; min-width:220px;">
            <h3 style="margin:0 0 8px 0; color:#2c3e50;"><?php echo $meta[0]; ?> <?php echo __($meta[1]); ?></h3>
            <ul style="list-style:none; padding:0; margin:0;">
            <?php foreach ($byGroup[$gid] as $m): ?>
                <li style="padding:4px 0;">
                    <a href="<?php echo htmlspecialchars($m['file']); ?>" style="color:#2980b9; text-decoration:none;">
                        <strong><?php echo htmlspecialchars($m['id']); ?></strong> · <?php echo __($m['key']); ?>
                    </a>
                </li>
            <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
    </div>

    <!-- 2 · NIET IN MENU -->
    <h2 style="margin-top:32px;"><?php echo __('b34_not_in_menu'); ?></h2>
    <table style="width:100%; border-collapse:collapse;">
        <thead><tr style="background:#f4f4f9; text-align:left;">
            <th style="padding:10px; border-bottom:2px solid #ddd;"><?php echo __('b34_col_module'); ?></th>
            <th style="padding:10px; border-bottom:2px solid #ddd;"><?php echo __('b34_col_desc'); ?></th>
            <th style="padding:10px; border-bottom:2px solid #ddd;"><?php echo __('b34_col_file'); ?></th>
            <th style="padding:10px; border-bottom:2px solid #ddd;"><?php echo __('b34_col_status'); ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($los as $label => $row):
            list($file, $descKey) = $row;
            $exists = file_exists($base . '\\' . $file);
            $inMenuFlag = in_array($file, $inMenu, true);
        ?>
            <tr>
                <td style="padding:10px; border-bottom:1px solid #eee;"><strong><?php echo htmlspecialchars($label); ?></strong></td>
                <td style="padding:10px; border-bottom:1px solid #eee;"><?php echo __($descKey); ?></td>
                <td style="padding:10px; border-bottom:1px solid #eee;">
                    <?php if ($exists): ?>
                        <a href="<?php echo htmlspecialchars($file); ?>" style="color:#2980b9; text-decoration:none;"><?php echo htmlspecialchars($file); ?></a>
                    <?php else: ?>
                        <span style="color:#b42318;"><?php echo htmlspecialchars($file); ?></span>
                    <?php endif; ?>
                </td>
                <td style="padding:10px; border-bottom:1px solid #eee;">
                    <?php if (!$exists): ?>
                        <span style="background:#fdecec; color:#b42318; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:bold;"><?php echo __('b34_st_missing'); ?></span>
                    <?php elseif ($inMenuFlag): ?>
                        <span style="background:#e7f6ec; color:#1a7f37; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:bold;"><?php echo __('b34_st_in_menu'); ?></span>
                    <?php else: ?>
                        <span style="background:#fff4e5; color:#b45309; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:bold;"><?php echo __('b34_st_url'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

</div>

<div class="next-step-bar">
    <div><a href="dashboard.php" style="color:#666; text-decoration:none;">&larr; <?php echo __('dashboard_home'); ?></a></div>
</div>
<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
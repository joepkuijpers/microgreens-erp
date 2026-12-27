<?php
require_once __DIR__ . '/app/includes/header.php';
require_once __DIR__ . '/app/includes/audit.php';
require_once __DIR__ . '/app/includes/auth.php';
$u = auth_current_user();
$operator = is_array($u) ? ($u['display_name'] ?? 'system') : 'system';
$flash = '';
$flashClass = 'flash-info';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $capacity = (int)($_POST['capacity_trays'] ?? 0);
        $location = trim($_POST['location'] ?? '');
        if ($name === '') { $errors[] = __('rack_err_name'); }
        if ($capacity <= 0) { $errors[] = __('rack_err_capacity'); }
        if (empty($errors)) {
            $exists = $db->prepare("SELECT 1 FROM racks WHERE name = :n");
            $exists->execute([':n' => $name]);
            if ($exists->fetchColumn()) {
                $errors[] = __('rack_err_duplicate');
            } else {
                $ins = $db->prepare("INSERT INTO racks (name, capacity_trays, location) VALUES (:n, :c, :l)");
                $ins->bindValue(':n', $name, PDO::PARAM_STR);
                $ins->bindValue(':c', $capacity, PDO::PARAM_INT);
                $ins->bindValue(':l', $location !== '' ? $location : null, $location !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $ins->execute();
                $nid = (int)$db->lastInsertId();
                auditLog($db, 'B33_RACK_CREATE', 'rack', $nid, 'CREATE', 'Rack toegevoegd', null, ['name' => $name, 'capacity_trays' => $capacity, 'location' => $location, 'operator' => $operator]);
                $flash = __('rack_created');
                $flashClass = 'flash-success';
            }
        }
        if (!empty($errors)) { $flash = implode(' · ', $errors); $flashClass = 'flash-error'; }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $capacity = (int)($_POST['capacity_trays'] ?? 0);
        $location = trim($_POST['location'] ?? '');
        if ($name === '') { $errors[] = __('rack_err_name'); }
        if ($capacity <= 0) { $errors[] = __('rack_err_capacity'); }
        if (empty($errors)) {
            $upd = $db->prepare("UPDATE racks SET name = :n, capacity_trays = :c, location = :l WHERE id = :id");
            $upd->execute([':n' => $name, ':c' => $capacity, ':l' => $location !== '' ? $location : null, ':id' => $id]);
            auditLog($db, 'B33_RACK_UPDATE', 'rack', $id, 'UPDATE', 'Rack gewijzigd', null, ['name' => $name, 'capacity_trays' => $capacity, 'operator' => $operator]);
            $flash = __('rack_updated');
            $flashClass = 'flash-success';
        }
        if (!empty($errors)) { $flash = implode(' · ', $errors); $flashClass = 'flash-error'; }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $row = $db->prepare("SELECT name FROM racks WHERE id = :id");
        $row->execute([':id' => $id]);
        $rname = $row->fetchColumn();
        if ($rname === false) {
            $flash = __('rack_err_missing'); $flashClass = 'flash-error';
        } else {
           $used = $db->prepare("SELECT COUNT(*) FROM tray_assignments ta
    JOIN rack_locations rl ON rl.id = ta.rack_location_id
    WHERE rl.rack_code = :n AND ta.status = 'occupied'");
            $used->execute([':n' => $rname]);
            if ((int)$used->fetchColumn() > 0) {
                $flash = __('rack_err_in_use'); $flashClass = 'flash-error';
            } else {
                $del = $db->prepare("DELETE FROM racks WHERE id = :id");
                $del->execute([':id' => $id]);
                auditLog($db, 'B33_RACK_DELETE', 'rack', $id, 'DELETE', 'Rack verwijderd', null, ['name' => $rname, 'operator' => $operator]);
                $flash = __('rack_deleted'); $flashClass = 'flash-success';
            }
        }
    }
}

$racks = $db->query("SELECT r.id, r.name, r.capacity_trays, r.location,
    (SELECT COUNT(*) FROM tray_assignments ta
 JOIN rack_locations rl ON rl.id = ta.rack_location_id
 WHERE rl.rack_code = r.name AND ta.status = 'occupied') AS used_batches
    FROM racks r ORDER BY r.name")->fetchAll(PDO::FETCH_ASSOC);
?>
<div style="padding:24px">
    <div style="background:linear-gradient(135deg,#0f766e,#7c3aed);color:#fff;border-radius:18px;padding:24px;margin-bottom:20px">
        <h1 style="margin:0"><?php echo htmlspecialchars(__('rack_title')); ?></h1>
        <p style="margin:6px 0 0;opacity:.9"><?php echo htmlspecialchars(__('rack_subtitle')); ?></p>
    </div>
    <?php if ($flash !== ''): ?>
        <div class="<?php echo $flashClass; ?>"><?php echo htmlspecialchars($flash); ?></div>
    <?php endif; ?>
    <form method="post" style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:16px;margin-bottom:20px;display:flex;gap:10px;flex-wrap:wrap;align-items:end">
        <input type="hidden" name="action" value="create">
        <div style="flex:2;min-width:160px"><label><?php echo htmlspecialchars(__('rack_name')); ?></label><input name="name" placeholder="RACK-C" style="width:100%;padding:9px;border-radius:10px;border:1px solid #d1d5db"></div>
        <div style="flex:1;min-width:120px"><label><?php echo htmlspecialchars(__('rack_capacity')); ?></label><input type="number" min="1" name="capacity_trays" value="20" style="width:100%;padding:9px;border-radius:10px;border:1px solid #d1d5db"></div>
        <div style="flex:2;min-width:160px"><label><?php echo htmlspecialchars(__('rack_location')); ?></label><input name="location" style="width:100%;padding:9px;border-radius:10px;border:1px solid #d1d5db"></div>
        <button type="submit" style="background:#16a34a;color:#fff;border:none;border-radius:10px;padding:10px 16px;font-weight:800;cursor:pointer"><?php echo htmlspecialchars(__('rack_add')); ?></button>
    </form>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:8px 16px">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr style="text-align:left;color:#6b7280"><th style="padding:10px"><?php echo htmlspecialchars(__('rack_name')); ?></th><th style="padding:10px"><?php echo htmlspecialchars(__('rack_capacity')); ?></th><th style="padding:10px"><?php echo htmlspecialchars(__('rack_location')); ?></th><th style="padding:10px"><?php echo htmlspecialchars(__('rack_used')); ?></th><th style="padding:10px"><?php echo htmlspecialchars(__('rack_actions')); ?></th></tr></thead>
            <tbody>
            <?php if (empty($racks)): ?>
                <tr><td colspan="5" style="padding:16px;color:#6b7280"><?php echo htmlspecialchars(__('rack_no_rows')); ?></td></tr>
            <?php else: foreach ($racks as $r): ?>
                <tr style="border-top:1px solid #e5e7eb">
                    <td style="padding:10px;font-weight:700"><?php echo htmlspecialchars($r['name']); ?></td>
                    <td style="padding:10px"><?php echo (int)$r['capacity_trays']; ?></td>
                    <td style="padding:10px;color:#6b7280"><?php echo htmlspecialchars($r['location'] ?? '—'); ?></td>
                    <td style="padding:10px;color:#6b7280"><?php echo (int)$r['used_batches']; ?></td>
                    <td style="padding:10px">
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><input type="hidden" name="name" value="<?php echo htmlspecialchars($r['name']); ?>"><input type="hidden" name="capacity_trays" value="<?php echo (int)$r['capacity_trays']; ?>"><input type="hidden" name="location" value="<?php echo htmlspecialchars($r['location'] ?? ''); ?>"><button type="submit" style="background:#2563eb;color:#fff;border:none;border-radius:8px;padding:6px 12px;cursor:pointer"><?php echo htmlspecialchars(__('rack_recount')); ?></button></form>
                        <form method="post" style="display:inline" onsubmit="return confirm('<?php echo htmlspecialchars(__('rack_confirm_delete')); ?>')"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><button type="submit" style="background:#e74c3c;color:#fff;border:none;border-radius:8px;padding:6px 12px;cursor:pointer"><?php echo htmlspecialchars(__('rack_delete')); ?></button></form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
<?php
// b35_recall.php — R30 Recall-mechanisme (admin-only)
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
auth_require_role('B35', 'write');   // ALLEREERST, vóór header

require_once __DIR__ . '/app/includes/header.php';
$db = db();

$error = null;
$trace = null;
$traceEvent = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!auth_verify_csrf($_POST['csrf'] ?? null)) {
        $error = 'Ongeldig CSRF-token.';
    } elseif ($_POST['action'] === 'create') {
        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') {
            $error = 'Reden is verplicht.';
        } else {
            $user = auth_current_user();
            $code = 'RCL-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $db->prepare("INSERT INTO recall_events (event_code, reason, initiated_by)
                                  VALUES (:code, :reason, :uid)");
            $stmt->execute([':code' => $code, ':reason' => $reason, ':uid' => $user['id']]);
            $eventId = (int)$db->lastInsertId();
            if ($eventId > 0) {
                $batches = $db->query("SELECT DISTINCT batch_id FROM batch_materials")->fetchAll(PDO::FETCH_COLUMN);
                $ins = $db->prepare("INSERT INTO recall_trace (recall_event_id, production_batch_id, direction)
                                     VALUES (:e, :b, 'BACKWARD')");
                foreach ($batches as $b) { $ins->execute([':e' => $eventId, ':b' => $b]); }
                $traceEvent = $eventId;
            }
        }
    } elseif ($_POST['action'] === 'view') {
        $traceEvent = (int)($_POST['event_id'] ?? 0);
    }
}

$events = $db->query("SELECT id, event_code, initiated_at, reason, status
                      FROM recall_events ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

if ($traceEvent) {
    $traceEvent = (int)$traceEvent;
    $trace = $db->prepare("
        SELECT sl.id AS lot_id, sl.variety, sl.organic_status,
               pb.batch_code, pb.started_at AS production_date
        FROM recall_trace rt
        JOIN production_batches pb ON pb.id = rt.production_batch_id
        JOIN batch_materials bm    ON bm.batch_id = pb.id
        JOIN seed_inventory si     ON si.id = bm.inventory_id
        JOIN seed_lots sl          ON sl.id = si.seed_lot_id
        WHERE rt.recall_event_id = :e AND rt.direction = 'BACKWARD'
        ORDER BY pb.batch_code");
    $trace->execute([':e' => $traceEvent]);
    $trace = $trace->fetchAll(PDO::FETCH_ASSOC);
}
?>
<h1>Recall — traceerbaarheid</h1>

<?php if ($error): ?><p style="color:#c00"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<h2>Nieuw recall-event</h2>
<form method="post">
  <input type="hidden" name="csrf" value="<?= htmlspecialchars(auth_csrf_token()) ?>">
  <input type="hidden" name="action" value="create">
  <label>Reden <input type="text" name="reason" required size="40"></label>
  <button type="submit">Aanmaken + traceer achterwaarts</button>
</form>

<h2>Events</h2>
<table border="1" cellpadding="6">
  <tr><th>#</th><th>Code</th><th>Initiatie</th><th>Reden</th><th>Status</th><th></th></tr>
  <?php foreach ($events as $e): ?>
  <tr>
    <td><?= $e['id'] ?></td>
    <td><?= htmlspecialchars($e['event_code']) ?></td>
    <td><?= htmlspecialchars($e['initiated_at']) ?></td>
    <td><?= htmlspecialchars($e['reason']) ?></td>
    <td><?= htmlspecialchars($e['status']) ?></td>
    <td>
      <form method="post" style="display:inline">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="view">
        <input type="hidden" name="event_id" value="<?= $e['id'] ?>">
        <button type="submit">Traceer</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>

<?php if ($traceEvent): ?>
<h2>Tracering — event #<?= (int)$traceEvent ?> (achterwaarts)</h2>
<?php if (!$trace): ?>
  <p>Geen gekoppelde batches gevonden.</p>
<?php else: ?>
  <table border="1" cellpadding="6">
    <tr><th>Batch</th><th>Productie</th><th>Zaadlot</th><th>Variëteit</th><th>Organic</th></tr>
    <?php foreach ($trace as $t): ?>
    <tr>
      <td><?= htmlspecialchars($t['batch_code']) ?></td>
      <td><?= htmlspecialchars($t['production_date'] ?? '—') ?></td>
      <td><?= $t['lot_id'] ?></td>
      <td><?= htmlspecialchars($t['variety']) ?></td>
      <td><?= htmlspecialchars($t['organic_status']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/app/includes/footer.php'; ?>
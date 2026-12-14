<?php
// tools/hygiene_organic.php — eerst preview, dan pas $argv[1] = 'run'
require __DIR__ . '/../config.php';
$db = db();

echo "== niet-conforme organic_status ==\n";
$stmt = $db->query("SELECT id, variety, organic_status FROM seed_lots
                    WHERE organic_status NOT IN ('CERTIFIED','NOT_AVAILABLE','CONVENTIONAL')
                       OR organic_status IS NULL");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) { echo "geen — niets te doen\n"; exit; }
foreach ($rows as $r) { printf("id=%d  variety=%s  status=%s\n", $r['id'], $r['variety'], $r['organic_status']); }

if (($argv[1] ?? '') !== 'run') { echo "\npreview-only. Loop met: php tools/hygiene_organic.php run\n"; exit; }

$db->beginTransaction();
foreach ($rows as $r) {
    $db->prepare('UPDATE seed_lots SET organic_status = ? WHERE id = ?')
       ->execute(['CONVENTIONAL', $r['id']]);
}
$db->commit();

echo "\n== verificatie ==\n";
foreach ($db->query("SELECT organic_status, COUNT(*) n FROM seed_lots
                     GROUP BY organic_status ORDER BY organic_status") as $r) {
    printf("%-15s %d\n", $r['organic_status'], $r['n']);
}
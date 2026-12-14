<?php
require_once __DIR__ . '/../app/includes/config.php';
require_once __DIR__ . '/../config/database_path.php';
$db = new PDO('sqlite:' . ERP_DB);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "DB: " . ERP_DB . "\n";
if (!str_ends_with(ERP_DB, 'Live.sqlite')) { echo "STOP: niet de Live-DB\n"; exit; }

$nuw = date('Y-m-d H:i:s');
$accounts = [
    ['operator', 'Medewerker', 'operator', 'test1234'],
    ['viewer',   'Kijker',     'viewer',   'test1234'],
];
foreach ($accounts as [$user, $display, $role, $pw]) {
    $bestaat = $db->query("SELECT COUNT(*) c FROM erp_users WHERE username = " . $db->quote($user))
                  ->fetch(PDO::FETCH_ASSOC)['c'];
    if ($bestaat) { echo "overgeslagen (bestaat al): $user\n"; continue; }
    $hash = password_hash($pw, PASSWORD_DEFAULT);
    $db->prepare("INSERT INTO erp_users
        (username, display_name, password_hash, role, is_active, failed_login_attempts,
         password_changed_at, created_at, updated_at)
        VALUES (?, ?, ?, ?, 1, 0, ?, ?, ?)")
       ->execute([$user, $display, $hash, $role, $nuw, $nuw, $nuw]);
    echo "aangemaakt: $user ($role)\n";
}

echo "\n== verificatie ==\n";
foreach ($db->query("SELECT username, role, is_active FROM erp_users ORDER BY id") as $r) {
    printf("  %-12s %-10s active=%s\n", $r['username'], $r['role'], $r['is_active']);
}
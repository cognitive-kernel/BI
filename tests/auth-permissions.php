<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$password = 'Correct-Horse-Battery-123';
$insert = $pdo->prepare(
    'INSERT INTO users(username,password_hash,full_name,is_admin,is_active) VALUES(?,?,?,?,?)'
);
$insert->execute(['report-viewer', password_hash($password, PASSWORD_DEFAULT), 'Report Viewer', 0, 1]);
$userId = (int) $pdo->lastInsertId();

$permission = $pdo->prepare(
    'INSERT INTO user_page_permissions(user_id,page_key,can_view,can_manage) VALUES(?,?,?,?)'
);
$permission->execute([$userId, 'store_report', 1, 0]);
$permission->execute([$userId, 'store_settings', 1, 0]);
$permission->execute([$userId, 'project_report', 0, 0]);

$_SESSION = [];
if (!login_user('report-viewer', $password)) {
    fwrite(STDERR, "Login failed for valid credentials.\n");
    exit(1);
}

$user = current_user();
if (!$user || $user['is_admin'] !== false) {
    fwrite(STDERR, "Regular user role was not loaded correctly.\n");
    exit(1);
}
if (!can('store_report') || !can('store_settings')) {
    fwrite(STDERR, "Granted view permission was not honored.\n");
    exit(1);
}
if (can('store_report', true) || can('store_settings', true)) {
    fwrite(STDERR, "View-only account incorrectly received manage permission.\n");
    exit(1);
}
if (can('project_report')) {
    fwrite(STDERR, "Unassigned page permission was incorrectly granted.\n");
    exit(1);
}

$pdo->prepare('UPDATE users SET is_active=0 WHERE id=?')->execute([$userId]);
$_SESSION = [];
if (login_user('report-viewer', $password)) {
    fwrite(STDERR, "Inactive account was allowed to log in.\n");
    exit(1);
}

echo "Authentication and page permission tests passed.\n";

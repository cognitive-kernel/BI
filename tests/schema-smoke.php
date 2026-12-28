<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$expectedTables = ['users', 'pages', 'user_page_permissions', 'report_config', 'report_staff', 'report_targets'];
$actualTables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($expectedTables as $table) {
    if (!in_array($table, $actualTables, true)) {
        fwrite(STDERR, "Missing SQLite table: {$table}\n");
        exit(1);
    }
}

$pageCount = (int) $pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn();
if ($pageCount !== 6) {
    fwrite(STDERR, "Expected 6 seeded pages; found {$pageCount}\n");
    exit(1);
}

$userColumns = $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_COLUMN, 1);
foreach (['is_admin', 'is_active', 'password_hash'] as $column) {
    if (!in_array($column, $userColumns, true)) {
        fwrite(STDERR, "Missing users column: {$column}\n");
        exit(1);
    }
}

$pdo->exec("INSERT INTO users(username,password_hash,full_name) VALUES('test-user','hash','Test User')");
$userId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO user_page_permissions(user_id,page_key,can_view,can_manage) VALUES(?,?,1,0)')
    ->execute([$userId, 'store_report']);
$permission = $pdo->prepare('SELECT can_view,can_manage FROM user_page_permissions WHERE user_id=? AND page_key=?');
$permission->execute([$userId, 'store_report']);
if ($permission->fetch(PDO::FETCH_ASSOC) !== ['can_view' => 1, 'can_manage' => 0]) {
    fwrite(STDERR, "User page permission persistence failed.\n");
    exit(1);
}

$pdo->exec("INSERT INTO report_config(report_key,defaults_seeded) VALUES('store',1),('project',1)");
$pdo->exec("INSERT INTO report_staff(report_key,seller_id,seller_name) VALUES('store',100,'Seller Store'),('project',200,'Seller Project')");
$pdo->exec("INSERT INTO report_targets(report_key,seller_id,year,month,target_amount) VALUES('store',100,1405,'09',250000),('project',200,1405,'09',500000)");
$storeStaff = (int) $pdo->query("SELECT COUNT(*) FROM report_staff WHERE report_key='store'")->fetchColumn();
$projectStaff = (int) $pdo->query("SELECT COUNT(*) FROM report_staff WHERE report_key='project'")->fetchColumn();
$storeTarget = (float) $pdo->query("SELECT target_amount FROM report_targets WHERE report_key='store'")->fetchColumn();
$projectTarget = (float) $pdo->query("SELECT target_amount FROM report_targets WHERE report_key='project'")->fetchColumn();
if ($storeStaff !== 1 || $projectStaff !== 1 || $storeTarget !== 250000.0 || $projectTarget !== 500000.0) {
    fwrite(STDERR, "Independent report settings test failed.\n");
    exit(1);
}

echo "SQLite schema and report isolation tests passed.\n";

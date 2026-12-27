<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$expected = ['users', 'pages', 'user_page_permissions', 'report_config', 'report_staff', 'report_targets'];
$actual = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($expected as $table) {
    if (!in_array($table, $actual, true)) {
        fwrite(STDERR, "Missing SQLite table: {$table}\n");
        exit(1);
    }
}
$pageCount = (int) $pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn();
if ($pageCount !== 5) {
    fwrite(STDERR, "Expected 5 seeded pages; found {$pageCount}\n");
    exit(1);
}
echo "SQLite schema smoke test passed.\n";

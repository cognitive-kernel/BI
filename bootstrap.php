<?php
declare(strict_types=1);

define('BASE_PATH', __DIR__);
$env = [];
if (is_file(BASE_PATH . '/.env')) {
    foreach (file(BASE_PATH . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $env[trim($key)] = trim(trim($value), " \"'");
    }
}

function envv(string $key, mixed $default = null): mixed
{
    global $env;
    return $env[$key] ?? $default;
}

date_default_timezone_set((string) envv('APP_TIMEZONE', 'Asia/Tehran'));
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('sales_dashboard_session');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'samesite' => 'Lax',
    ]);
    session_start();
}

$storage = BASE_PATH . '/storage';
if (!is_dir($storage) && !mkdir($storage, 0770, true) && !is_dir($storage)) {
    throw new RuntimeException('امکان ایجاد پوشه storage وجود ندارد.');
}
if (!is_writable($storage)) {
    throw new RuntimeException('پوشه storage دسترسی نوشتن ندارد.');
}
if (!is_dir($storage . '/cache') && !mkdir($storage . '/cache', 0770, true) && !is_dir($storage . '/cache')) {
    throw new RuntimeException('امکان ایجاد پوشه cache وجود ندارد.');
}

$pdo = new PDO('sqlite:' . $storage . '/app.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('PRAGMA busy_timeout = 5000');
$pdo->exec(file_get_contents(BASE_PATH . '/database/schema.sql'));

// Forward-compatible migration for installations created by earlier versions.
$userColumns = $pdo->query('PRAGMA table_info(users)')->fetchAll();
if (!in_array('is_admin', array_column($userColumns, 'name'), true)) {
    $pdo->exec('ALTER TABLE users ADD COLUMN is_admin INTEGER NOT NULL DEFAULT 0');
}
$pdo->exec('UPDATE users SET is_admin = 1 WHERE id = (SELECT id FROM users ORDER BY id LIMIT 1) AND NOT EXISTS (SELECT 1 FROM users WHERE is_admin = 1)');

$autoload = BASE_PATH . '/vendor/autoload.php';
if (is_file($autoload)) require_once $autoload;

require_once BASE_PATH . '/app/helpers.php';
require_once BASE_PATH . '/app/Auth.php';
require_once BASE_PATH . '/app/StaffAssignmentsWorkbook.php';
require_once BASE_PATH . '/app/PowerBiData.php';

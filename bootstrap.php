<?php
declare(strict_types=1);

define('BASE_PATH', __DIR__);
$env = [];
if (is_file(BASE_PATH . '/.env')) {
    foreach (file(BASE_PATH . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k,$v] = explode('=', $line, 2);
        $env[trim($k)] = trim(trim($v), " \"'");
    }
}
function envv(string $key, mixed $default = null): mixed {
    global $env;
    return $env[$key] ?? $default;
}
date_default_timezone_set((string)envv('APP_TIMEZONE','Asia/Tehran'));
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('sales_dashboard_session');
    session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']),'samesite'=>'Lax']);
    session_start();
}
if (!is_dir(BASE_PATH.'/storage')) mkdir(BASE_PATH.'/storage',0770,true);
if (!is_dir(BASE_PATH.'/storage/cache')) mkdir(BASE_PATH.'/storage/cache',0770,true);
$pdo = new PDO('sqlite:'.BASE_PATH.'/storage/app.sqlite', null, null, [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec(file_get_contents(BASE_PATH.'/database/schema.sql'));
require_once BASE_PATH.'/app/helpers.php';
require_once BASE_PATH.'/app/Auth.php';
require_once BASE_PATH.'/app/PowerBiData.php';

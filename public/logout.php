<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

$_SESSION = [];
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $cookie['path'] ?: '/',
    'domain' => $cookie['domain'],
    'secure' => (bool) $cookie['secure'],
    'httponly' => (bool) $cookie['httponly'],
    'samesite' => $cookie['samesite'] ?? 'Lax',
]);
session_destroy();
redirect('login.php');

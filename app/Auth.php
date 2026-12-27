<?php
declare(strict_types=1);

function login_user(string $username, string $password): bool
{
    global $pdo;
    $query = $pdo->prepare('SELECT id, username, password_hash, full_name, is_admin, is_active FROM users WHERE username = ? LIMIT 1');
    $query->execute([$username]);
    $user = $query->fetch();

    if (!$user || (int) $user['is_active'] !== 1 || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'is_admin' => (int) $user['is_admin'] === 1,
    ];
    return true;
}

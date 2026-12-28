<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

if (current_user()) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (login_user($username, $password)) {
        redirect('index.php');
    }
    $error = 'نام کاربری یا رمز عبور صحیح نیست.';
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>ورود به سامانه نیل به هدف</title>
    <link rel="stylesheet" href="assets/app.css">
</head>
<body class="login-bg">
<form class="login-card" method="post" autocomplete="on">
    <h1>ورود به سامانه نیل به هدف</h1>
    <?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <label for="username">نام کاربری</label>
    <input id="username" name="username" autocomplete="username" maxlength="50" required autofocus>
    <label for="password">رمز عبور</label>
    <input id="password" type="password" name="password" autocomplete="current-password" required>
    <button type="submit">ورود</button>
</form>
</body>
</html>

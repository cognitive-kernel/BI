<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$lockFile = BASE_PATH . '/storage/installed.lock';
if (is_file($lockFile)) {
    http_response_code(404);
    exit('صفحه راه‌اندازی غیرفعال است.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string) ($_POST['username'] ?? 'admin'));
    $password = (string) ($_POST['password'] ?? '');
    $fullName = trim((string) ($_POST['full_name'] ?? 'مدیر سیستم'));

    if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
        $error = 'نام کاربری باید ۳ تا ۵۰ کاراکتر و فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.';
    } elseif ($fullName === '') {
        $error = 'نام کامل الزامی است.';
    } elseif (strlen($password) < 12) {
        $error = 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.';
    } elseif ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
        $error = 'کاربر قبلاً ایجاد شده است؛ راه‌اندازی مجدد مجاز نیست.';
    } else {
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT INTO users(username,password_hash,full_name,is_admin,is_active) VALUES(?,?,?,?,1)');
            $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, 1]);
            $userId = (int) $pdo->lastInsertId();

            $permissions = $pdo->prepare(
                'INSERT INTO user_page_permissions(user_id,page_key,can_view,can_manage)
                 SELECT ?, page_key, 1, 1 FROM pages'
            );
            $permissions->execute([$userId]);
            $pdo->commit();

            if (file_put_contents($lockFile, date(DATE_ATOM), LOCK_EX) === false) {
                throw new RuntimeException('امکان ایجاد فایل قفل نصب وجود ندارد.');
            }
            redirect('login.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'راه‌اندازی انجام نشد: ' . $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/app.css"><title>راه‌اندازی سامانه</title></head>
<body class="login-bg">
<form class="login-card" method="post">
<h2>راه‌اندازی اولیه و ساخت مدیر</h2>
<?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<label>نام کامل</label><input name="full_name" value="مدیر سیستم" required>
<label>نام کاربری</label><input name="username" value="admin" required>
<label>رمز عبور (حداقل ۱۲ کاراکتر)</label><input type="password" name="password" minlength="12" required>
<button type="submit">ساخت مدیر سیستم</button>
</form>
</body></html>

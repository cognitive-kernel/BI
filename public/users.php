<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_page('users', true);

$message = '';
$error = '';
$pages = $pdo->query('SELECT page_key,title FROM pages ORDER BY page_key')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $error = 'نام کاربری باید ۳ تا ۵۰ کاراکتر و فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.';
        } elseif ($fullName === '') {
            $error = 'نام کامل الزامی است.';
        } elseif (strlen($password) < 12) {
            $error = 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.';
        } else {
            try {
                $insert = $pdo->prepare(
                    'INSERT INTO users(username,password_hash,full_name,is_admin,is_active) VALUES(?,?,?,0,1)'
                );
                $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName]);
                $message = 'کاربر ایجاد شد. اکنون دسترسی صفحات را برای او تعیین کنید.';
            } catch (Throwable $exception) {
                $error = 'ثبت کاربر ناموفق بود؛ احتمالاً نام کاربری قبلاً استفاده شده است.';
            }
        }
    } elseif ($action === 'permissions') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $userQuery = $pdo->prepare('SELECT is_admin FROM users WHERE id=?');
        $userQuery->execute([$userId]);
        $user = $userQuery->fetch();

        if (!$user || (int) $user['is_admin'] === 1) {
            $error = 'کاربر انتخاب‌شده وجود ندارد یا مدیر اصلی است.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM user_page_permissions WHERE user_id=?')->execute([$userId]);
                $insert = $pdo->prepare(
                    'INSERT INTO user_page_permissions(user_id,page_key,can_view,can_manage) VALUES(?,?,?,?)'
                );
                foreach ($pages as $page) {
                    $key = $page['page_key'];
                    $canManage = isset($_POST['manage'][$key]) ? 1 : 0;
                    $canView = (isset($_POST['view'][$key]) || $canManage) ? 1 : 0;
                    if ($canView || $canManage) $insert->execute([$userId, $key, $canView, $canManage]);
                }
                $pdo->commit();
                $message = 'دسترسی‌های کاربر ذخیره شد.';
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'ذخیره دسترسی‌ها ناموفق بود.';
            }
        }
    } elseif ($action === 'toggle_status') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $query = $pdo->prepare('SELECT is_admin,is_active FROM users WHERE id=?');
        $query->execute([$userId]);
        $user = $query->fetch();
        if (!$user || (int) $user['is_admin'] === 1) {
            $error = 'وضعیت مدیر اصلی قابل تغییر نیست.';
        } else {
            $active = (int) $user['is_active'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_active=? WHERE id=?')->execute([$active, $userId]);
            $message = $active ? 'حساب کاربر فعال شد.' : 'حساب کاربر غیرفعال شد و امکان ورود ندارد.';
        }
    } elseif ($action === 'reset_password') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 12) {
            $error = 'رمز جدید باید حداقل ۱۲ کاراکتر باشد.';
        } else {
            $query = $pdo->prepare('SELECT is_admin FROM users WHERE id=?');
            $query->execute([$userId]);
            $user = $query->fetch();
            if (!$user || (int) $user['is_admin'] === 1) {
                $error = 'رمز مدیر اصلی از این بخش قابل تغییر نیست.';
            } else {
                $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
                $message = 'رمز عبور کاربر تغییر کرد.';
            }
        }
    }
}

$users = $pdo->query(
    'SELECT id,username,full_name,is_admin,is_active,created_at FROM users ORDER BY is_admin DESC,id'
)->fetchAll();

layout_header('مدیریت کاربران و دسترسی صفحات');
?>
<?php if ($message !== ''): ?><p class="success"><?= e($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

<section class="chart-panel">
    <h2>ساخت کاربر جدید</h2>
    <form method="post" class="filters user-create-form">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <label>نام کاربری<input name="username" minlength="3" maxlength="50" pattern="[a-zA-Z0-9._-]+" autocomplete="off" required></label>
        <label>نام و نام خانوادگی<input name="full_name" maxlength="150" required></label>
        <label>رمز عبور اولیه<input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
        <button type="submit">ایجاد کاربر</button>
    </form>
</section>

<?php foreach ($users as $user): ?>
<section class="chart-panel user-panel">
    <div class="user-panel-heading">
        <div>
            <h2><?= e($user['full_name']) ?></h2>
            <small><?= e($user['username']) ?> · <?= (int) $user['is_admin'] === 1 ? 'مدیر سیستم' : ((int) $user['is_active'] === 1 ? 'حساب فعال' : 'حساب غیرفعال') ?></small>
        </div>
        <?php if ((int) $user['is_admin'] !== 1): ?>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="toggle_status">
            <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
            <button type="submit" class="<?= (int) $user['is_active'] === 1 ? 'button-secondary' : '' ?>">
                <?= (int) $user['is_active'] === 1 ? 'غیرفعال‌کردن حساب' : 'فعال‌کردن حساب' ?>
            </button>
        </form>
        <?php endif; ?>
    </div>

    <?php if ((int) $user['is_admin'] === 1): ?>
        <p>مدیر اصلی دارای دسترسی کامل به همه صفحات است و امکان غیرفعال‌سازی یا تغییر نقش او از این صفحه وجود ندارد.</p>
    <?php else: ?>
        <form method="post" class="permissions-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="permissions">
            <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
            <table>
                <thead><tr><th>صفحه</th><th>مشاهده</th><th>مدیریت</th></tr></thead>
                <tbody>
                <?php foreach ($pages as $page):
                    $permissionQuery = $pdo->prepare(
                        'SELECT can_view,can_manage FROM user_page_permissions WHERE user_id=? AND page_key=?'
                    );
                    $permissionQuery->execute([$user['id'], $page['page_key']]);
                    $permission = $permissionQuery->fetch() ?: [];
                ?>
                    <tr>
                        <td><?= e($page['title']) ?></td>
                        <td><input type="checkbox" name="view[<?= e($page['page_key']) ?>]" <?= !empty($permission['can_view']) ? 'checked' : '' ?>></td>
                        <td><input type="checkbox" name="manage[<?= e($page['page_key']) ?>]" <?= !empty($permission['can_manage']) ? 'checked' : '' ?>></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <button type="submit">ذخیره دسترسی‌ها</button>
        </form>

        <form method="post" class="filters password-reset-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
            <label>رمز عبور جدید<input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
            <button type="submit" class="button-secondary">تغییر رمز عبور</button>
        </form>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?php layout_footer(); ?>

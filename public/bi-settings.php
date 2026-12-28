<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once BASE_PATH . '/app/StaffAssignmentsWorkbook.php';

$user = current_user();
if (!$user) redirect('login.php');
if (empty($user['is_admin'])) {
    http_response_code(403);
    exit('فقط مدیر سامانه مجاز به مدیریت تخصیص پرسنل BI است.');
}

$message = '';
$error = '';
$staff = [];
$assignments = ['store' => [], 'project' => []];

try {
    $staff = PowerBiData::excelStaff();
    foreach (StaffAssignmentsWorkbook::all() as $row) {
        if ($row['active'] !== 1 || !isset($assignments[$row['report_key']])) continue;
        $assignments[$row['report_key']][$row['seller_id']] = true;
    }
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (!$staff) throw new RuntimeException('فهرست پرسنل از Target.xlsx قابل دریافت نیست.');

        $valid = [];
        foreach ($staff as $person) {
            $valid[(int) $person['seller_id']] = (string) $person['seller_name'];
        }

        $posted = is_array($_POST['assignments'] ?? null) ? $_POST['assignments'] : [];
        $save = ['store' => [], 'project' => []];
        foreach (['store', 'project'] as $reportKey) {
            $ids = is_array($posted[$reportKey] ?? null) ? $posted[$reportKey] : [];
            $ids = array_values(array_unique(array_filter(
                array_map('intval', $ids),
                static fn(int $id): bool => $id > 0 && isset($valid[$id])
            )));
            foreach ($ids as $id) {
                $save[$reportKey][] = [
                    'seller_id' => $id,
                    'seller_name' => $valid[$id],
                ];
            }
        }

        StaffAssignmentsWorkbook::saveReports($save);
        $assignments = ['store' => [], 'project' => []];
        foreach ($save as $reportKey => $people) {
            foreach ($people as $person) {
                $assignments[$reportKey][$person['seller_id']] = true;
            }
        }
        $message = 'تخصیص پرسنل در StaffAssignments.xlsx ذخیره شد.';
    } catch (Throwable $exception) {
        $error = 'ذخیره تخصیص‌ها ناموفق بود: ' . $exception->getMessage();
    }
}

layout_header('مدیریت تخصیص پرسنل BI');
?>
<?php if ($message !== ''): ?><p class="success"><?= e($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

<section class="chart-panel">
    <h2>تخصیص پرسنل به گزارش‌ها</h2>
    <p>این فرم مستقل از تنظیمات قبلی سامانه است. تغییرات فقط در فایل StaffAssignments.xlsx ذخیره می‌شوند و Target.xlsx و دیتابیس‌های BI و DWH تغییر نمی‌کنند.</p>
    <?php if ($staff): ?>
    <form method="post">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <table>
            <thead>
                <tr><th>پرسنل</th><th>گزارش فروشگاهی</th><th>گزارش پروژه‌ای</th></tr>
            </thead>
            <tbody>
                <?php foreach ($staff as $person): $sellerId = (int) $person['seller_id']; ?>
                <tr>
                    <td><?= e($person['seller_name']) ?> (<?= e($sellerId) ?>)</td>
                    <td><input type="checkbox" name="assignments[store][]" value="<?= e($sellerId) ?>" <?= isset($assignments['store'][$sellerId]) ? 'checked' : '' ?>></td>
                    <td><input type="checkbox" name="assignments[project][]" value="<?= e($sellerId) ?>" <?= isset($assignments['project'][$sellerId]) ? 'checked' : '' ?>></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <button type="submit">ذخیره تخصیص‌ها</button>
    </form>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>

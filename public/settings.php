<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

$report = ($_GET['report'] ?? 'store') === 'project' ? 'project' : 'store';
require_page($report . '_settings');
$canManage = can($report . '_settings', true);
$canManageStore = can('store_settings', true);
$canManageProject = can('project_settings', true);

$now = jalali_now();
$year = (int) ($_GET['year'] ?? $now['year']);
$monthNumber = (int) ($_GET['month'] ?? $now['month']);
if ($year < 1300 || $year > 1600) $year = $now['year'];
if ($monthNumber < 1 || $monthNumber > 12) $monthNumber = $now['month'];
$month = str_pad((string) $monthNumber, 2, '0', STR_PAD_LEFT);

$message = '';
$error = '';
try {
    $available = PowerBiData::excelStaff();
} catch (Throwable $exception) {
    $available = [];
    $error = $exception->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    // Assignment submission may update either or both report lists. Check
    // the permissions for the lists being managed, not only the current tab.
    if ($action === 'staff_assignments') {
        if (!$canManageStore && !$canManageProject) {
            http_response_code(403);
            exit('مجوز مدیریت تخصیص پرسنل را ندارید.');
        }
    } elseif (!$canManage) {
        http_response_code(403);
        exit('مجوز مدیریت تنظیمات را ندارید.');
    }

    if ($action === 'staff_assignments') {
        if (!$available) {
            $error = $error ?: 'فهرست پرسنل از فایل Target.xlsx قابل دریافت نیست.';
        } elseif (!$canManageStore && !$canManageProject) {
            http_response_code(403); exit('مجوز مدیریت تخصیص پرسنل را ندارید.');
        } else {
            $valid = [];
            foreach ($available as $person) $valid[(int) $person['seller_id']] = $person['seller_name'];
            $assignments = is_array($_POST['assignments'] ?? null) ? $_POST['assignments'] : [];
            $pdo->beginTransaction();
            try {
                foreach (['store' => $canManageStore, 'project' => $canManageProject] as $key => $allowed) {
                    if (!$allowed) continue;
                    $posted = is_array($assignments[$key] ?? null) ? $assignments[$key] : [];
                    $ids = array_values(array_unique(array_filter(array_map('intval', $posted), static fn($id) => $id > 0 && isset($valid[$id]))));
                    $pdo->prepare('DELETE FROM report_staff WHERE report_key=?')->execute([$key]);
                    $insert = $pdo->prepare('INSERT INTO report_staff(report_key,seller_id,seller_name,sort_order,active) VALUES(?,?,?,?,1)');
                    foreach ($ids as $position => $id) $insert->execute([$key, $id, $valid[$id], $position]);
                    $pdo->prepare('INSERT OR IGNORE INTO report_config(report_key,defaults_seeded) VALUES(?,1)')->execute([$key]);
                    $pdo->prepare('UPDATE report_config SET defaults_seeded=1 WHERE report_key=?')->execute([$key]);
                }
                $pdo->commit(); $message = 'تخصیص پرسنل به گزارش‌ها ذخیره شد.';
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'ذخیره تخصیص پرسنل ناموفق بود: ' . $exception->getMessage();
            }
        }
    } elseif ($action === 'staff') {
        $error = 'برای تخصیص پرسنل از فرم تخصیص گزارش‌ها استفاده کنید.';
    } elseif ($action === 'staff_photo' || $action === 'delete_staff_photo') {
        $sellerId = (int) ($_POST['seller_id'] ?? 0);
        $activeCheck = $pdo->prepare('SELECT 1 FROM report_staff WHERE report_key=? AND seller_id=? AND active=1');
        $activeCheck->execute([$report, $sellerId]);
        if ($sellerId <= 0 || !$activeCheck->fetchColumn()) {
            $error = 'پرسنل انتخاب‌شده در این گزارش فعال نیست.';
        } else {
            $photoDirectory = BASE_PATH . '/storage/staff-photos';
            if (!is_dir($photoDirectory) && !mkdir($photoDirectory, 0770, true) && !is_dir($photoDirectory)) {
                $error = 'امکان ایجاد پوشه تصاویر پرسنل وجود ندارد.';
            } elseif (!is_writable($photoDirectory)) {
                $error = 'پوشه تصاویر پرسنل دسترسی نوشتن ندارد.';
            } elseif ($action === 'delete_staff_photo') {
                foreach (glob($photoDirectory . DIRECTORY_SEPARATOR . $sellerId . '.*') ?: [] as $oldPhoto) {
                    if (is_file($oldPhoto)) unlink($oldPhoto);
                }
                $pdo->prepare('DELETE FROM staff_photos WHERE seller_id=?')->execute([$sellerId]);
                $oldThumbnail = $photoDirectory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . $sellerId . '.jpg';
                if (is_file($oldThumbnail)) unlink($oldThumbnail);
                $message = 'تصویر پرسنل حذف شد.';
            } else {
                $upload = $_FILES['staff_photo'] ?? null;
                if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    $error = 'بارگذاری تصویر انجام نشد.';
                } elseif ((int) ($upload['size'] ?? 0) > 5 * 1024 * 1024 || !is_uploaded_file((string) $upload['tmp_name'])) {
                    $error = 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.';
                } else {
                    $imageInfo = @getimagesize((string) $upload['tmp_name']);
                    $mime = is_array($imageInfo) ? (string) ($imageInfo['mime'] ?? '') : '';
                    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    if (!isset($extensions[$mime])) {
                        $error = 'فرمت تصویر باید JPG، PNG یا WEBP باشد.';
                    } else {
                        $extension = $extensions[$mime];
                        $relativePath = 'storage/staff-photos/' . $sellerId . '.' . $extension;
                        $destination = BASE_PATH . '/' . $relativePath;
                        if (!move_uploaded_file((string) $upload['tmp_name'], $destination)) {
                            $error = 'ذخیره فایل تصویر ناموفق بود.';
                        } else {
                            foreach (glob($photoDirectory . DIRECTORY_SEPARATOR . $sellerId . '.*') ?: [] as $oldPhoto) {
                                if (realpath($oldPhoto) !== realpath($destination) && is_file($oldPhoto)) unlink($oldPhoto);
                            }
                            $savePhoto = $pdo->prepare('INSERT INTO staff_photos(seller_id,photo_path,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(seller_id) DO UPDATE SET photo_path=excluded.photo_path,updated_at=CURRENT_TIMESTAMP');
                            $savePhoto->execute([$sellerId, $relativePath]);
                            $thumbnailPath = $photoDirectory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . $sellerId . '.jpg';
                            if (is_file($thumbnailPath)) @unlink($thumbnailPath);
                            try {
                                create_powerbi_photo_thumbnail(
                                    $destination,
                                    $thumbnailPath,
                                    2400
                                );
                                $message = 'تصویر پرسنل ذخیره شد و نسخه کم‌حجم Power BI نیز ساخته شد.';
                            } catch (Throwable $exception) {
                                $message = 'تصویر وب ذخیره شد؛ ساخت نسخه Power BI ناموفق بود: ' . $exception->getMessage();
                            }
                        }
                    }
                }
            }
        }
    } elseif ($action === 'reset_target') {
        $postedYear = (int) ($_POST['year'] ?? $year);
        $postedMonth = (int) ($_POST['month'] ?? $monthNumber);
        $sellerId = (int) ($_POST['seller_id'] ?? 0);
        if ($postedYear < 1300 || $postedYear > 1600 || $postedMonth < 1 || $postedMonth > 12 || $sellerId <= 0) {
            $error = 'سال، ماه یا پرسنل برای بازگردانی تارگت معتبر نیست.';
        } else {
            $monthNumber = $postedMonth;
            $year = $postedYear;
            $month = str_pad((string) $monthNumber, 2, '0', STR_PAD_LEFT);
            $activeCheck = $pdo->prepare(
                'SELECT 1 FROM report_staff WHERE report_key=? AND seller_id=? AND active=1'
            );
            $activeCheck->execute([$report, $sellerId]);
            if (!$activeCheck->fetchColumn()) {
                $error = 'پرسنل انتخاب‌شده در این گزارش فعال نیست.';
            } else {
                $delete = $pdo->prepare(
                    'DELETE FROM report_targets WHERE report_key=? AND seller_id=? AND year=? AND month=?'
                );
                $delete->execute([$report, $sellerId, $year, $month]);
                $message = 'تارگت به مقدار اصلی فایل Excel بازگردانده شد.';
            }
        }
    } elseif ($action === 'target') {
        $postedYear = (int) ($_POST['year'] ?? $year);
        $postedMonth = (int) ($_POST['month'] ?? $monthNumber);
        $sellerId = (int) ($_POST['seller_id'] ?? 0);
        $amountRaw = trim((string) ($_POST['target_amount'] ?? ''));

        if ($postedYear < 1300 || $postedYear > 1600 || $postedMonth < 1 || $postedMonth > 12 || $sellerId <= 0 || !is_numeric($amountRaw) || !is_finite((float) $amountRaw) || (float) $amountRaw < 0) {
            $error = 'سال، ماه، پرسنل یا مبلغ تارگت معتبر نیست.';
        } else {
            $monthNumber = $postedMonth;
            $year = $postedYear;
            $month = str_pad((string) $monthNumber, 2, '0', STR_PAD_LEFT);
            $check = $pdo->prepare('SELECT 1 FROM report_staff WHERE report_key=? AND seller_id=? AND active=1');
            $check->execute([$report, $sellerId]);
            if (!$check->fetchColumn()) {
                $error = 'پرسنل انتخاب‌شده در این گزارش فعال نیست.';
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO report_targets(report_key,seller_id,year,month,target_amount,updated_at)
                     VALUES(?,?,?,?,?,CURRENT_TIMESTAMP)
                     ON CONFLICT(report_key,seller_id,year,month)
                     DO UPDATE SET target_amount=excluded.target_amount, updated_at=CURRENT_TIMESTAMP'
                );
                $save->execute([$report, $sellerId, $year, $month, (float) $amountRaw]);
                $message = 'تارگت ماهانه ذخیره شد.';
            }
        }
    }
}

$selectedQuery = $pdo->prepare(
    'SELECT rs.seller_id,rs.seller_name,sp.photo_path FROM report_staff rs
     LEFT JOIN staff_photos sp ON sp.seller_id=rs.seller_id
     WHERE rs.report_key=? AND rs.active=1 ORDER BY rs.sort_order,rs.seller_name'
);
$selectedQuery->execute([$report]);
$selected = $selectedQuery->fetchAll();
$selectedIds = array_map('intval', array_column($selected, 'seller_id'));

$targets = [];
try {
    foreach (PowerBiData::targets($year, $month) as $target) {
        $targets[(int) $target['seller_id']] = (float) $target['target'];
    }
} catch (Throwable $exception) {
    $error = $error ?: $exception->getMessage();
}
$overrideQuery = $pdo->prepare(
    'SELECT seller_id,target_amount FROM report_targets WHERE report_key=? AND year=? AND month=?'
);
$overrideQuery->execute([$report, $year, $month]);
foreach ($overrideQuery->fetchAll() as $target) {
    $targets[(int) $target['seller_id']] = (float) $target['target_amount'];
}

$title = $report === 'store' ? 'تنظیمات گزارش فروشگاهی' : 'تنظیمات گزارش فروش پروژه‌ای';
layout_header($title);
?>
<?php if ($message !== ''): ?><p class="success"><?= e($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

<section class="chart-panel">
<h2>تخصیص پرسنل به گزارش‌ها</h2>
<p>برای هر پرسنل، گزارش فروشگاهی، پروژه‌ای یا هر دو را انتخاب کنید. فقط پرسنل انتخاب‌شده در گزارش مربوط نمایش داده می‌شوند.</p>
<?php $assignmentsByReport = []; foreach (['store', 'project'] as $key) { $q=$pdo->prepare('SELECT seller_id FROM report_staff WHERE report_key=? AND active=1'); $q->execute([$key]); $assignmentsByReport[$key]=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true); } ?>
<?php if ($canManageStore || $canManageProject): ?>
<form method="post"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="staff_assignments">
<table><thead><tr><th>پرسنل</th><?php if ($canManageStore): ?><th>گزارش فروشگاهی</th><?php endif; ?><?php if ($canManageProject): ?><th>گزارش پروژه‌ای</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($available as $person): $personId=(int)$person['seller_id']; ?>
<tr><td><?= e($person['seller_name']) ?> (<?= e($personId) ?>)</td>
<?php if ($canManageStore): ?><td><input type="checkbox" name="assignments[store][]" value="<?= e($personId) ?>" <?= isset($assignmentsByReport['store'][$personId]) ? 'checked' : '' ?>></td><?php endif; ?>
<?php if ($canManageProject): ?><td><input type="checkbox" name="assignments[project][]" value="<?= e($personId) ?>" <?= isset($assignmentsByReport['project'][$personId]) ? 'checked' : '' ?>></td><?php endif; ?>
</tr><?php endforeach; ?></tbody></table><button type="submit" <?= !$available ? 'disabled' : '' ?>>ذخیره تخصیص‌ها</button></form>
<?php else: ?><p>مجوز مدیریت تخصیص گزارش‌ها را ندارید.</p><?php endif; ?>
</section>
<?php if ($canManage): ?>
<section class="chart-panel">
<h2>تصویر پرسنل</h2>
<p>تصویر هر پرسنل بر اساس شناسه پرسنلی ذخیره می‌شود. فرمت‌های JPG، PNG و WEBP تا حداکثر ۵ مگابایت پشتیبانی می‌شوند.</p>
<div class="staff-photo-list">
<?php foreach ($selected as $person): ?>
<div class="staff-photo-row">
<div class="staff-photo-person">
<?php if (!empty($person['photo_path'])): ?>
<img src="photo.php?seller_id=<?= e($person['seller_id']) ?>" alt="<?= e($person['seller_name']) ?>" loading="lazy">
<?php else: ?>
<span class="staff-photo-placeholder"><?= e(mb_substr($person['seller_name'], 0, 1, 'UTF-8')) ?></span>
<?php endif; ?>
<strong><?= e($person['seller_name']) ?> (<?= e($person['seller_id']) ?>)</strong>
</div>
<form method="post" enctype="multipart/form-data" class="staff-photo-form">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="staff_photo">
<input type="hidden" name="seller_id" value="<?= e($person['seller_id']) ?>">
<input type="file" name="staff_photo" accept="image/jpeg,image/png,image/webp" required>
<button type="submit">ثبت تصویر</button>
</form>
<?php if (!empty($person['photo_path'])): ?>
<form method="post" class="staff-photo-delete-form">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="delete_staff_photo">
<input type="hidden" name="seller_id" value="<?= e($person['seller_id']) ?>">
<button type="submit" class="button-secondary">حذف تصویر</button>
</form>
<?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (!$selected): ?><p>ابتدا پرسنل موردنظر را در فهرست بالا انتخاب و ذخیره کنید.</p><?php endif; ?>
</div>
</section>
<?php endif; ?>

<section class="chart-panel">
<h2>تعیین یا اصلاح تارگت ماهانه</h2>
<?php if ($canManage): ?>
<form method="post" class="filters">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="target">
<label>سال شمسی<input name="year" type="number" min="1300" max="1600" value="<?= e($year) ?>" required></label>
<label>ماه<input name="month" type="number" min="1" max="12" value="<?= e($monthNumber) ?>" required></label>
<label>پرسنل<select name="seller_id" required>
<?php foreach ($selected as $person): ?>
<option value="<?= e($person['seller_id']) ?>"><?= e($person['seller_name']) ?></option>
<?php endforeach; ?>
</select></label>
<label>مبلغ تارگت<input name="target_amount" type="number" min="0" step="1" required></label>
<button type="submit" <?= !$selected ? 'disabled' : '' ?>>ذخیره تارگت</button>
</form>
<?php endif; ?>
<table><thead><tr><th>پرسنل</th><th>تارگت <?= e($year . '/' . $month) ?></th><?php if ($canManage): ?><th>عملیات</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($selected as $person): ?>
<tr>
<td><?= e($person['seller_name']) ?></td>
<td><?= money_fa($targets[(int) $person['seller_id']] ?? 0) ?></td>
<?php if ($canManage): ?>
<td>
<form method="post" class="inline-reset-form">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="reset_target">
<input type="hidden" name="seller_id" value="<?= e($person['seller_id']) ?>">
<input type="hidden" name="year" value="<?= e($year) ?>">
<input type="hidden" name="month" value="<?= e($monthNumber) ?>">
<button type="submit" class="button-secondary">بازگردانی از Excel</button>
</form>
</td>
<?php endif; ?>
</tr>
<?php endforeach; ?>
</tbody></table>
</section>
<?php layout_footer(); ?>

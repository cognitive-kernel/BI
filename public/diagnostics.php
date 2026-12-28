<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_page('diagnostics');

$checks = PowerBiData::diagnostics();
$allOk = true;
foreach ($checks as $check) if (!$check['ok']) $allOk = false;

layout_header('بررسی اتصال و منابع داده');
?>
<section class="chart-panel diagnostic-panel">
    <h2>وضعیت زیرساخت گزارش</h2>
    <p>این صفحه فقط اتصال‌ها و دسترسی خواندن را بررسی می‌کند و هیچ داده‌ای در منابع اصلی تغییر نمی‌دهد.</p>
    <div class="diagnostic-list">
        <?php foreach ($checks as $key => $check): ?>
            <article class="diagnostic-row">
                <span class="diagnostic-state <?= $check['ok'] ? 'is-ok' : 'is-error' ?>"><?= $check['ok'] ? 'موفق' : 'نیازمند بررسی' ?></span>
                <div><strong><?= e([
                    'php_pdo_sqlite' => 'پایگاه داده محلی SQLite',
                    'php_pdo_sqlsrv' => 'درایور اتصال SQL Server',
                    'php_intl' => 'تقویم شمسی PHP',
                    'php_mbstring' => 'پردازش متن فارسی',
                    'excel' => 'فایل Excel تارگت',
                    'dwh_sales' => 'منبع فروش DWH',
                    'dwh_etl' => 'جدول تاریخ بروزرسانی DWH',
                    'photos' => 'پوشه تصاویر پرسنل',
                ][$key] ?? $key) ?></strong><p><?= e($check['detail']) ?></p></div>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="diagnostic-footer">
        <span class="<?= $allOk ? 'success' : 'error' ?>"><?= $allOk ? 'تمام بررسی‌ها موفق بودند.' : 'برخی بررسی‌ها نیازمند اصلاح تنظیمات یا مجوزها هستند.' ?></span>
        <a href="diagnostics.php">اجرای مجدد بررسی‌ها</a>
    </div>
</section>
<?php layout_footer(); ?>

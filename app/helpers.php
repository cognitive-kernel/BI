<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function csrf_check(): void
{
    $provided = (string) ($_POST['_csrf'] ?? '');
    if ($provided === '' || !hash_equals((string) ($_SESSION['_csrf'] ?? ''), $provided)) {
        http_response_code(419);
        exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');
    }
}

function current_user(): ?array
{
    global $pdo;
    static $loaded = false;
    static $resolved = null;
    if ($loaded) return $resolved;
    $loaded = true;

    $userId = (int) ($_SESSION['user']['id'] ?? 0);
    if ($userId <= 0) return null;

    $query = $pdo->prepare(
        'SELECT id,username,full_name,is_admin,is_active FROM users WHERE id=? LIMIT 1'
    );
    $query->execute([$userId]);
    $user = $query->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        return null;
    }

    $resolved = [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'is_admin' => (int) $user['is_admin'] === 1,
    ];
    $_SESSION['user'] = $resolved;
    return $resolved;
}

function require_login(): void
{
    if (!current_user()) redirect('login.php');
}

function can(string $page, bool $manage = false): bool
{
    global $pdo;
    $user = current_user();
    if (!$user) return false;
    if (($user['is_admin'] ?? false) === true) return true;

    $query = $pdo->prepare(
        'SELECT can_view, can_manage FROM user_page_permissions WHERE user_id = ? AND page_key = ?'
    );
    $query->execute([$user['id'], $page]);
    $permission = $query->fetch();
    if (!$permission) return false;

    return $manage
        ? (int) $permission['can_manage'] === 1
        : ((int) $permission['can_view'] === 1 || (int) $permission['can_manage'] === 1);
}

function require_page(string $page, bool $manage = false): void
{
    require_login();
    if (!can($page, $manage)) {
        http_response_code(403);
        exit('شما به این صفحه دسترسی ندارید.');
    }
}

function jalali_now(): array
{
    if (!class_exists('IntlCalendar')) {
        throw new RuntimeException('افزونه PHP intl برای محاسبه تاریخ شمسی نصب و فعال نیست.');
    }
    $calendar = IntlCalendar::createInstance(new DateTimeZone('Asia/Tehran'), 'fa_IR@calendar=persian');
    if (!$calendar) throw new RuntimeException('ساخت تقویم شمسی ناموفق بود.');
    return [
        'year' => $calendar->get(IntlCalendar::FIELD_YEAR),
        'month' => $calendar->get(IntlCalendar::FIELD_MONTH) + 1,
    ];
}

function layout_header(string $title): void
{
    $user = current_user();
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title><link rel="stylesheet" href="assets/app.css"></head><body><header class="topbar"><b>نیل به هدف</b><nav>';
    $links = [
        ['store_report', 'گزارش فروشگاهی', 'store.php'],
        ['project_report', 'گزارش پروژه‌ای', 'project.php'],
        ['store_settings', 'تنظیمات فروشگاهی', 'settings.php?report=store'],
        ['project_settings', 'تنظیمات پروژه‌ای', 'settings.php?report=project'],
        ['users', 'مدیریت کاربران', 'users.php'],
        ['diagnostics', 'بررسی اتصال', 'diagnostics.php'],
    ];
    foreach ($links as [$key, $label, $url]) {
        if (can($key, $key === 'users')) echo '<a href="' . e($url) . '">' . e($label) . '</a>';
    }
    if ($user) echo '<a href="logout.php">خروج (' . e($user['full_name']) . ')</a>';
    echo '</nav></header><main class="container"><h1>' . e($title) . '</h1>';
}

function layout_footer(): void
{
    echo '</main><footer>گزارش فروش و نیل به هدف</footer></body></html>';
}


/**
 * Create a very small JPEG thumbnail for Power BI SVG cards.
 * Keeping the encoded image below 2.4 KB prevents oversized strings in VertiPaq.
 */
function create_powerbi_photo_thumbnail(string $sourcePath, string $targetPath, int $maxBytes = 2400): void
{
    if (!extension_loaded('gd')) {
        throw new RuntimeException('افزونه GD برای ساخت تصویر کوچک Power BI فعال نیست.');
    }
    if ($maxBytes < 512 || !is_file($sourcePath) || !is_readable($sourcePath)) {
        throw new RuntimeException('فایل تصویر پرسنل برای ساخت تصویر کوچک قابل خواندن نیست.');
    }

    $sourceBytes = file_get_contents($sourcePath);
    $sourceImage = $sourceBytes !== false ? @imagecreatefromstring($sourceBytes) : false;
    if (!$sourceImage instanceof GdImage) {
        throw new RuntimeException('خواندن تصویر پرسنل برای ساخت تصویر کوچک ناموفق بود.');
    }

    $sourceWidth = imagesx($sourceImage);
    $sourceHeight = imagesy($sourceImage);
    $cropSize = min($sourceWidth, $sourceHeight);
    $sourceX = (int) floor(($sourceWidth - $cropSize) / 2);
    $sourceY = (int) floor(($sourceHeight - $cropSize) / 2);

    $targetDirectory = dirname($targetPath);
    if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0770, true) && !is_dir($targetDirectory)) {
        imagedestroy($sourceImage);
        throw new RuntimeException('امکان ایجاد پوشه تصاویر کوچک Power BI وجود ندارد.');
    }
    if (!is_writable($targetDirectory)) {
        imagedestroy($sourceImage);
        throw new RuntimeException('پوشه تصاویر کوچک Power BI دسترسی نوشتن ندارد.');
    }

    try {
        foreach ([64, 56, 48] as $dimension) {
            foreach ([48, 42, 36, 30, 24] as $quality) {
                $thumbnail = imagecreatetruecolor($dimension, $dimension);
                if (!$thumbnail instanceof GdImage) {
                    throw new RuntimeException('ساخت تصویر کوچک Power BI ناموفق بود.');
                }

                $white = imagecolorallocate($thumbnail, 255, 255, 255);
                imagefill($thumbnail, 0, 0, $white);
                imagecopyresampled(
                    $thumbnail,
                    $sourceImage,
                    0,
                    0,
                    $sourceX,
                    $sourceY,
                    $dimension,
                    $dimension,
                    $cropSize,
                    $cropSize
                );

                ob_start();
                $encoded = imagejpeg($thumbnail, null, $quality);
                $jpegBytes = ob_get_clean();
                imagedestroy($thumbnail);

                if (!$encoded || !is_string($jpegBytes) || strlen($jpegBytes) > $maxBytes) {
                    continue;
                }

                $temporaryPath = $targetPath . '.tmp';
                if (file_put_contents($temporaryPath, $jpegBytes, LOCK_EX) === false) {
                    throw new RuntimeException('ذخیره تصویر کوچک Power BI ناموفق بود.');
                }
                if (!@rename($temporaryPath, $targetPath)) {
                    @unlink($temporaryPath);
                    throw new RuntimeException('جایگزینی تصویر کوچک Power BI ناموفق بود.');
                }
                return;
            }
        }
        throw new RuntimeException('کاهش حجم تصویر پرسنل به اندازه مجاز Power BI ناموفق بود.');
    } finally {
        imagedestroy($sourceImage);
    }
}

function money_fa(float|int $number): string
{
    return number_format((float) $number, 0, '.', ',');
}

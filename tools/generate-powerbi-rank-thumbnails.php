<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/helpers.php';

$directory = trim((string) ($argv[1] ?? ''));
if ($directory === '' || !is_dir($directory) || !is_readable($directory)) {
    fwrite(STDERR, "پوشه تصاویر رتبه قابل خواندن نیست: {$directory}\n");
    exit(1);
}

$files = glob(rtrim($directory, "/\\") . DIRECTORY_SEPARATOR . '*') ?: [];
$created = 0;
$failed = [];

foreach ($files as $file) {
    if (!is_file($file)) {
        continue;
    }
    $name = basename($file);
    if (!preg_match('/^([1-9][0-9]*)\.(jpg|jpeg|png|webp|bmp|gif)$/i', $name, $match)) {
        continue;
    }

    $rankNumber = (int) $match[1];
    $target = rtrim($directory, "/\\") . DIRECTORY_SEPARATOR . 'powerbi'
        . DIRECTORY_SEPARATOR . $rankNumber . '.jpg';

    try {
        create_powerbi_photo_thumbnail($file, $target, 2400);
        $created++;
        echo "OK {$rankNumber}\n";
    } catch (Throwable $exception) {
        $failed[$rankNumber] = $exception->getMessage();
        fwrite(STDERR, "FAILED {$rankNumber}: {$exception->getMessage()}\n");
    }
}

echo "تصاویر کوچک رتبه ساخته‌شده: {$created}\n";
if ($failed) {
    echo "ناموفق: " . count($failed) . "\n";
    exit(1);
}
if ($created === 0) {
    echo "تصویر رتبه با نام عددی (مانند 1.jpg) پیدا نشد.\n";
    exit(2);
}

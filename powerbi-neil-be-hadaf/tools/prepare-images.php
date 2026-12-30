<?php
declare(strict_types=1);

/**
 * Prepare small, local Power BI image assets.
 *
 * Usage:
 *   php powerbi-neil-be-hadaf/tools/prepare-images.php [staff-photos-root] [rank-images-root]
 *
 * The source images are never modified. The generated 64x64 staff portraits
 * and 40x40 rank badges are written to <source-root>/powerbi as JPEG files.
 */

const MAX_SOURCE_BYTES = 20 * 1024 * 1024;
const MAX_THUMBNAIL_BYTES = 2400;

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function normalizedDirectory(string $path, string $label): string
{
    $path = str_replace('/', DIRECTORY_SEPARATOR, trim($path));

    // PowerShell users sometimes pass three or more leading backslashes.
    // Normalize them to the two required for a Windows UNC network path.
    if (DIRECTORY_SEPARATOR === '\\' && str_starts_with($path, '\\')) {
        $path = '\\\\' . ltrim($path, '\\');
    }

    if ($path === '' || !is_dir($path) || !is_readable($path)) {
        fail($label . ' قابل خواندن نیست: ' . ($path !== '' ? $path : '(خالی)'));
    }

    $real = realpath($path);
    if ($real === false || !is_dir($real)) {
        fail('مسیر ' . $label . ' معتبر نیست.');
    }

    return rtrim($real, DIRECTORY_SEPARATOR);
}

/**
 * Return one deterministic source image per numeric ID.
 *
 * @param list<string> $extensions
 * @return array<int,string>
 */
function findNumericImages(string $directory, array $extensions, string $label): array
{
    $files = glob($directory . DIRECTORY_SEPARATOR . '*') ?: [];
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

    $selected = [];
    foreach ($files as $file) {
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }

        $name = basename($file);
        if (!preg_match('/^([1-9][0-9]*)\.([a-z0-9]+)$/i', $name, $matches)) {
            continue;
        }

        $sellerOrRankId = (int) $matches[1];
        $extension = strtolower($matches[2]);
        if ($sellerOrRankId < 1 || !in_array($extension, $extensions, true)) {
            continue;
        }

        if (!isset($selected[$sellerOrRankId])) {
            $selected[$sellerOrRankId] = $file;
        }
    }

    ksort($selected, SORT_NUMERIC);
    if (!$selected) {
        fwrite(STDOUT, 'هشدار: تصویر شماره‌گذاری‌شده‌ای در ' . $label . ' پیدا نشد.' . PHP_EOL);
    }

    return $selected;
}

/**
 * Fit a source image into a JPEG thumbnail without changing the source file.
 *
 * @param resource|GdImage $source
 */
function renderThumbnail(GdImage $source, int $size, bool $cropToSquare): GdImage
{
    $sourceWidth = imagesx($source);
    $sourceHeight = imagesy($source);
    if ($sourceWidth < 1 || $sourceHeight < 1) {
        throw new RuntimeException('ابعاد تصویر معتبر نیست.');
    }

    $canvas = imagecreatetruecolor($size, $size);
    if (!$canvas instanceof GdImage) {
        throw new RuntimeException('ساخت تصویر خروجی ناموفق بود.');
    }

    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);

    if ($cropToSquare) {
        $cropSize = min($sourceWidth, $sourceHeight);
        $sourceX = (int) floor(($sourceWidth - $cropSize) / 2);
        $sourceY = (int) floor(($sourceHeight - $cropSize) / 2);
        $targetSize = $size;
        $targetX = 0;
        $targetY = 0;
    } else {
        $scale = min($size / $sourceWidth, $size / $sourceHeight);
        $targetSize = max(1, (int) round(max($sourceWidth, $sourceHeight) * $scale));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));
        $cropSize = 0;
        $sourceX = 0;
        $sourceY = 0;
        $targetX = (int) floor(($size - $targetWidth) / 2);
        $targetY = (int) floor(($size - $targetHeight) / 2);
    }

    if ($cropToSquare) {
        $targetWidth = $targetSize;
        $targetHeight = $targetSize;
    } else {
        $targetWidth = max(1, (int) round($sourceWidth * min($size / $sourceWidth, $size / $sourceHeight)));
        $targetHeight = max(1, (int) round($sourceHeight * min($size / $sourceWidth, $size / $sourceHeight)));
    }

    if (!imagecopyresampled(
        $canvas,
        $source,
        $targetX,
        $targetY,
        $sourceX,
        $sourceY,
        $targetWidth,
        $targetHeight,
        $cropToSquare ? $cropSize : $sourceWidth,
        $cropToSquare ? $cropSize : $sourceHeight
    )) {
        imagedestroy($canvas);
        throw new RuntimeException('تغییر اندازه تصویر ناموفق بود.');
    }

    return $canvas;
}

/**
 * Save a small JPEG, reducing quality and dimensions until it fits the limit.
 */
function saveThumbnail(string $sourcePath, string $targetPath, int $size, bool $cropToSquare): int
{
    $sourceSize = filesize($sourcePath);
    if (!is_int($sourceSize) || $sourceSize < 1 || $sourceSize > MAX_SOURCE_BYTES) {
        throw new RuntimeException('اندازه فایل اصلی معتبر نیست یا از ۲۰ مگابایت بیشتر است.');
    }

    $bytes = file_get_contents($sourcePath);
    if (!is_string($bytes) || $bytes === '') {
        throw new RuntimeException('خواندن فایل اصلی ناموفق بود.');
    }

    $source = @imagecreatefromstring($bytes);
    if (!$source instanceof GdImage) {
        throw new RuntimeException('فرمت تصویر توسط افزونه GD قابل تبدیل نیست.');
    }

    $temporaryPath = $targetPath . '.tmp';
    $qualities = [82, 72, 62, 52, 42, 32, 24];
    $sizes = array_values(array_unique([$size, max(32, $size - 8), max(24, $size - 16), 32]));

    try {
        foreach ($sizes as $currentSize) {
            $thumbnail = renderThumbnail($source, $currentSize, $cropToSquare);
            try {
                foreach ($qualities as $quality) {
                    if (!imagejpeg($thumbnail, $temporaryPath, $quality)) {
                        throw new RuntimeException('نوشتن thumbnail ناموفق بود.');
                    }

                    clearstatcache(true, $temporaryPath);
                    $outputSize = filesize($temporaryPath);
                    if (is_int($outputSize) && $outputSize > 0 && $outputSize <= MAX_THUMBNAIL_BYTES) {
                        if (!@rename($temporaryPath, $targetPath)) {
                            // Windows may refuse rename() when the destination already exists.
                            // copy() replaces the destination without deleting the valid old thumbnail first.
                            if (!@copy($temporaryPath, $targetPath)) {
                                throw new RuntimeException('جایگزینی thumbnail نهایی ناموفق بود.');
                            }
                            @unlink($temporaryPath);
                        }
                        return $outputSize;
                    }
                }
            } finally {
                imagedestroy($thumbnail);
            }
        }
    } finally {
        imagedestroy($source);
        if (is_file($temporaryPath)) {
            @unlink($temporaryPath);
        }
    }

    throw new RuntimeException('تصویر حتی پس از کاهش اندازه و کیفیت در سقف ۲۴۰۰ بایت جا نشد.');
}

/**
 * @param array<int,string> $sources
 */
function prepareSet(
    string $sourceDirectory,
    array $sources,
    string $label,
    int $size,
    bool $cropToSquare
): array {
    $targetDirectory = $sourceDirectory . DIRECTORY_SEPARATOR . 'powerbi';
    if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0770, true) && !is_dir($targetDirectory)) {
        fail('امکان ایجاد پوشه خروجی برای ' . $label . ' وجود ندارد: ' . $targetDirectory);
    }
    if (!is_writable($targetDirectory)) {
        fail('پوشه خروجی ' . $targetDirectory . ' دسترسی نوشتن ندارد.');
    }

    $preparedIds = [];
    $sourceIds = array_fill_keys(array_map('intval', array_keys($sources)), true);
    $totalBytes = 0;
    $failed = [];

    foreach ($sources as $id => $sourcePath) {
        $targetPath = $targetDirectory . DIRECTORY_SEPARATOR . $id . '.jpg';
        try {
            $bytes = saveThumbnail($sourcePath, $targetPath, $size, $cropToSquare);
            $preparedIds[$id] = true;
            $totalBytes += $bytes;
            fwrite(STDOUT, 'OK ' . $label . ' ' . $id . ' (' . $bytes . ' bytes)' . PHP_EOL);
        } catch (Throwable $exception) {
            $failed[$id] = $exception->getMessage();
            fwrite(STDERR, 'FAILED ' . $label . ' ' . $id . ': ' . $exception->getMessage() . PHP_EOL);
        }
    }

    // Remove stale numeric thumbnails so deleted source images cannot remain visible.
    foreach (glob($targetDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $existing) {
        if (!is_file($existing)) {
            continue;
        }
        if (preg_match('/^([1-9][0-9]*)\.jpg$/i', basename($existing), $match)) {
            $id = (int) $match[1];
            if ($sourceIds && !isset($sourceIds[$id])) {
                @unlink($existing);
            }
        }
    }

    fwrite(STDOUT, $label . ': ' . count($preparedIds) . ' تصویر آماده، ' . count($failed) . ' خطا، مجموع ' . $totalBytes . ' بایت.' . PHP_EOL);
    return $failed;
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!extension_loaded('gd')) {
    fail('افزونه GD برای PHP فعال نیست.');
}

$staffDefault = '\\\\192.168.1.110\\storage\\staff-photos';
$rankDefault = '\\\\192.168.1.76\\Share\\Target_pic';

$staffRoot = normalizedDirectory((string) ($argv[1] ?? $staffDefault), 'پوشه تصاویر پرسنل');
$rankRoot = normalizedDirectory((string) ($argv[2] ?? $rankDefault), 'پوشه تصاویر رتبه');

$staffSources = findNumericImages($staffRoot, ['jpg', 'jpeg', 'png', 'webp'], 'تصاویر پرسنل');
$rankSources = findNumericImages($rankRoot, ['jpg', 'jpeg', 'png', 'webp', 'bmp', 'gif'], 'تصاویر رتبه');

$staffFailures = prepareSet($staffRoot, $staffSources, 'پرسنل', 64, true);
$rankFailures = prepareSet($rankRoot, $rankSources, 'رتبه', 40, false);

if ($staffFailures || $rankFailures) {
    exit(1);
}

fwrite(STDOUT, 'آماده‌سازی تصاویر BI کامل شد. اکنون مدل Power BI را Refresh کنید.' . PHP_EOL);

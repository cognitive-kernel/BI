<?php
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
require_once BASE_PATH . '/app/helpers.php';

/**
 * Generate compact rank thumbnails from the same original files served by public/photo.php.
 *
 * @return array{created:int,failed:array<int,string>,directory:string}
 */
function generate_powerbi_rank_thumbnails(string $sourceDirectory): array
{
    $root = realpath($sourceDirectory);
    if ($root === false || !is_dir($root) || !is_readable($root)) {
        throw new RuntimeException("پوشه تصاویر رتبه قابل خواندن نیست: {$sourceDirectory}");
    }

    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $rankFiles = [];
    foreach (glob($root . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }

        $name = basename($file);
        $dot = strpos($name, '.');
        if ($dot === false) {
            continue;
        }

        $rankText = substr($name, 0, $dot);
        if ($rankText === '' || !ctype_digit($rankText)) {
            continue;
        }

        $rank = (int) $rankText;
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($rank < 1 || $rank > 9999 ||
            !str_starts_with($name, (string) $rank . '.') ||
            !in_array($extension, $allowed, true)) {
            continue;
        }

        // glob() is sorted, matching the first supported file selected by photo.php.
        $rankFiles[$rank][] = $file;
    }

    if (!$rankFiles) {
        throw new RuntimeException('فایل تصویر رتبه با نام شماره‌دار در پوشه پیدا نشد.');
    }

    ksort($rankFiles, SORT_NUMERIC);
    $outputDirectory = $root . DIRECTORY_SEPARATOR . 'powerbi';
    if (!is_dir($outputDirectory) &&
        !mkdir($outputDirectory, 0770, true) &&
        !is_dir($outputDirectory)) {
        throw new RuntimeException('امکان ایجاد پوشه powerbi برای تصاویر کوچک وجود ندارد.');
    }
    if (!is_writable($outputDirectory)) {
        throw new RuntimeException('پوشه powerbi برای تصاویر کوچک دسترسی نوشتن ندارد.');
    }

    $created = 0;
    $failed = [];
    foreach ($rankFiles as $rank => $candidates) {
        $target = $outputDirectory . DIRECTORY_SEPARATOR . $rank . '.jpg';
        $lastError = '';
        $saved = false;

        foreach ($candidates as $candidate) {
            try {
                create_powerbi_photo_thumbnail($candidate, $target, 2400);
                $saved = true;
                break;
            } catch (Throwable $exception) {
                $lastError = $exception->getMessage();
            }
        }

        if ($saved) {
            $created++;
        } else {
            if (is_file($target)) {
                @unlink($target);
            }
            $failed[(int) $rank] = $lastError !== '' ? $lastError : 'خواندن تصویر ناموفق بود.';
        }
    }

    foreach (glob($outputDirectory . DIRECTORY_SEPARATOR . '*.jpg') ?: [] as $existing) {
        $existingRank = (int) pathinfo($existing, PATHINFO_FILENAME);
        if ($existingRank > 0 && !array_key_exists($existingRank, $rankFiles) && is_file($existing)) {
            @unlink($existing);
        }
    }

    return [
        'created' => $created,
        'failed' => $failed,
        'directory' => $outputDirectory,
    ];
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $sourceDirectory = trim((string) ($argv[1] ?? ''));
    if ($sourceDirectory === '') {
        $sourceDirectory = trim((string) getenv('TARGET_PICTURES'));
    }
    if ($sourceDirectory === '') {
        fwrite(STDERR, "مسیر پوشه Target_pic را به‌عنوان آرگومان اول وارد کنید.\n");
        exit(2);
    }

    try {
        $result = generate_powerbi_rank_thumbnails($sourceDirectory);
        echo "تصاویر کوچک رتبه ساخته‌شده: {$result['created']}\n";
        echo "مسیر خروجی: {$result['directory']}\n";
        foreach ($result['failed'] as $rank => $message) {
            fwrite(STDERR, "FAILED {$rank}: {$message}\n");
        }
        exit($result['failed'] ? 1 : 0);
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage() . "\n");
        exit(1);
    }
}

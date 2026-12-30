<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$expectedToken = (string) envv('POWERBI_IMAGE_TOKEN', '');
$providedToken = (string) ($_GET['token'] ?? '');
if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    http_response_code(404);
    exit;
}
if (!extension_loaded('gd')) {
    http_response_code(503);
    exit;
}

$sellerId = filter_var($_GET['seller_id'] ?? null, FILTER_VALIDATE_INT);
$rank = filter_var($_GET['rank'] ?? null, FILTER_VALIDATE_INT);
if ($sellerId === false || $sellerId === null || $sellerId < 1 || $rank === false || $rank === null || $rank < 0 || $rank > 9999) {
    http_response_code(404);
    exit;
}

$insideDirectory = static function (string $file, string $directory): bool {
    $realFile = realpath($file);
    $realDirectory = realpath($directory);
    if ($realFile === false || $realDirectory === false) return false;
    $prefix = rtrim($realDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    return str_starts_with(strtolower($realFile), strtolower($prefix));
};

$staffFile = null;
$staffRoot = BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'staff-photos';
$photoQuery = $pdo->prepare('SELECT photo_path FROM staff_photos WHERE seller_id=? LIMIT 1');
$photoQuery->execute([$sellerId]);
$relativePath = (string) ($photoQuery->fetchColumn() ?: '');
if ($relativePath !== '') {
    $candidate = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
    $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) && $insideDirectory($candidate, $staffRoot)) {
        $staffFile = realpath($candidate) ?: null;
    }
}

$rankFile = null;
if ($rank > 0) {
    $rankRoot = (string) envv('TARGET_PICTURES', '\\\\192.168.1.76\\Share\\Target_pic');
    $realRankRoot = $rankRoot !== '' ? realpath($rankRoot) : false;
    if ($realRankRoot !== false && is_dir($realRankRoot) && is_readable($realRankRoot)) {
        foreach (glob($realRankRoot . DIRECTORY_SEPARATOR . $rank . '.*') ?: [] as $candidate) {
            $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true) &&
                $insideDirectory($candidate, $realRankRoot)) {
                $rankFile = realpath($candidate) ?: null;
                if ($rankFile !== null) break;
            }
        }
    }
}

$loadImage = static function (?string $path): ?GdImage {
    if ($path === null || !is_file($path) || !is_readable($path)) return null;
    $size = filesize($path);
    if (!is_int($size) || $size < 1 || $size > 20 * 1024 * 1024) return null;
    $bytes = file_get_contents($path);
    if (!is_string($bytes) || $bytes === '') return null;
    $image = @imagecreatefromstring($bytes);
    return $image instanceof GdImage ? $image : null;
};

$canvas = imagecreatetruecolor(112, 112);
imagealphablending($canvas, false);
imagesavealpha($canvas, true);
$transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
imagefill($canvas, 0, 0, $transparent);
imagealphablending($canvas, true);

$shadow = imagecolorallocatealpha($canvas, 8, 24, 50, 88);
$white = imagecolorallocate($canvas, 255, 255, 255);
imagefilledellipse($canvas, 45, 44, 82, 82, $shadow);
imagefilledellipse($canvas, 44, 42, 80, 80, $white);

$staffImage = $loadImage($staffFile);
$avatar = imagecreatetruecolor(76, 76);
imagealphablending($avatar, false);
imagesavealpha($avatar, true);
imagefill($avatar, 0, 0, imagecolorallocatealpha($avatar, 0, 0, 0, 127));

if ($staffImage instanceof GdImage) {
    $sourceWidth = imagesx($staffImage);
    $sourceHeight = imagesy($staffImage);
    $cropSize = min($sourceWidth, $sourceHeight);
    $sourceX = (int) floor(($sourceWidth - $cropSize) / 2);
    $sourceY = (int) floor(($sourceHeight - $cropSize) / 2);
    imagecopyresampled($avatar, $staffImage, 0, 0, $sourceX, $sourceY, 76, 76, $cropSize, $cropSize);
    imagedestroy($staffImage);
    $transparentPixel = imagecolorallocatealpha($avatar, 0, 0, 0, 127);
    for ($y = 0; $y < 76; $y++) {
        for ($x = 0; $x < 76; $x++) {
            $dx = $x - 37.5;
            $dy = $y - 37.5;
            if (($dx * $dx) + ($dy * $dy) > 37.5 * 37.5) imagesetpixel($avatar, $x, $y, $transparentPixel);
        }
    }
} else {
    $placeholder = imagecolorallocate($avatar, 217, 232, 251);
    $person = imagecolorallocate($avatar, 92, 123, 165);
    imagealphablending($avatar, true);
    imagefilledellipse($avatar, 38, 38, 76, 76, $placeholder);
    imagefilledellipse($avatar, 38, 27, 21, 21, $person);
    imagefilledellipse($avatar, 38, 68, 42, 31, $person);
}
imagealphablending($canvas, true);
imagecopy($canvas, $avatar, 6, 4, 0, 0, 76, 76);
imagedestroy($avatar);
imageellipse($canvas, 44, 42, 80, 80, $white);

$badgeImage = $loadImage($rankFile);
$badgeBackground = imagecolorallocate($canvas, 255, 255, 255);
imagefilledellipse($canvas, 86, 84, 44, 44, $badgeBackground);
if ($badgeImage instanceof GdImage) {
    $sourceWidth = imagesx($badgeImage);
    $sourceHeight = imagesy($badgeImage);
    $scale = min(40 / max(1, $sourceWidth), 40 / max(1, $sourceHeight));
    $width = max(1, (int) round($sourceWidth * $scale));
    $height = max(1, (int) round($sourceHeight * $scale));
    $badge = imagecreatetruecolor(40, 40);
    imagealphablending($badge, false);
    imagesavealpha($badge, true);
    imagefill($badge, 0, 0, imagecolorallocatealpha($badge, 0, 0, 0, 127));
    imagecopyresampled($badge, $badgeImage, (int) floor((40 - $width) / 2), (int) floor((40 - $height) / 2), 0, 0, $width, $height, $sourceWidth, $sourceHeight);
    imagealphablending($canvas, true);
    imagecopy($canvas, $badge, 66, 64, 0, 0, 40, 40);
    imagedestroy($badge);
    imagedestroy($badgeImage);
} elseif ($rank > 0) {
    $medal = $rank === 1 ? imagecolorallocate($canvas, 234, 203, 104)
        : ($rank === 2 ? imagecolorallocate($canvas, 184, 197, 213) : imagecolorallocate($canvas, 239, 165, 120));
    imagefilledellipse($canvas, 86, 84, 38, 38, $medal);
    $ink = imagecolorallocate($canvas, 65, 48, 25);
    imagestring($canvas, 3, 82, 79, (string) $rank, $ink);
} else {
    imagefilledellipse($canvas, 86, 84, 38, 38, imagecolorallocate($canvas, 226, 234, 245));
}

ob_start();
imagepng($canvas, null, 6);
$png = ob_get_clean();
imagedestroy($canvas);
if (!is_string($png) || $png === '') {
    http_response_code(500);
    exit;
}

header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('Content-Length: ' . (string) strlen($png));
echo $png;

<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/helpers.php';

$employeePhotosTmdl = file_get_contents(dirname(__DIR__) . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/EmployeePhotos.tmdl') ?: '';
if (!str_contains($employeePhotosTmdl, 'ThumbnailRoot = Root & Character.FromNumber(92) & "powerbi"') ||
    !str_contains($employeePhotosTmdl, 'File.Contents(ThumbnailRoot & Character.FromNumber(92)') ||
    !str_contains($employeePhotosTmdl, 'data:image/jpeg;base64,')) {
    fwrite(STDERR, "EmployeePhotos must import the generated compact thumbnails.\\n");
    exit(1);
}

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD extension is required for thumbnail tests.\n");
    exit(1);
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bi-photo-test-' . bin2hex(random_bytes(6));
$source = $directory . DIRECTORY_SEPARATOR . 'source.jpg';
$target = $directory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . '42.jpg';

try {
    if (!mkdir($directory, 0770, true)) {
        throw new RuntimeException('Cannot create temporary test directory.');
    }

    $image = imagecreatetruecolor(480, 320);
    if (!$image instanceof GdImage) {
        throw new RuntimeException('Cannot create the source test image.');
    }

    for ($y = 0; $y < 320; $y += 1) {
        for ($x = 0; $x < 480; $x += 1) {
            $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagesetpixel($image, $x, $y, $color);
        }
    }

    if (!imagejpeg($image, $source, 92)) {
        throw new RuntimeException('Cannot write the source test image.');
    }
    imagedestroy($image);

    create_powerbi_photo_thumbnail($source, $target, 2400);
    $info = getimagesize($target);
    $bytes = filesize($target);

    if (!is_array($info) || ($info['mime'] ?? null) !== 'image/jpeg') {
        throw new RuntimeException('Thumbnail output is not a JPEG image.');
    }
    if ((int) $info[0] > 64 || (int) $info[1] > 64) {
        throw new RuntimeException('Thumbnail dimensions exceed 64x64.');
    }
    if (!is_int($bytes) || $bytes <= 0 || $bytes > 2400) {
        throw new RuntimeException('Thumbnail exceeds the 2.4 KB memory limit.');
    }

    echo "Power BI photo thumbnail tests passed: JPEG dimensions {$info[0]}x{$info[1]}, {$bytes} bytes.\n";
} finally {
    foreach (glob($directory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file)) @unlink($file);
    }
    @rmdir($directory . DIRECTORY_SEPARATOR . 'powerbi');
    @unlink($source);
    @rmdir($directory);
}

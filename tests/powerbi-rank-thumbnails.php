<?php
declare(strict_types=1);

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD extension is required for rank thumbnail tests.\n");
    exit(1);
}

$root = dirname(__DIR__);
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bi-rank-test-' . bin2hex(random_bytes(6));
$source = $directory . DIRECTORY_SEPARATOR . '1.png';
$nonNumeric = $directory . DIRECTORY_SEPARATOR . 'badge.png';
$target = $directory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . '1.jpg';
$process = null;

try {
    if (!mkdir($directory, 0770, true)) {
        throw new RuntimeException('Cannot create temporary rank-image directory.');
    }

    $image = imagecreatetruecolor(320, 320);
    if (!$image instanceof GdImage) {
        throw new RuntimeException('Cannot create the rank test image.');
    }
    $gold = imagecolorallocate($image, 232, 190, 75);
    imagefill($image, 0, 0, $gold);
    if (!imagepng($image, $source) || !imagepng($image, $nonNumeric)) {
        throw new RuntimeException('Cannot write rank test images.');
    }
    imagedestroy($image);

    $command = [PHP_BINARY, $root . '/tools/generate-powerbi-rank-thumbnails.php', $directory];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start the rank thumbnail utility.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $process = null;

    if ($exitCode !== 0) {
        throw new RuntimeException('Rank thumbnail utility failed: ' . trim((string) $stderr . ' ' . (string) $stdout));
    }
    $info = getimagesize($target);
    $bytes = filesize($target);
    if (!is_array($info) || ($info['mime'] ?? null) !== 'image/jpeg') {
        throw new RuntimeException('Rank thumbnail output is not JPEG.');
    }
    if ((int) $info[0] > 64 || (int) $info[1] > 64 || !is_int($bytes) || $bytes <= 0 || $bytes > 2400) {
        throw new RuntimeException('Rank thumbnail dimensions or size exceed the Power BI limits.');
    }
    if (is_file($directory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . 'badge.jpg')) {
        throw new RuntimeException('A non-numeric image filename must not be treated as a rank.');
    }

    echo "Power BI rank thumbnail tests passed: JPEG dimensions {$info[0]}x{$info[1]}, {$bytes} bytes.\n";
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    foreach (glob($directory . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file)) @unlink($file);
    }
    @rmdir($directory . DIRECTORY_SEPARATOR . 'powerbi');
    @unlink($source);
    @unlink($nonNumeric);
    @rmdir($directory);
}

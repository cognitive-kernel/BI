<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_login();

$rank = filter_input(INPUT_GET, 'rank', FILTER_VALIDATE_INT);
if (!$rank || $rank < 1 || $rank > 9999) {
    http_response_code(404);
    exit;
}

$directory = (string) envv('TARGET_PICTURES', '');
$realDirectory = $directory !== '' ? realpath($directory) : false;
if ($realDirectory === false || !is_dir($realDirectory) || !is_readable($realDirectory)) {
    http_response_code(404);
    exit;
}

$matches = glob($realDirectory . DIRECTORY_SEPARATOR . $rank . '.*') ?: [];
$allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
foreach ($matches as $candidate) {
    $realFile = realpath($candidate);
    $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    if ($realFile === false || !str_starts_with($realFile, $realDirectory . DIRECTORY_SEPARATOR) || !isset($allowed[$extension]) || !is_file($realFile) || !is_readable($realFile)) {
        continue;
    }
    header('Content-Type: ' . $allowed[$extension]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    header('Content-Length: ' . (string) filesize($realFile));
    readfile($realFile);
    exit;
}

http_response_code(404);

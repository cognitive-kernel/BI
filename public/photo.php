<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_login();

$sellerId = filter_input(INPUT_GET, 'seller_id', FILTER_VALIDATE_INT);
if ($sellerId !== false && $sellerId !== null) {
    if ($sellerId < 1) { http_response_code(404); exit; }
    $photoQuery = $pdo->prepare('SELECT photo_path FROM staff_photos WHERE seller_id=?');
    $photoQuery->execute([$sellerId]);
    $relativePath = (string) ($photoQuery->fetchColumn() ?: '');
    $storageRoot = realpath(BASE_PATH . '/storage/staff-photos');
    $realFile = $relativePath !== '' ? realpath(BASE_PATH . '/' . $relativePath) : false;
    $allowedStaff = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
    if ($storageRoot === false || $realFile === false || !str_starts_with($realFile, $storageRoot . DIRECTORY_SEPARATOR) || !isset($allowedStaff[$extension]) || !is_file($realFile) || !is_readable($realFile)) {
        http_response_code(404); exit;
    }
    header('Content-Type: ' . $allowedStaff[$extension]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    header('Content-Length: ' . (string) filesize($realFile));
    readfile($realFile);
    exit;
}

$rank = filter_input(INPUT_GET, 'rank', FILTER_VALIDATE_INT);
if (!$rank || $rank < 1 || $rank > 9999) {
    http_response_code(404);
    exit;
}

$directory = (string) envv('TARGET_PICTURES', '\\\\192.168.1.76\\Share\\Target_pic');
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

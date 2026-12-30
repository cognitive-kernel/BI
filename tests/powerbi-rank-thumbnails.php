<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$metrics = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl') ?: '';
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl') ?: '';
$employeePhotos = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/EmployeePhotos.tmdl') ?: '';
$rankImages = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImageAssets.tmdl') ?: '';
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl') ?: '';
$rankTool = file_get_contents($root . '/tools/generate-powerbi-rank-thumbnails.php') ?: '';
$webPhotoEndpoint = file_get_contents($root . '/public/photo.php') ?: '';

$checks = [
    'rank image model reads compact thumbnails from the generated Power BI folder' =>
        str_contains($rankImages, 'ThumbnailRoot = Root & Character.FromNumber(92) & "powerbi"') &&
        str_contains($rankImages, 'Folder.Contents(ThumbnailRoot)') &&
        str_contains($rankImages, 'Binary.Buffer([Content])') &&
        str_contains($rankImages, 'data:image/jpeg;base64,') &&
        str_contains($rankImages, 'Text.From([RankNumber], "en-US") & ".jpg"') &&
        !str_contains($rankImages, '[Folder Path]'),
    'rank thumbnail generator accepts the same original formats as the Web endpoint' =>
        str_contains($rankTool, "['jpg', 'jpeg', 'png', 'gif', 'webp']") &&
        str_contains($webPhotoEndpoint, "'jpg' => 'image/jpeg'") &&
        str_contains($webPhotoEndpoint, "'gif' => 'image/gif'") &&
        str_contains($webPhotoEndpoint, "'webp' => 'image/webp'"),
    'rank thumbnails stay below the Power BI text-column size limit' =>
        str_contains($rankTool, 'create_powerbi_photo_thumbnail($candidate, $target, 2400)') &&
        str_contains($rankTool, "DIRECTORY_SEPARATOR . 'powerbi'"),
    'employee portrait uses the seller ID and the Web photo_path mapping' =>
        str_contains($metrics, 'LOOKUPVALUE(EmployeePhotos[PhotoUrl], EmployeePhotos[Seller_ID], SellerId)') &&
        str_contains($employeePhotos, 'FROM staff_photos WHERE photo_path IS NOT NULL') &&
        str_contains($employeePhotos, 'PhotoPath') &&
        str_contains($metrics, 'SafePhotoDataUri'),
    'rank badge maps the calculated SKIP rank to the matching thumbnail number' =>
        str_contains($metrics, 'LOOKUPVALUE(RankImageAssets[ImageDataUri], RankImageAssets[RankNumber], RankNo)') &&
        str_contains($metrics, 'SafeRankImageDataUri') &&
        str_contains($metrics, 'RANKX(People, CALCULATE([فروش خالص], REMOVEFILTERS(StaffAssignments[DisplaySide])), , DESC, SKIP)') &&
        str_contains($metrics, "measure 'موقعیت پرسنل برای چیدمان'"),
    'employee photo loading uses generated thumbnails from the same Web photo_path mapping' =>
        str_contains($employeePhotos, 'ThumbnailRoot = Root & Character.FromNumber(92) & "powerbi"') &&
        str_contains($employeePhotos, 'File.Contents(ThumbnailRoot & Character.FromNumber(92)') &&
        str_contains($employeePhotos, 'data:image/jpeg;base64,') &&
        !str_contains($employeePhotos, 'File.Contents(Root & Character.FromNumber(92)'),
    'image loading does not depend on a Web endpoint token' =>
        !str_contains($staff, 'PowerBIImageToken') &&
        !str_contains($expressions, 'PowerBIImageToken') &&
        !str_contains($metrics, 'SafeImageUrl'),
];
foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}

require_once $root . '/tools/generate-powerbi-rank-thumbnails.php';
$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bi-rank-thumbnails-' . bin2hex(random_bytes(6));
if (!mkdir($tempRoot, 0770, true)) {
    fwrite(STDERR, "FAILED: create temporary rank image directory\n");
    exit(1);
}
$sourceImage = imagecreatetruecolor(96, 64);
$background = imagecolorallocate($sourceImage, 230, 180, 70);
imagefill($sourceImage, 0, 0, $background);
$sourcePath = $tempRoot . DIRECTORY_SEPARATOR . '1.original.png';
$imageSaved = imagepng($sourceImage, $sourcePath);
imagedestroy($sourceImage);
$result = $imageSaved ? generate_powerbi_rank_thumbnails($tempRoot) : ['created' => 0, 'failed' => [1 => 'PNG generation failed']];
$thumbnailPath = $tempRoot . DIRECTORY_SEPARATOR . 'powerbi' . DIRECTORY_SEPARATOR . '1.jpg';
$thumbnailPassed = $result['created'] === 1 && is_file($thumbnailPath) && filesize($thumbnailPath) <= 2400;
if (is_file($thumbnailPath)) unlink($thumbnailPath);
if (is_file($sourcePath)) unlink($sourcePath);
if (is_dir($tempRoot . DIRECTORY_SEPARATOR . 'powerbi')) rmdir($tempRoot . DIRECTORY_SEPARATOR . 'powerbi');
rmdir($tempRoot);
if (!$thumbnailPassed) {
    fwrite(STDERR, "FAILED: rank thumbnail generation produces a JPEG no larger than 2.4 KB\n");
    exit(1);
}

echo "Power BI rank image tests passed: " . count($checks) . " static checks and thumbnail generation.\n";

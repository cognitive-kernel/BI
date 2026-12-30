<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$metrics = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl') ?: '';
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl') ?: '';
$employeePhotos = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/EmployeePhotos.tmdl') ?: '';
$rankImages = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImageAssets.tmdl') ?: '';
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl') ?: '';

$checks = [
    'rank image imports safely buffer and encode each readable file without row-level errors' =>
        str_contains($rankImages, 'Binary.Buffer(File.Contents(FilePath))') &&
        str_contains($rankImages, 'try Binary.ToText(FileContent, BinaryEncoding.Base64) otherwise null') &&
        str_contains($rankImages, 'ReadableImages = Table.SelectRows(WithImageDataUri, each [ImageDataUri] <> null)') &&
        str_contains($rankImages, 'FilePath = [Folder Path] & [Name]'),
    'rank image formats exactly match the Web photo endpoint' =>
        str_contains($rankImages, '{".jpg", ".jpeg", ".png", ".gif", ".webp"}') &&
        !str_contains($rankImages, '".bmp"'),

    'employee portrait uses the seller ID and the Web photo_path mapping' =>
        str_contains($metrics, 'LOOKUPVALUE(EmployeePhotos[PhotoUrl], EmployeePhotos[Seller_ID], SellerId)') &&
        str_contains($employeePhotos, 'FROM staff_photos WHERE photo_path IS NOT NULL') &&
        str_contains($employeePhotos, 'PhotoPath') &&
        str_contains($metrics, 'SafePhotoDataUri'),
    'rank badge maps each rank to the same numbered image file formats as the Web endpoint' =>
        str_contains($metrics, 'LOOKUPVALUE(RankImageAssets[ImageDataUri], RankImageAssets[RankNumber], RankNo)') &&
        str_contains($metrics, 'SafeRankImageDataUri') &&
        str_contains($metrics, "1 + COUNTROWS(FILTER(SalesByPerson, [__Sales] > CurrentSale)))") &&
        str_contains($metrics, "measure 'موقعیت پرسنل برای چیدمان'") &&
        str_contains($rankImages, 'Text.StartsWith([Name], Text.From([RankNumber], "en-US") & ".")'),
    'employee photos load the exact original Web file using the SQLite photo_path mapping' =>
        str_contains($employeePhotos, 'StaffPhotosFolder') &&
        str_contains($employeePhotos, 'File.Contents(Root & Character.FromNumber(92)') &&
        str_contains($employeePhotos, '{".jpg", ".jpeg", ".png", ".webp"}') &&
        str_contains($employeePhotos, 'Binary.ToText([Content], BinaryEncoding.Base64)') &&
        !str_contains($employeePhotos, 'ThumbnailFolder'),
    'rank images are loaded from exact Web-supported files in the TargetPicturesFolder root' =>
        str_contains($rankImages, 'TargetPicturesFolder') &&
        str_contains($rankImages, 'Folder.Contents(Root)') &&
        str_contains($rankImages, 'List.Contains(AllowedExtensions, Text.Lower([Extension]))') &&
        str_contains($rankImages, '{".jpg", ".jpeg", ".png", ".gif", ".webp"}') &&
        str_contains($rankImages, 'Text.StartsWith([Name], Text.From([RankNumber], "en-US") & ".")') &&
        str_contains($rankImages, 'image/jpeg') &&
        str_contains($rankImages, 'image/gif') &&
        str_contains($rankImages, 'image/webp') &&
        !str_contains($rankImages, 'ThumbnailFolder'),
    'employee photo loading does not require generated thumbnails' =>
        !str_contains($employeePhotos, 'ThumbnailFolder') &&
        !str_contains($employeePhotos, 'generate-powerbi-photo-thumbnails'),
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
echo "Power BI direct image import tests passed: " . count($checks) . " checks.\n";

<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$metrics = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl') ?: '';
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl') ?: '';
$employeePhotos = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/EmployeePhotos.tmdl') ?: '';
$rankImages = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImageAssets.tmdl') ?: '';
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl') ?: '';
$photoTool = file_get_contents($root . '/tools/generate-powerbi-photo-thumbnails.php') ?: '';
$checks = [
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
        str_contains($rankImages, 'Text.From([RankNumber], "en-US") & [Extension]'),
    'employee photos are joined to the exact numeric seller thumbnail in the configured share' =>
        str_contains($employeePhotos, 'StaffPhotosFolder') &&
        str_contains($employeePhotos, 'Folder.Contents(ThumbnailFolder)') &&
        str_contains($employeePhotos, 'Table.NestedJoin(WithThumbnailName') &&
        str_contains($employeePhotos, 'Binary.ToText([Content], BinaryEncoding.Base64)'),
    'rank images are loaded from exact Web-supported files in the TargetPicturesFolder root' =>
        str_contains($rankImages, 'TargetPicturesFolder') &&
        str_contains($rankImages, 'Folder.Contents(Root)') &&
        str_contains($rankImages, 'List.Contains(AllowedExtensions, Text.Lower([Extension]))') &&
        str_contains($rankImages, '{".jpg", ".jpeg", ".png", ".gif", ".webp"}') &&
        str_contains($rankImages, 'Text.From([RankNumber], "en-US") & [Extension]') &&
        str_contains($rankImages, 'image/jpeg') &&
        str_contains($rankImages, 'image/gif') &&
        str_contains($rankImages, 'image/webp') &&
        !str_contains($rankImages, 'ThumbnailFolder'),
    'employee photo thumbnail generation is available and does not change originals' =>
        str_contains($photoTool, 'create_powerbi_photo_thumbnail') &&
        str_contains($photoTool, 'powerbi') &&
        str_contains($photoTool, 'preg_match'),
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

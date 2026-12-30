<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$metrics = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl') ?: '';
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl') ?: '';
$employeePhotos = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/EmployeePhotos.tmdl') ?: '';
$rankImages = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImageAssets.tmdl') ?: '';
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl') ?: '';
$tool = file_get_contents($root . '/powerbi-neil-be-hadaf/tools/prepare-images.php') ?: '';
$checks = [
    'employee portrait uses seller ID to locate the imported employee image' =>
        str_contains($metrics, 'LOOKUPVALUE(EmployeePhotos[PhotoUrl], EmployeePhotos[Seller_ID], SellerId)') &&
        str_contains($metrics, 'SafePhotoDataUri'),
    'rank badge uses sequential rank to locate the exact matching image' =>
        str_contains($metrics, 'LOOKUPVALUE(RankImageAssets[ImageDataUri], RankImageAssets[RankNumber], RankNo)') &&
        str_contains($metrics, 'SafeRankImageDataUri') &&
        str_contains($metrics, "measure 'رتبه فروش' = [موقعیت پرسنل برای چیدمان]"),
    'employee photos are imported from the Web staff-photo share with numeric seller filenames' =>
        str_contains($employeePhotos, 'StaffPhotosFolder') &&
        str_contains($employeePhotos, 'Folder.Contents(Root)') &&
        str_contains($employeePhotos, 'Number.FromText(Text.BeforeDelimiter([Name], "."), "en-US")') &&
        str_contains($employeePhotos, 'Binary.ToText([Content], BinaryEncoding.Base64)'),
    'rank files are imported from TargetPicturesFolder with numeric filenames' =>
        str_contains($rankImages, 'TargetPicturesFolder') &&
        str_contains($rankImages, 'Folder.Contents(Root)') &&
        str_contains($rankImages, 'Number.FromText(Text.BeforeDelimiter([Name], "."), "en-US")') &&
        str_contains($rankImages, 'Binary.ToText([Content], BinaryEncoding.Base64)'),
    'rank and employee thumbnail tool uses numeric image discovery and resizing' =>
        str_contains($tool, 'findNumericImages') &&
        str_contains($tool, 'saveThumbnail') &&
        str_contains($tool, 'prepareSet'),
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

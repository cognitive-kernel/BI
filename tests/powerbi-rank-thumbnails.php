<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$metrics = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl') ?: '';
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl') ?: '';
$endpoint = file_get_contents($root . '/public/powerbi-image.php') ?: '';
$checks = [
    'BI card calls the same authenticated image endpoint used by Web' =>
        str_contains($metrics, 'SafeImageUrl') &&
        str_contains($metrics, 'href=\'" & SafeImageUrl & "\'') &&
        str_contains($staff, 'PowerBIImageBaseUrl') &&
        str_contains($staff, 'PowerBIImageToken'),
    'BI image URL contains the current seller ID and actual rank' =>
        str_contains($metrics, 'seller_id=') &&
        str_contains($metrics, '&rank='),
    'Web endpoint reads employee image mapping from the same SQLite table as Web reports' =>
        str_contains($endpoint, 'SELECT photo_path FROM staff_photos WHERE seller_id=?'),
    'Web endpoint reads exact rank files from Target_pic using the rank number' =>
        str_contains($endpoint, "glob(\$realRankRoot . DIRECTORY_SEPARATOR . \$rank . '.*')") &&
        str_contains($endpoint, "envv('TARGET_PICTURES'"),
    'rank image is resized to fit the 40x40 Web badge frame' =>
        str_contains($endpoint, '40 / max(1, $sourceWidth)') &&
        str_contains($endpoint, '40 / max(1, $sourceHeight)') &&
        str_contains($endpoint, 'imagecopyresampled($badge'),
    'BI card no longer embeds large local image binaries inside SVG' =>
        !str_contains($metrics, 'EmployeePhotos[PhotoUrl]') &&
        !str_contains($metrics, 'RankImageAssets[ImageDataUri]') &&
        !str_contains($metrics, 'Binary.ToText'),
];
foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}
echo "Power BI Web-image integration tests passed: " . count($checks) . " checks.\n";

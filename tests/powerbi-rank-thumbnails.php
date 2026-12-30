<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$rankModel = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImages.tmdl');
$rankTool = file_get_contents($root . '/tools/generate-powerbi-rank-thumbnails.php');
$imageEndpoint = file_get_contents($root . '/public/powerbi-image.php');

$checks = [
    'rank metadata is read from the exact TargetPicturesFolder root' =>
        str_contains($rankModel, 'Folder.Contents(TargetPicturesFolder)') &&
        !str_contains($rankModel, 'Folder.Files(TargetPicturesFolder)'),
    'rank image names are mapped from their numeric filename stem' =>
        str_contains($rankModel, 'Text.BeforeDelimiter([Name], ".")'),
    'rank metadata accepts the supported image extensions' =>
        str_contains($rankModel, 'List.Contains({".jpg", ".jpeg", ".png", ".webp", ".bmp", ".gif"}'),
    'rank metadata contains only distinct numeric rank values' =>
        str_contains($rankModel, 'ValidRanks = Table.SelectRows(WithRank, each [RankNumber] <> null and [RankNumber] > 0)') &&
        str_contains($rankModel, 'Result = Table.Distinct(Table.SelectColumns(ValidRanks, {"RankNumber"}))') &&
        !str_contains($rankModel, 'ImageDataUri') &&
        !str_contains($rankModel, 'Binary.ToText'),
    'rank image endpoint loads the matching numeric file from the exact share' =>
        str_contains($imageEndpoint, "glob(\$realRankRoot . DIRECTORY_SEPARATOR . \$rank . '.*')") &&
        str_contains($imageEndpoint, "envv('TARGET_PICTURES'") &&
        str_contains($imageEndpoint, '$insideDirectory($candidate, $realRankRoot)'),
    'rank image endpoint limits source files and resizes them before output' =>
        str_contains($imageEndpoint, '20 * 1024 * 1024') &&
        str_contains($imageEndpoint, 'imagecopyresampled($badge') &&
        str_contains($imageEndpoint, 'imagepng($canvas, null, 6)'),
    'rank images do not require a generated powerbi directory' =>
        !str_contains($rankModel, 'ThumbnailFolder') &&
        !str_contains($rankModel, 'powerbi') &&
        !str_contains($rankTool, "DIRECTORY_SEPARATOR . 'powerbi'"),
    'legacy rank thumbnail tool cannot create files or directories' =>
        !str_contains($rankTool, 'create_powerbi_photo_thumbnail(') &&
        !str_contains($rankTool, 'mkdir('),

];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}

echo "Power BI direct rank-image source tests passed: " . count($checks) . " checks.\n";

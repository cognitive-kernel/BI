<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$rankModel = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImages.tmdl');
$rankTool = file_get_contents($root . '/tools/generate-powerbi-rank-thumbnails.php');

$checks = [
    'rank images are read directly from the configured TargetPicturesFolder' =>
        str_contains($rankModel, 'Folder.Files(TargetPicturesFolder)'),
    'rank image names are mapped from their numeric filename stem' =>
        str_contains($rankModel, 'Text.BeforeDelimiter([Name], ".")'),
    'rank image MIME type is preserved when creating the data URI' =>
        str_contains($rankModel, 'data:" & [MimeType] & ";base64,'),
    'oversized rank images are filtered before Base64 conversion' =>
        str_contains($rankModel, 'SizeLimited = Table.SelectRows(ValidRanks') &&
        str_contains($rankModel, 'Binary.Length([Content]) <= 900') &&
        strpos($rankModel, 'SizeLimited = Table.SelectRows') < strpos($rankModel, 'WithImageUri = Table.AddColumn'),
    'rank images do not require a generated powerbi directory' =>
        !str_contains($rankModel, 'ThumbnailFolder') &&
        str_contains($rankModel, 'TargetPicturesFolder') &&
        !str_contains($rankModel, 'TargetPicturesFolder & Character.FromNumber(92) & "powerbi"'),
    'legacy rank thumbnail tool cannot create files or directories' =>
        !str_contains($rankTool, 'create_powerbi_photo_thumbnail(') &&
        !str_contains($rankTool, 'mkdir(') &&
        !str_contains($rankTool, "DIRECTORY_SEPARATOR . 'powerbi'") &&
        !str_contains($rankTool, 'mkdir('),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}

echo "Power BI direct rank-image source tests passed: " . count($checks) . " checks.\n";

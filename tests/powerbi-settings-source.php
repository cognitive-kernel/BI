<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl');
$settings = file_get_contents($root . '/public/settings.php');
$helpers = file_get_contents($root . '/app/helpers.php');
$rankImages = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImages.tmdl');
$overrides = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/TargetOverrides.tmdl');
$measures = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl');
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl');
$relationships = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/relationships.tmdl');
$imageEndpoint = file_get_contents($root . '/public/powerbi-image.php');
$storePage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/page.json');
$projectPage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/project/page.json');


$storeMonthSlicer = json_decode(file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/visuals/20000000000000000007/visual.json'), true);
$storeMonthProjections = $storeMonthSlicer['visual']['query']['queryState']['Values']['projections'] ?? [];
$projectMonthSlicer = json_decode(file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/project/visuals/30000000000000000007/visual.json'), true);
$projectMonthProjections = $projectMonthSlicer['visual']['query']['queryState']['Values']['projections'] ?? [];
$dateTable = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/Dim_Date.tmdl');

$checks = [
    'Power BI reads staff assignments from Web SQLite' => str_contains($staff, 'FROM report_staff AS rs'),
    'Power BI staff assignments expose the authenticated LAN image URL base' => str_contains($staff, 'ImageUrlBase') && str_contains($staff, 'FROM report_staff AS rs') && str_contains($staff, 'PowerBIImageBaseUrl') && str_contains($staff, 'PowerBIImageToken'),
    'Power BI image endpoint reads employee photos from Web SQLite' => str_contains($imageEndpoint, 'SELECT photo_path FROM staff_photos WHERE seller_id=? LIMIT 1') && str_contains($imageEndpoint, 'storage') && str_contains($imageEndpoint, 'staff-photos'),
    'Power BI image endpoint validates photo paths and image formats' => str_contains($imageEndpoint, '$insideDirectory($candidate, $staffRoot)') && str_contains($imageEndpoint, "['jpg', 'jpeg', 'png', 'webp']"),
    'Power BI image endpoint combines employee avatar and rank badge into PNG' => str_contains($imageEndpoint, 'imagecopyresampled($avatar') && str_contains($imageEndpoint, 'imagepng($canvas, null, 6)') && str_contains($imageEndpoint, "header('Content-Type: image/png')"),
    'rank badges are indexed from direct files in the exact configured share' => str_contains($rankImages, 'Folder.Contents(TargetPicturesFolder)') && str_contains($rankImages, 'Text.BeforeDelimiter([Name], ".")') && str_contains($rankImages, 'Result = Table.Distinct(Table.SelectColumns(ValidRanks, {"RankNumber"}))') && !str_contains($rankImages, 'ImageDataUri') && !str_contains($rankImages, 'Folder.Files') && !str_contains($rankImages, 'powerbi'),
    'rank image endpoint reads only the numeric rank filename from TargetPicturesFolder' => str_contains($imageEndpoint, "envv('TARGET_PICTURES'") && str_contains($imageEndpoint, "glob(\$realRankRoot . DIRECTORY_SEPARATOR . \$rank . '.*')") && str_contains($imageEndpoint, '$insideDirectory($candidate, $realRankRoot)'),
    'Power BI includes only active staff assignments' => str_contains($staff, '[Active] = 1'),
    'Staff assignments filter the seller dimension in both directions' => str_contains($relationships, 'fromColumn: StaffAssignments.Seller_ID') && str_contains($relationships, 'toColumn: Dim_Seller.Seller_ID_BK') && str_contains($relationships, 'crossFilteringBehavior: bothDirections'),
    'Power BI reads target overrides from Web SQLite' => str_contains($overrides, 'FROM report_targets'),
    'Target override measure is scoped by report key' => str_contains($measures, 'TargetOverrides[ReportKey] = Report'),
    'Power BI exposes Persian year and month aliases in the date table' => str_contains($dateTable, 'column سال = Dim_Date[jyear]') && str_contains($dateTable, 'column ماه = Dim_Date[jmonthName]') && str_contains($dateTable, 'sortByColumn: jmonthN'),
    'Store month slicer uses one month label sorted by month number' => count($storeMonthProjections) === 1 && ($storeMonthProjections[0]['field']['Column']['Property'] ?? null) === 'ماه' && str_contains($dateTable, 'sortByColumn: jmonthN'),
    'Project month slicer uses one month label' => count($projectMonthProjections) === 1 && ($projectMonthProjections[0]['field']['Column']['Property'] ?? null) === 'ماه',
    'Report period falls back to the latest invoice month when no period is selected' => str_contains($measures, 'LatestFactDate') && str_contains($measures, 'COALESCE(IFERROR(VALUE(SelectedYear), BLANK()), LatestYear)') && str_contains($measures, 'COALESCE(SelectedMonth, LatestMonth)'),
    'Report period ignores daily chart categories while honoring page slicers' => substr_count($measures, 'ALLSELECTED(Dim_Date)') >= 4,
    'Sales are filtered directly by assigned seller IDs' => str_contains($measures, 'TREATAS(VALUES(StaffAssignments[Seller_ID]), Fact_Invoice[Seller_ID])'),
    'Sales and targets use the same Jalali period date keys' => str_contains($measures, 'TREATAS(PeriodDateKeys, Fact_Invoice[Gr_Date])') && str_contains($measures, 'VAR Y = [سال گزارش] VAR M = [ماه گزارش]'),
    'Last sale day is derived from the latest invoice date' => str_contains($measures, 'VAR LastSaleDateKey = CALCULATE(MAX(Fact_Invoice[Gr_Date])') && str_contains($measures, 'Dim_Date[MiladiDateKey] = LastSaleDateKey'),
    'Invoice item measure has a closed DISTINCTCOUNT argument' => str_contains($measures, 'DISTINCTCOUNT(Fact_Invoice[Invoice_Item_ID]), KEEPFILTERS'),
    'Target lookup normalizes the selected Jalali year' => str_contains($measures, 'IFERROR(VALUE(Dim_Date[jyear]), BLANK())'),
    'Store page is scoped to store assignments' => str_contains($storePage, "'store'"),
    'Project page is scoped to project assignments' => str_contains($projectPage, "'project'"),
    'Legacy staff workbook parameter is removed' => !str_contains($expressions, 'StaffAssignmentsWorkbookPath'),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}

echo "Power BI shared-settings source tests passed: " . count($checks) . " checks.\n";

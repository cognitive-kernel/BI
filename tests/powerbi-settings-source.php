<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl');
$settings = file_get_contents($root . '/public/settings.php');
$helpers = file_get_contents($root . '/app/helpers.php');
$rankImages = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImages.tmdl');
$rankAssets = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/RankImageAssets.tmdl');
$rankTool = file_get_contents($root . '/tools/generate-powerbi-rank-thumbnails.php');
$photoTool = file_get_contents($root . '/tools/generate-powerbi-photo-thumbnails.php');
$fact = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/Fact_Invoice.tmdl');
$lastSaleDay = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/Fact_LastSaleDay.tmdl');
$employeePhotos = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/EmployeePhotos.tmdl');
$model = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/model.tmdl');
$overrides = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/TargetOverrides.tmdl');
$targets = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/Target.tmdl');
$measures = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl');
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl');
$relationships = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/relationships.tmdl');
$imageEndpoint = file_get_contents($root . '/public/powerbi-image.php');
$webPhotoEndpoint = file_get_contents($root . '/public/photo.php');
$storePage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/page.json');
$projectPage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/project/page.json');


$storeMonthSlicer = json_decode(file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/visuals/20000000000000000007/visual.json'), true);
$storeMonthProjections = $storeMonthSlicer['visual']['query']['queryState']['Values']['projections'] ?? [];
$projectMonthSlicer = json_decode(file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/project/visuals/30000000000000000007/visual.json'), true);
$projectMonthProjections = $projectMonthSlicer['visual']['query']['queryState']['Values']['projections'] ?? [];
$dateTable = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/Dim_Date.tmdl');
$powerBiData = file_get_contents($root . '/app/PowerBiData.php');

$checks = [
    'Power BI reads staff assignments from Web SQLite' => str_contains($staff, 'FROM report_staff AS rs'),
    'Power BI staff assignments load from Web SQLite without image-token configuration' => str_contains($staff, 'FROM report_staff AS rs') && !str_contains($staff, 'PowerBIImageToken') && !str_contains($staff, 'ImageUrlBase'),
    'Power BI imports compact employee photo thumbnails from the Web SQLite mapping' => str_contains($employeePhotos, 'FROM staff_photos WHERE photo_path IS NOT NULL') && str_contains($employeePhotos, 'StaffPhotosFolder') && str_contains($employeePhotos, 'ThumbnailRoot') && str_contains($employeePhotos, 'File.Contents(ThumbnailRoot & Character.FromNumber(92)') && str_contains($employeePhotos, 'data:image/jpeg;base64,') && str_contains($photoTool, 'create_powerbi_photo_thumbnail($file, $target, 2400)'),
    'Power BI imports compact rank thumbnails generated from Web-supported original files' => str_contains($rankAssets, 'TargetPicturesFolder') && str_contains($rankAssets, 'Folder.Contents(ThumbnailRoot)') && str_contains($rankAssets, 'Text.Lower([Extension]) = ".jpg"') && str_contains($rankAssets, 'data:image/jpeg;base64,') && str_contains($rankAssets, 'Text.From([RankNumber], "en-US") & ".jpg"') && str_contains($rankAssets, 'Binary.Buffer([Content])') && str_contains($rankTool, "['jpg', 'jpeg', 'png', 'gif', 'webp']") && str_contains($rankTool, 'create_powerbi_photo_thumbnail($candidate, $target, 2400)') && str_contains($webPhotoEndpoint, "'gif' => 'image/gif'") && str_contains($webPhotoEndpoint, "'webp' => 'image/webp'"),
    'employee, rank-image and last-sale-day tables are part of the active semantic model' => str_contains($model, 'ref table EmployeePhotos') && str_contains($model, 'ref table RankImageAssets') && str_contains($model, 'ref table Fact_LastSaleDay'),
    'Power BI sales source uses single-table DirectQuery navigation and Web status filtering' => str_contains($fact, 'mode: directQuery') && !str_contains($fact, 'Value.NativeQuery') && str_contains($fact, 'Item="Fact_Invoice"') && str_contains($fact, 'Table.SelectRows') && str_contains($fact, '[Invoice_Status] = null') && str_contains($fact, '[Invoice_Status] <> 1') && str_contains($fact, '[Invoice_Status] <> 6') && str_contains($measures, 'TREATAS(INTERSECT(VALUES(StaffAssignments[Seller_ID]), VALUES(Dim_Seller[Seller_ID_BK])), Fact_Invoice[Seller_ID])'),
    'Power BI last-sale-day source reads distinct dates without status or seller filtering' => str_contains($lastSaleDay, 'mode: directQuery') && !str_contains($lastSaleDay, 'Value.NativeQuery') && str_contains($lastSaleDay, 'Item="Fact_Invoice"') && str_contains($lastSaleDay, 'Table.Distinct') && str_contains($lastSaleDay, 'column Gr_Date') && !str_contains($lastSaleDay, 'Dim_Seller') && !str_contains($lastSaleDay, 'Invoice_Status'),
    'Power BI invoice source keeps the Web sales and last-sale-day fields' => str_contains($fact, 'Invoice_Status') && str_contains($fact, 'Is_Return') && str_contains($fact, 'Invoice_Item_ID'),

    'Power BI includes only active staff assignments with explicit numeric typing' => str_contains($staff, 'CAST(rs.seller_id AS INTEGER)') && str_contains($staff, 'CAST(rs.sort_order AS INTEGER)') && str_contains($staff, 'CAST(COALESCE(rs.active, 0) AS INTEGER)') && str_contains($staff, 'each [ReportKey] <> null') && str_contains($staff, '[Active] = 1'),
    'Power BI deduplicates each employee within each report by the stable seller ID' => str_contains($staff, 'Table.Group(BufferedOrder, {"ReportKey", "Seller_ID"}') && str_contains($staff, 'Table.Distinct(ExpandedAssignments, {"ReportKey", "Seller_ID"}'),
    'store page enforces its own page-level ReportKey filter' => str_contains($storePage, 'ReportKeyFilter') && str_contains($storePage, "'store'") && str_contains($storePage, 'isLockedInViewMode'),
    'project page enforces its own page-level ReportKey filter' => str_contains($projectPage, 'ReportKeyFilter') && str_contains($projectPage, "'project'") && str_contains($projectPage, 'isLockedInViewMode'),
    'Staff assignments use a single-direction relationship; sales are scoped explicitly to valid assigned seller IDs' => str_contains($relationships, 'fromColumn: StaffAssignments.Seller_ID') && str_contains($relationships, 'toColumn: Dim_Seller.Seller_ID_BK') && !str_contains($relationships, 'crossFilteringBehavior: bothDirections') && str_contains($measures, 'TREATAS(INTERSECT(VALUES(StaffAssignments[Seller_ID]), VALUES(Dim_Seller[Seller_ID_BK])), Fact_Invoice[Seller_ID])'),
    'Power BI reads target overrides from Web SQLite' => str_contains($overrides, 'FROM report_targets'),
    'Power BI preserves exact Web report keys for staff assignments' => str_contains($staff, 'List.Contains({"store", "project"}, [ReportKey])') && !str_contains($staff, 'Text.Lower(Text.Trim([ReportKey]))'),
    'Power BI target rows match Web employee-name eligibility and PHP float conversion' => str_contains($targets, '[Seller_Name] <> null') && str_contains($targets, 'Text.Trim([Seller_Name]) <> ""') && str_contains($targets, 'ParsePhpFloat') && str_contains($targets, 'List.FirstN(Text.ToList(RawText)'),
    'Power BI SQLite overrides preserve the Web zero-padded month and PHP float conversion' => str_contains($overrides, 'column Month') && str_contains($overrides, 'dataType: string') && str_contains($overrides, 'month AS Month') && str_contains($overrides, 'ParsePhpFloat') && str_contains($measures, 'TargetOverrides[Month] = FORMAT(M, "00")'),
    'Target override measure is scoped by report key' => str_contains($measures, 'TargetOverrides[ReportKey] = Report'),
    'Power BI exposes Persian year and month aliases in the date table' => str_contains($dateTable, 'column سال = Dim_Date[jyear]') && str_contains($dateTable, 'column ماه = Dim_Date[jmonthName]') && str_contains($dateTable, 'sortByColumn: jmonthN'),
    'Store month slicer uses one month label sorted by month number' => count($storeMonthProjections) === 1 && ($storeMonthProjections[0]['field']['Column']['Property'] ?? null) === 'ماه' && str_contains($dateTable, 'sortByColumn: jmonthN'),
    'Project month slicer uses one month label' => count($projectMonthProjections) === 1 && ($projectMonthProjections[0]['field']['Column']['Property'] ?? null) === 'ماه',
    'Report period defaults to the current Tehran Jalali year and month like Web' => str_contains($measures, 'UTCNOW() + TIME(3, 30, 0)') && str_contains($measures, 'TodayKey') && str_contains($measures, 'CurrentJalaliYear') && str_contains($measures, 'CurrentJalaliMonth'),
    'Report period ignores daily chart categories while honoring page slicers' => substr_count($measures, 'ALLSELECTED(Dim_Date)') >= 2,
    'Sales are filtered by active assigned sellers through an explicit ID intersection' => str_contains($measures, 'TREATAS(INTERSECT(VALUES(StaffAssignments[Seller_ID]), VALUES(Dim_Seller[Seller_ID_BK])), Fact_Invoice[Seller_ID])') && str_contains($staff, '[Active] = 1'),
    'Sales and targets use the same Jalali period date keys' => str_contains($measures, 'TREATAS(PeriodDateKeys, Fact_Invoice[Gr_Date])') && str_contains($measures, 'VAR Y = [سال گزارش] VAR M = [ماه گزارش]'),
    'Last sale day uses all invoice statuses and maps the latest date through the Web date dimension' => str_contains($measures, 'MAX(Fact_LastSaleDay[Gr_Date])') && str_contains($measures, 'LOOKUPVALUE(Dim_Date[J_Day], Dim_Date[MiladiDateKey], LastDateKey)') && str_contains($lastSaleDay, 'Table.Distinct'),
    'Invoice item measure has a closed DISTINCTCOUNT argument' => str_contains($measures, 'COUNTROWS(FILTER(VALUES(Fact_Invoice[Invoice_Item_ID]), NOT ISBLANK(Fact_Invoice[Invoice_Item_ID])))'),
    'Target lookup normalizes the selected Jalali year' => str_contains($measures, 'IFERROR(VALUE(Dim_Date[jyear]), BLANK())'),
    'Store page is scoped to store assignments' => str_contains($storePage, "'store'"),
    'Project page is scoped to project assignments' => str_contains($projectPage, "'project'"),
    'Legacy staff workbook parameter is removed' => !str_contains($expressions, 'StaffAssignmentsWorkbookPath'),
    'SQLite ODBC readers wait for short concurrent Web writes' => str_contains($expressions, 'Timeout=30;'),
    'rank thumbnails retry smaller dimensions and lower quality within the same payload cap' => str_contains($helpers, 'foreach ([64, 56, 48, 40, 32, 24, 16] as $dimension)') && str_contains($helpers, 'foreach ([48, 42, 36, 30, 24, 20, 16, 12] as $quality)'),
    'Web and Power BI use the same default DWH host and Web reports preserve staff when DWH is unavailable' => str_contains($powerBiData, "envv('DWH_HOST', '192.168.1.76')") && str_contains($powerBiData, 'self::$reportWarnings[]') && str_contains($powerBiData, 'sales_available'),
    'Power BI rank calculation uses RANKX over the page-scoped assigned sellers' => str_contains($measures, 'RANKX(People, CALCULATE([فروش خالص], REMOVEFILTERS(StaffAssignments[DisplaySide])), , DESC, SKIP)'),
    'all sales and count measures apply the same active assigned-seller scope' => substr_count($measures, 'TREATAS(INTERSECT(VALUES(StaffAssignments[Seller_ID]), VALUES(Dim_Seller[Seller_ID_BK])), Fact_Invoice[Seller_ID])') === 4,
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}

echo "Power BI shared-settings source tests passed: " . count($checks) . " checks.\n";

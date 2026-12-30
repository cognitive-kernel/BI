<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$reportRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition';
$reportProjectRoot = dirname($reportRoot);
$modelRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition';
$pages = [
    'store' => [
        'leftTable' => '20000000000000000008', 'rightTable' => '24000000000000000002',
        'lastUpdate' => '24000000000000000001', 'gauge' => '24000000000000000003',
        'panel' => '24000000000000000005', 'dynamicHeading' => '24000000000000000006',
        'unitNote' => '24000000000000000007', 'heading' => '24000000000000000004', 'legacyGaugeKpi' => '20000000000000000009',
        'reportKey' => "'store'", 'yearSlicer' => '20000000000000000006',
        'monthSlicer' => '20000000000000000007', 'header' => '23000000000000000001',
    ],
    'project' => [
        'leftTable' => '30000000000000000008', 'rightTable' => '34000000000000000002',
        'lastUpdate' => '34000000000000000001', 'gauge' => '34000000000000000003',
        'panel' => '34000000000000000005', 'dynamicHeading' => '34000000000000000006',
        'unitNote' => '34000000000000000007', 'heading' => '34000000000000000004', 'legacyGaugeKpi' => '30000000000000000009',
        'reportKey' => "'project'", 'yearSlicer' => '30000000000000000006',
        'monthSlicer' => '30000000000000000007', 'header' => '33000000000000000001',
    ],
];
$expectedKpis = [
    '20000000000000000001' => ['هدف کل میلیون', 810, 570, 205, 62],
    '20000000000000000002' => ['فروش خالص میلیون', 590, 570, 205, 62],
    '20000000000000000003' => ['مانده تا هدف میلیون', 735, 665, 190, 60],
    '20000000000000000004' => ['متن تحقق روزانه', 810, 785, 205, 44],
    '20000000000000000005' => ['روز محاسبه‌شده', 590, 785, 205, 44],
];
$checks = [];


$readJson = static function (string $relative) use ($reportRoot): array {
    $raw = file_get_contents($reportRoot . '/' . $relative);
    if ($raw === false) throw new RuntimeException("Cannot read {$relative}");
    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
};
$measureProperty = static function (array $visual, string $role = 'Data'): ?string {
    return $visual['visual']['query']['queryState'][$role]['projections'][0]['field']['Measure']['Property'] ?? null;
};
$measureNameFromProjection = static function (array $projection): ?string {
    return $projection['field']['Measure']['Property'] ?? null;
};

$etlTmdl = file_get_contents($modelRoot . '/tables/ETL_Last_Update.tmdl') ?: '';
$metricsTmdl = file_get_contents($modelRoot . '/tables/شاخص‌ها.tmdl') ?: '';
$staffTmdl = file_get_contents($modelRoot . '/tables/StaffAssignments.tmdl') ?: '';
$rankTmdl = file_get_contents($modelRoot . '/tables/RankImageAssets.tmdl') ?: '';
$factTmdl = file_get_contents($modelRoot . '/tables/Fact_Invoice.tmdl') ?: '';
$lastSaleDayTmdl = file_get_contents($modelRoot . '/tables/Fact_LastSaleDay.tmdl') ?: '';
$employeePhotosTmdl = file_get_contents($modelRoot . '/tables/EmployeePhotos.tmdl') ?: '';
$rankThumbnailTool = file_get_contents($root . '/tools/generate-powerbi-rank-thumbnails.php') ?: '';
$photoThumbnailTool = file_get_contents($root . '/tools/generate-powerbi-photo-thumbnails.php') ?: '';
$modelTmdl = file_get_contents($modelRoot . '/model.tmdl') ?: '';

$checks['ETL timestamp uses the same DWH source as Web'] = str_contains($etlTmdl, 'Last_ETL_Date');
$checks['invoice facts use single-table DirectQuery navigation and the Web status filter without native SQL joins'] = str_contains($factTmdl, 'mode: directQuery') && !str_contains($factTmdl, 'Value.NativeQuery') && str_contains($factTmdl, 'Item="Fact_Invoice"') && str_contains($factTmdl, 'Table.SelectRows') && str_contains($factTmdl, '[Invoice_Status] = null') && str_contains($factTmdl, '[Invoice_Status] <> 1') && str_contains($factTmdl, '[Invoice_Status] <> 6') && str_contains($metricsTmdl, 'TREATAS(INTERSECT(VALUES(StaffAssignments[Seller_ID]), VALUES(Dim_Seller[Seller_ID_BK])), Fact_Invoice[Seller_ID])');
$checks['last-sale-day source uses distinct invoice dates without status or seller filtering'] = str_contains($lastSaleDayTmdl, 'mode: directQuery') && !str_contains($lastSaleDayTmdl, 'Value.NativeQuery') && str_contains($lastSaleDayTmdl, 'Item="Fact_Invoice"') && str_contains($lastSaleDayTmdl, 'Table.Distinct') && str_contains($lastSaleDayTmdl, 'column Gr_Date') && !str_contains($lastSaleDayTmdl, 'Invoice_Status') && !str_contains($lastSaleDayTmdl, 'Dim_Seller') && str_contains($metricsTmdl, 'MAX(Fact_LastSaleDay[Gr_Date])') && str_contains($metricsTmdl, 'LOOKUPVALUE(Dim_Date[J_Day]');
$checks['ETL timestamp selects the newest source record, not the oldest'] = str_contains($etlTmdl, '"Last_Date", Order.Ascending');
$checks['ETL timestamp is converted using the Persian calendar locale'] =
    str_contains($etlTmdl, 'DateTime.ToText') && str_contains($etlTmdl, 'fa-IR') && str_contains($etlTmdl, 'yyyy/MM/dd HH:mm');
$checks['semantic model exposes timestamp and personnel-card SVG measures'] =
    str_contains($metricsTmdl, "measure 'آخرین بروزرسانی'") &&
    str_contains($metricsTmdl, "measure 'کارت پرسنل SVG'") &&
    str_contains($metricsTmdl, "measure 'عنوان عملکرد'");
$checks['personnel card and profile image measures are categorized as images'] =
    substr_count($metricsTmdl, 'dataCategory: ImageUrl') >= 2;
$checks['dynamic staff split measures follow sales rank and report scope'] =
    str_contains($metricsTmdl, "measure 'نمایش ستون چپ'") &&
    str_contains($metricsTmdl, "measure 'نمایش ستون راست'") &&
    str_contains($metricsTmdl, "[موقعیت پرسنل برای چیدمان] <= LeftCount") &&
    str_contains($metricsTmdl, "[موقعیت پرسنل برای چیدمان] > LeftCount") &&
    str_contains($metricsTmdl, "measure 'رتبه فروش' = VAR CurrentSellerId") &&
    str_contains($metricsTmdl, 'RANKX(People, CALCULATE([فروش خالص], REMOVEFILTERS(StaffAssignments[DisplaySide])), , DESC, SKIP)') &&
    str_contains($metricsTmdl, "TREATAS({PersonId}, StaffAssignments[Seller_ID])") &&
    str_contains($staffTmdl, 'column DisplaySide =') &&
    str_contains($staffTmdl, 'Table.Group(BufferedOrder, {"ReportKey", "Seller_ID"}') &&
    str_contains($staffTmdl, 'Table.Distinct(ExpandedAssignments, {"ReportKey", "Seller_ID"}');
$checks['employee SVG cards preserve Web blue/teal accents and embed the exact imported images'] =
    str_contains($metricsTmdl, 'ProgressTextColor') &&
    str_contains($metricsTmdl, 'ProgressStartColor') &&
    str_contains($metricsTmdl, 'ProgressEndColor') &&
    str_contains($metricsTmdl, 'EmployeePhotos[PhotoUrl]') &&
    str_contains($metricsTmdl, 'RankImageAssets[ImageDataUri]') &&
    str_contains($metricsTmdl, 'SafePhotoDataUri') &&
    str_contains($metricsTmdl, 'SafeRankImageDataUri') &&
    str_contains($metricsTmdl, 'VAR AvatarMarkup = IF(SafePhotoDataUri <> "", "<image href=') &&
    str_contains($metricsTmdl, 'M488 100L494 114L500 107L506 114L512 100Z');
$checks['employee SVG cards retain the original 526x180 composition and embedded image data'] =
    str_contains($metricsTmdl, "width='526' height='180'") &&
    str_contains($metricsTmdl, "font-size='34'") &&
    str_contains($metricsTmdl, "font-size='23'") &&
    str_contains($metricsTmdl, "font-size='22'") &&
    str_contains($metricsTmdl, "stop-color='#ffffff'") &&
    str_contains($metricsTmdl, "x='414' y='4'") &&
    str_contains($metricsTmdl, "xmlns='http://www.w&#x33;.org/2000/svg'") &&
    !str_contains($metricsTmdl, "xmlns='http://www.w3.org/2000/svg'") &&
    str_contains($metricsTmdl, "href='") &&
    str_contains($metricsTmdl, 'SUBSTITUTE(SUBSTITUTE(CardSvg, "%", "%25"), "#", "%23")') &&
    str_contains($metricsTmdl, 'SUBSTITUTE(PhotoDataUri, "&", "&amp;")');
$checks['rank measure follows Web SKIP ranking while card placement remains unique'] =
    str_contains($metricsTmdl, "measure 'رتبه فروش' = VAR CurrentSellerId") &&
    str_contains($metricsTmdl, 'RANKX(People, CALCULATE([فروش خالص], REMOVEFILTERS(StaffAssignments[DisplaySide])), , DESC, SKIP)') &&
    str_contains($metricsTmdl, "measure 'موقعیت پرسنل برای چیدمان'") &&
    substr_count($metricsTmdl, "measure 'رتبه فروش' = VAR CurrentSellerId") === 1;
$checks['semantic model registers the actual imported employee and rank image tables'] =
    str_contains($modelTmdl, 'ref table ETL_Last_Update') &&
    str_contains($modelTmdl, 'ref table EmployeePhotos') &&
    str_contains($modelTmdl, 'ref table RankImageAssets') &&
    str_contains($modelTmdl, 'ref table Fact_LastSaleDay');
$checks['employee and rank images use compact thumbnails derived from the Web image sources without HTTP tokens'] =
    str_contains($employeePhotosTmdl, 'ThumbnailRoot = Root & Character.FromNumber(92) & "powerbi"') &&
    str_contains($employeePhotosTmdl, 'File.Contents(ThumbnailRoot & Character.FromNumber(92)') &&
    str_contains($employeePhotosTmdl, 'data:image/jpeg;base64,') &&
    str_contains($photoThumbnailTool, 'create_powerbi_photo_thumbnail($file, $target, 2400)') &&
    str_contains($rankTmdl, 'Folder.Contents(ThumbnailRoot)') &&
    str_contains($rankTmdl, 'Text.Lower([Extension]) = ".jpg"') &&
    str_contains($rankTmdl, 'Text.From([RankNumber], "en-US") & ".jpg"') &&
    str_contains($rankTmdl, 'Binary.Buffer([Content])') &&
    str_contains($rankTmdl, 'data:image/jpeg;base64,') &&
    str_contains($rankThumbnailTool, "['jpg', 'jpeg', 'png', 'gif', 'webp']") &&
    str_contains($rankThumbnailTool, 'create_powerbi_photo_thumbnail($candidate, $target, 2400)') &&
    !str_contains($staffTmdl, 'PowerBIImageToken') &&
    !str_contains($staffTmdl, 'ImageUrlBase');

$registeredSvgFiles = glob($reportProjectRoot . '/StaticResources/RegisteredResources/*.svg') ?: [];
$checks['registered SVG assets preserve their namespace without exposing a raw W3 URL'] = count($registeredSvgFiles) > 0;
foreach ($registeredSvgFiles as $svgFile) {
    $svgSource = (string) file_get_contents($svgFile);
    $checks['SVG ' . basename($svgFile) . ' has encoded namespace and no raw external-looking URL'] =
        str_contains($svgSource, 'w&#x33;.org') &&
        !str_contains($svgSource, 'http://www.w3.org');
}

$reportJson = $readJson('report.json');
$registeredResources = json_encode($reportJson['resourcePackages'] ?? [], JSON_UNESCAPED_UNICODE);
$panelPath = $reportProjectRoot . '/StaticResources/RegisteredResources/performance-panel-bi.svg';
$checks['glass panel SVG resource exists and is registered'] =
    is_file($panelPath) &&
    str_contains($registeredResources, 'performance-panel-bi.svg') &&
    str_contains((string) file_get_contents($panelPath), 'linearGradient') &&
    str_contains((string) file_get_contents($panelPath), 'width="480" height="700"');
$backgroundPath = $reportProjectRoot . '/StaticResources/RegisteredResources/dashboard-background-bi.svg';
$logoPath = $reportProjectRoot . '/StaticResources/RegisteredResources/brand-logo.svg';
$checks['Web radial page background and brand logo are registered assets'] =
    is_file($backgroundPath) &&
    is_file($logoPath) &&
    str_contains($registeredResources, 'dashboard-background-bi.svg') &&
    str_contains($registeredResources, 'brand-logo.svg') &&
    str_contains((string) file_get_contents($backgroundPath), 'radialGradient') &&
    str_contains((string) file_get_contents($logoPath), '<svg');

foreach ($pages as $pageName => $page) {
    $pageJson = $readJson("pages/{$pageName}/page.json");
    $reportFilters = $pageJson['filterConfig']['filters'] ?? [];
    $hasLockedReportKeyFilter = false;
    foreach ($reportFilters as $reportFilter) {
        if (($reportFilter['name'] ?? '') === 'ReportKeyFilter' &&
            ($reportFilter['field']['Column']['Property'] ?? '') === 'ReportKey' &&
            str_contains(json_encode($reportFilter, JSON_UNESCAPED_UNICODE), $page['reportKey']) &&
            ($reportFilter['isLockedInViewMode'] ?? false) === true) {
            $hasLockedReportKeyFilter = true;
        }
    }
    $checks["{$pageName} page keeps its report filter and Web-width layout"] =
        $hasLockedReportKeyFilter &&
        (int) ($pageJson['width'] ?? 0) === 1600 &&
        (int) ($pageJson['height'] ?? 0) === 1600 &&
        ($pageJson['displayOption'] ?? null) === 'FitToWidth' &&
        str_contains(json_encode($pageJson, JSON_UNESCAPED_UNICODE), $page['reportKey']) &&
        (($pageJson['objects']['background'][0]['properties']['image']['image']['url']['expr']['ResourcePackageItem']['ItemName'] ?? null) === 'dashboard-background-bi.svg');

    $header = $readJson("pages/{$pageName}/visuals/{$page['header']}/visual.json");
    $checks["{$pageName} has the centered Web dashboard title"] =
        ($header['visual']['visualType'] ?? null) === 'textbox' &&
        (int) ($header['position']['x'] ?? -1) === 580 &&
        str_contains(json_encode($header, JSON_UNESCAPED_UNICODE), 'نیل به هدف');

    $logoId = $pageName === 'store' ? '25000000000000000001' : '35000000000000000001';
    $logo = $readJson("pages/{$pageName}/visuals/{$logoId}/visual.json");
    $checks["{$pageName} has the registered Web brand logo"] =
        ($logo['visual']['visualType'] ?? null) === 'image' &&
        (($logo['visual']['objects']['general'][0]['properties']['imageUrl']['expr']['ResourcePackageItem']['ItemName'] ?? null) === 'brand-logo.svg');

    $bookmarkFile = $pageName === 'store' ? 'a1b2c3d4e5f607182930' : 'a1b2c3d4e5f607182931';
    $resetBookmark = json_decode((string) file_get_contents($reportRoot . '/bookmarks/' . $bookmarkFile . '.bookmark.json'), true, 512, JSON_THROW_ON_ERROR);
    $expectedResetTargets = [$page['leftTable'], $page['rightTable']];
    foreach (($pageJson['visualInteractions'] ?? []) as $interaction) {
        if (in_array($interaction['source'] ?? '', [$page['leftTable'], $page['rightTable']], true) && ($interaction['type'] ?? '') === 'DataFilter') {
            $expectedResetTargets[] = (string) $interaction['target'];
        }
    }
    $expectedResetTargets = array_values(array_unique($expectedResetTargets));
    $bookmarkTargets = $resetBookmark['options']['targetVisualNames'] ?? [];
    $bookmarkContainers = $resetBookmark['explorationState']['sections'][$pageName]['visualContainers'] ?? [];
    $checks["{$pageName} reset bookmark restores every visual affected by employee selection"] =
        array_diff($expectedResetTargets, $bookmarkTargets) === [] &&
        array_diff($expectedResetTargets, array_keys($bookmarkContainers)) === [];

    $centerReset = $readJson("pages/{$pageName}/visuals/37000000000000000002/visual.json");
    $checks["{$pageName} panel reset stays below the panel and does not cover central data visuals"] =
        (int) ($centerReset['position']['z'] ?? 999) === 20 &&
        (int) ($centerReset['position']['width'] ?? 0) === 480 &&
        (int) ($centerReset['position']['height'] ?? 0) === 700;
    $pageReset = $readJson("pages/{$pageName}/visuals/37000000000000000001/visual.json");
    $checks["{$pageName} transparent page reset catches blank canvas clicks behind data visuals"] =
        (int) ($pageReset['position']['z'] ?? 999) === 2 &&
        (int) ($pageReset['position']['width'] ?? 0) === 1600 &&
        (int) ($pageReset['position']['height'] ?? 0) === 1600;
    $visibleReset = $readJson("pages/{$pageName}/visuals/38000000000000000001/visual.json");
    $checks["{$pageName} visible reset-all-employees button is available"] =
        ($visibleReset['visual']['visualType'] ?? null) === 'actionButton' &&
        str_contains(json_encode($visibleReset, JSON_UNESCAPED_UNICODE), 'نمایش کل پرسنل') &&
        (int) ($visibleReset['position']['z'] ?? 0) > 10;

    $lastUpdate = $readJson("pages/{$pageName}/visuals/{$page['lastUpdate']}/visual.json");
    $checks["{$pageName} preserves the live last-update display"] =
        ($lastUpdate['visual']['visualType'] ?? null) === 'cardVisual' &&
        $measureProperty($lastUpdate) === 'آخرین بروزرسانی' &&
        str_contains(json_encode($lastUpdate, JSON_UNESCAPED_UNICODE), 'آخرین بروزرسانی');

    foreach ([[$page['yearSlicer'], 'سال', 'سال شمسی'], [$page['monthSlicer'], 'ماه', 'ماه شمسی']] as [$id, $column, $title]) {
        $slicer = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $property = $slicer['visual']['query']['queryState']['Values']['projections'][0]['field']['Column']['Property'] ?? null;
        $mode = $slicer['visual']['objects']['data'][0]['properties']['mode']['expr']['Literal']['Value'] ?? null;
        $single = $slicer['visual']['objects']['selection'][0]['properties']['singleSelect']['expr']['Literal']['Value'] ?? null;
        $checks["{$pageName} has single-select {$title} dropdown"] =
            ($slicer['visual']['visualType'] ?? null) === 'slicer' &&
            $property === $column &&
            $mode === "'Dropdown'" &&
            $single === 'true' &&
            str_contains(json_encode($slicer, JSON_UNESCAPED_UNICODE), $title);
    }

    $panel = $readJson("pages/{$pageName}/visuals/{$page['panel']}/visual.json");
    $panelResource = $panel['visual']['objects']['general'][0]['properties']['imageUrl']['expr']['ResourcePackageItem']['ItemName'] ?? null;
    $checks["{$pageName} has a registered glass-style central panel"] =
        ($panel['visual']['visualType'] ?? null) === 'image' &&
        $panelResource === 'performance-panel-bi.svg' &&
        (int) ($panel['position']['x'] ?? -1) === 560 &&
        (int) ($panel['position']['y'] ?? -1) === 175 &&
        (int) ($panel['position']['height'] ?? -1) === 700;

    $gauge = $readJson("pages/{$pageName}/visuals/{$page['gauge']}/visual.json");
    $gaugeState = $gauge['visual']['query']['queryState'] ?? [];
    $gaugeCategory = $gaugeState['Category']['projections'][0]['field']['Column']['Property'] ?? null;
    $gaugeMeasure = $gaugeState['Y']['projections'][0]['field']['Measure']['Property'] ?? null;
    $gaugeColors = $gauge['visual']['objects']['dataPoint'] ?? [];
    $gaugeColorJson = json_encode($gaugeColors, JSON_UNESCAPED_UNICODE);
    $gaugeHole = $gauge['visual']['objects']['slices'][0]['properties']['innerRadiusRatio']['expr']['Literal']['Value'] ?? null;
    $checks["{$pageName} central circular gauge uses the Web completion/remainder colors and center hole"] =
        ($gauge['visual']['visualType'] ?? null) === 'donutChart' &&
        $gaugeCategory === 'Segment' && $gaugeMeasure === 'مقدار گیج' &&
        str_contains($gaugeColorJson, '#16D6C6') && str_contains($gaugeColorJson, '#315078') &&
        $gaugeHole === '82L';
    $gaugeOverlayId = $pageName === 'store' ? '24000000000000000008' : '34000000000000000008';
    $gaugeOverlay = $readJson("pages/{$pageName}/visuals/{$gaugeOverlayId}/visual.json");
    $checks["{$pageName} gauge displays the dynamic percentage in its center"] =
        ($gaugeOverlay['visual']['visualType'] ?? null) === 'cardVisual' &&
        $measureProperty($gaugeOverlay) === 'متن تحقق هدف' &&
        (int) ($gaugeOverlay['position']['x'] ?? -1) === 700 &&
        (int) ($gaugeOverlay['position']['y'] ?? -1) === 355;
    $gaugeSubtitleId = $pageName === 'store' ? '24000000000000000009' : '34000000000000000009';
    $gaugeSubtitle = $readJson("pages/{$pageName}/visuals/{$gaugeSubtitleId}/visual.json");
    $checks["{$pageName} gauge retains the Web-style subtitle"] =
        ($gaugeSubtitle['visual']['visualType'] ?? null) === 'textbox' &&
        str_contains(json_encode($gaugeSubtitle, JSON_UNESCAPED_UNICODE), 'تحقق هدف ماه') &&
        (int) ($gaugeSubtitle['position']['x'] ?? -1) === 710 &&
        (int) ($gaugeSubtitle['position']['y'] ?? -1) === 420;

    $dynamicHeading = $readJson("pages/{$pageName}/visuals/{$page['dynamicHeading']}/visual.json");
    $checks["{$pageName} central heading responds to employee selection"] =
        ($dynamicHeading['visual']['visualType'] ?? null) === 'cardVisual' &&
        $measureProperty($dynamicHeading) === 'عنوان عملکرد';

    $unitNote = $readJson("pages/{$pageName}/visuals/{$page['unitNote']}/visual.json");
    $checks["{$pageName} retains the Web monetary unit note"] =
        ($unitNote['visual']['visualType'] ?? null) === 'textbox' &&
        str_contains(json_encode($unitNote, JSON_UNESCAPED_UNICODE), 'مبالغ به میلیون');

    foreach ([[$page['leftTable'], 'Left', 20], [$page['rightTable'], 'Right', 1050]] as [$id, $side, $x]) {
        $table = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $filterJson = json_encode($table['filterConfig'] ?? [], JSON_UNESCAPED_UNICODE);
        $projections = $table['visual']['query']['queryState']['Values']['projections'] ?? [];
        $columnName = null;
        $cardMeasure = null;
        $rankMeasure = null;
        $layoutMeasure = null;
        foreach ($projections as $projection) {
            $columnName ??= $projection['field']['Column']['Property'] ?? null;
            $property = $measureNameFromProjection($projection);
            if ($property === 'کارت پرسنل SVG') $cardMeasure = $property;
            if ($property === 'رتبه فروش') $rankMeasure = $property;
            if ($property === 'موقعیت پرسنل برای چیدمان') $layoutMeasure = $property;
        }
        $imageHeight = $table['visual']['objects']['grid'][0]['properties']['imageHeight']['expr']['Literal']['Value'] ?? null;
        $imageWidth = $table['visual']['objects']['grid'][0]['properties']['imageWidth']['expr']['Literal']['Value'] ?? null;
        $widths = [];
        foreach ($table['visual']['objects']['columnWidth'] as $width) {
            $widths[$width['selector']['metadata'] ?? ''] = $width['properties']['value']['expr']['Literal']['Value'] ?? null;
        }
        $hiddenKeyWidth = $widths['StaffAssignments.Seller_ID'] ?? null;
        $rankColumnWidth = $widths['شاخص‌ها.رتبه فروش'] ?? null;
        $layoutColumnWidth = $widths['شاخص‌ها.موقعیت پرسنل برای چیدمان'] ?? null;
        $cardColumnWidth = $widths['شاخص‌ها.کارت پرسنل SVG'] ?? null;
        $checks["{$pageName} {$side} employee list uses rounded SVG profile cards"] =
            ($table['visual']['visualType'] ?? null) === 'tableEx' &&
            (int) ($table['position']['x'] ?? -1) === $x &&
            (int) ($table['position']['y'] ?? -1) === 180 &&
            (int) ($table['position']['height'] ?? 0) === 1120 &&
            $columnName === 'Seller_ID' &&
            $cardMeasure === 'کارت پرسنل SVG' && $rankMeasure === 'رتبه فروش' && $layoutMeasure === 'موقعیت پرسنل برای چیدمان' &&
            ($table['visual']['query']['sortDefinition']['sort'][0]['direction'] ?? null) === 'Ascending' &&
            $imageHeight === '180D' && $imageWidth === '526D' &&
            $hiddenKeyWidth === '1D' && $rankColumnWidth === '1D' && $layoutColumnWidth === '1D' && $cardColumnWidth === '526D' &&
            (($table['visual']['query']['sortDefinition']['sort'][0]['field']['Measure']['Property'] ?? null) === 'موقعیت پرسنل برای چیدمان') &&
            str_contains($filterJson, $side === 'Left' ? 'نمایش ستون چپ' : 'نمایش ستون راست') &&
            str_contains($filterJson, '1D') &&
            str_contains(json_encode($table['visual']['visualContainerObjects'] ?? [], JSON_UNESCAPED_UNICODE), "'None'") &&
            (($table['visual']['visualContainerObjects']['visualTooltip'][0]['properties']['show']['expr']['Literal']['Value'] ?? null) === 'false');
    }

    $heading = $readJson("pages/{$pageName}/visuals/{$page['heading']}/visual.json");
    $checks["{$pageName} report section title is present"] =
        ($heading['visual']['visualType'] ?? null) === 'textbox' &&
        str_contains(json_encode($heading, JSON_UNESCAPED_UNICODE), 'فروش');

    foreach ($expectedKpis as $baseId => [$property, $x, $y, $width, $height]) {
        $id = str_starts_with($pageName, 'store')
            ? $baseId
            : str_replace('200000000000000000', '300000000000000000', $baseId);
        $kpi = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $position = $kpi['position'] ?? [];
        $expectedTitles = [
            '20000000000000000001' => "'هدف ماه'",
            '20000000000000000002' => "'فروش کل'",
            '20000000000000000003' => "'مانده تا هدف'",
            '20000000000000000004' => "'تحقق روزانه'",
            '20000000000000000005' => "'روز محاسبه‌شده'",
        ];
        $expectedTitle = $expectedTitles[$baseId] ?? null;
        $actualTitle = $kpi['visual']['visualContainerObjects']['title'][0]['properties']['text']['expr']['Literal']['Value'] ?? null;
        $valueProperties = $kpi['visual']['objects']['value'][0]['properties'] ?? [];
        $fillShow = $kpi['visual']['objects']['fillCustom'][0]['properties']['show']['expr']['Literal']['Value'] ?? null;
        $displayUnits = $valueProperties['labelDisplayUnits']['expr']['Literal']['Value'] ?? null;
        $fontSize = $valueProperties['fontSize']['expr']['Literal']['Value'] ?? null;
        $vcoPadding = $kpi['visual']['visualContainerObjects']['padding'][0]['properties'] ?? [];
        $checks["{$pageName} central KPI {$property} is correctly bound and placed"] =
            $measureProperty($kpi) === $property &&
            $actualTitle === $expectedTitle &&
            (int) ($position['x'] ?? -1) === $x &&
            (int) ($position['y'] ?? -1) === $y &&
            (int) ($position['width'] ?? -1) === $width &&
            (int) ($position['height'] ?? -1) === $height &&
            $displayUnits === '1D' &&
            in_array($fontSize, ['25D', '20D', '18D', '11D', '48D'], true) &&
            $fillShow === 'false' &&
            ($vcoPadding['top']['expr']['Literal']['Value'] ?? null) === '0D';
    }

    $legacyGaugeKpi = $readJson("pages/{$pageName}/visuals/{$page['legacyGaugeKpi']}/visual.json");
    $checks["{$pageName} legacy duplicate gauge card remains hidden"] = ($legacyGaugeKpi['isHidden'] ?? false) === true;

    $visualRoot = $reportRoot . "/pages/{$pageName}/visuals";
    $chartId = $pageName === 'store' ? '22000000000000000001' : '32000000000000000001';
    $selectorPrefix = $pageName === 'store' ? '21' : '31';
    $selectorFiles = glob($visualRoot . '/' . $selectorPrefix . '*/visual.json') ?: [];
    $chart = $readJson("pages/{$pageName}/visuals/{$chartId}/visual.json");
    $chartCategory = $chart['visual']['query']['queryState']['Category']['projections'][0]['field']['Column']['Property'] ?? null;
    $chartMeasure = $chart['visual']['query']['queryState']['Y']['projections'][0]['field']['Measure']['Property'] ?? null;
    $checks["{$pageName} restores the main daily sales chart below the dashboard"] =
        ($chart['visual']['visualType'] ?? null) === 'lineChart' &&
        $chartCategory === 'J_Day' &&
        $chartMeasure === 'فروش خالص' &&
        (int) ($chart['position']['y'] ?? -1) === 1330 &&
        (int) ($chart['position']['height'] ?? -1) === 260;
    $checks["{$pageName} removes the unrelated chart-type selector only"] = $selectorFiles === [];


    $mobileIds = $pageName === 'store'
        ? ['23000000000000000001','25000000000000000001','24000000000000000001','20000000000000000006','20000000000000000007','26000000000000000006','24000000000000000004','26000000000000000005','24000000000000000005','24000000000000000006','24000000000000000003','24000000000000000008','24000000000000000009','26000000000000000007','26000000000000000008','20000000000000000001','20000000000000000002','26000000000000000001','26000000000000000002','20000000000000000003','26000000000000000003','26000000000000000004','20000000000000000004','20000000000000000005','24000000000000000007','20000000000000000008','24000000000000000002','22000000000000000001']
        : ['33000000000000000001','35000000000000000001','34000000000000000001','30000000000000000006','30000000000000000007','36000000000000000006','34000000000000000004','36000000000000000005','34000000000000000005','34000000000000000006','34000000000000000003','34000000000000000008','34000000000000000009','36000000000000000007','36000000000000000008','30000000000000000001','30000000000000000002','36000000000000000001','36000000000000000002','30000000000000000003','36000000000000000003','36000000000000000004','30000000000000000004','30000000000000000005','34000000000000000007','30000000000000000008','34000000000000000002','32000000000000000001'];
    foreach ($mobileIds as $mobileId) {
        $mobile = $readJson("pages/{$pageName}/visuals/{$mobileId}/mobile.json");
        $mobilePosition = $mobile['position'] ?? [];
        $checks["{$pageName} mobile visual {$mobileId} has a valid stacked position"] =
            ($mobile['$schema'] ?? null) === 'https://developer.microsoft.com/json-schemas/fabric/item/report/definition/visualContainerMobileState/2.3.0/schema.json' &&
            (float) ($mobilePosition['x'] ?? -1) >= 0 &&
            (float) ($mobilePosition['y'] ?? -1) >= 0 &&
            (float) ($mobilePosition['width'] ?? 0) > 0 &&
            (float) ($mobilePosition['height'] ?? 0) > 0 &&
            (float) ($mobilePosition['x'] ?? 0) + (float) ($mobilePosition['width'] ?? 0) <= 323;
    }
    foreach ([$page['leftTable'], $page['rightTable']] as $mobileTableId) {
        $mobileTable = $readJson("pages/{$pageName}/visuals/{$mobileTableId}/mobile.json");
        $mobileGrid = $mobileTable['objects']['grid'][0]['properties'] ?? [];
        $checks["{$pageName} employee cards scale to the mobile canvas"] =
            (int) ($mobileTable['position']['width'] ?? 0) === 307 &&
            ($mobileGrid['imageWidth']['expr']['Literal']['Value'] ?? null) === '303D' &&
            ($mobileGrid['imageHeight']['expr']['Literal']['Value'] ?? null) === '104D';
    }

    $interactionMap = [];
    foreach (($pageJson['visualInteractions'] ?? []) as $interaction) {
        $interactionMap[$interaction['source']][$interaction['target']] = $interaction['type'];
    }
    $leftId = $page['leftTable'];
    $rightId = $page['rightTable'];
    $targets = $pageName === 'store'
        ? ['20000000000000000001','20000000000000000002','20000000000000000003','20000000000000000004','20000000000000000005','24000000000000000003','24000000000000000006','24000000000000000008','24000000000000000009']
        : ['30000000000000000001','30000000000000000002','30000000000000000003','30000000000000000004','30000000000000000005','34000000000000000003','34000000000000000006','34000000000000000008','34000000000000000009'];
    foreach ([[$leftId,$rightId],[$rightId,$leftId]] as [$source,$other]) {
        $checks["{$pageName} employee-card selection does not filter the other employee list"] =
            ($interactionMap[$source][$other] ?? null) === 'NoFilter';
        foreach ($targets as $target) {
            $checks["{$pageName} employee-card selection filters central performance visuals"] =
                ($interactionMap[$source][$target] ?? null) === 'DataFilter';
        }
        $checks["{$pageName} employee-card selection filters the restored daily chart"] =
            ($interactionMap[$source][$chartId] ?? null) === 'DataFilter';
    }
}

$visualStructureRoot = $reportRoot . '/pages';
foreach (['store', 'project'] as $visualPage) {
    $visualFiles = glob($visualStructureRoot . '/' . $visualPage . '/visuals/*/visual.json') ?: [];
    foreach ($visualFiles as $visualFile) {
        $visual = json_decode((string) file_get_contents($visualFile), true, 512, JSON_THROW_ON_ERROR);
        $visualId = basename(dirname($visualFile));
        $checks["{$visualPage} visual {$visualId} keeps container properties inside visual"] =
            !array_key_exists('visualContainerObjects', $visual) &&
            !array_key_exists('drillFilterOtherVisuals', $visual);
    }
}

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}
echo "Power BI Web-aligned dashboard tests passed: " . count($checks) . " checks.\n";

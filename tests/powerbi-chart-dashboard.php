<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$reportRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition';
$reportProjectRoot = dirname($reportRoot);
$modelRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition';
$expectedCharts = [
    ['type' => 'lineChart', 'category' => ['Dim_Date', 'J_Day'], 'measures' => [['شاخص‌ها', 'فروش خالص']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'فروش خالص']]],
    ['type' => 'clusteredColumnChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'فروش خالص'], ['شاخص‌ها', 'هدف ماه']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'درصد تحقق هدف']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'تعداد فاکتور']]],
];
$pages = [
    'store' => [
        'chartPrefix' => '22', 'buttonPrefix' => '21',
        'leftTable' => '20000000000000000008', 'rightTable' => '24000000000000000002',
        'lastUpdate' => '24000000000000000001', 'gauge' => '24000000000000000003',
        'panel' => '24000000000000000005', 'dynamicHeading' => '24000000000000000006',
        'unitNote' => '24000000000000000007', 'heading' => '24000000000000000004', 'legacyGaugeKpi' => '20000000000000000009',
        'reportKey' => "'store'", 'yearSlicer' => '20000000000000000006',
        'monthSlicer' => '20000000000000000007', 'header' => '23000000000000000001',
    ],
    'project' => [
        'chartPrefix' => '32', 'buttonPrefix' => '31',
        'leftTable' => '30000000000000000008', 'rightTable' => '34000000000000000002',
        'lastUpdate' => '34000000000000000001', 'gauge' => '34000000000000000003',
        'panel' => '34000000000000000005', 'dynamicHeading' => '34000000000000000006',
        'unitNote' => '34000000000000000007', 'heading' => '34000000000000000004', 'legacyGaugeKpi' => '30000000000000000009',
        'reportKey' => "'project'", 'yearSlicer' => '30000000000000000006',
        'monthSlicer' => '30000000000000000007', 'header' => '33000000000000000001',
    ],
];
$expectedKpis = [
    '20000000000000000001' => ['هدف کل', 590, 540, 205, 70],
    '20000000000000000002' => ['فروش خالص', 810, 540, 205, 70],
    '20000000000000000003' => ['مانده تا هدف', 590, 620, 425, 65],
    '20000000000000000004' => ['درصد تحقق روزانه', 590, 700, 205, 70],
    '20000000000000000005' => ['روز محاسبه‌شده', 810, 700, 205, 70],
];
$bookmarkIds = array_map(static fn(int $i): string => 'a6000000000000000000000' . $i, range(1, 5));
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
$rankTmdl = file_get_contents($modelRoot . '/tables/RankImages.tmdl') ?: '';
$modelTmdl = file_get_contents($modelRoot . '/model.tmdl') ?: '';

$checks['ETL timestamp uses the same DWH source as Web'] = str_contains($etlTmdl, 'Last_ETL_Date');
$checks['ETL timestamp is converted using the Persian calendar locale'] =
    str_contains($etlTmdl, 'DateTime.ToText') && str_contains($etlTmdl, 'fa-IR') && str_contains($etlTmdl, 'yyyy/MM/dd HH:mm');
$checks['semantic model exposes timestamp and dashboard SVG measures'] =
    str_contains($metricsTmdl, "measure 'آخرین بروزرسانی'") &&
    str_contains($metricsTmdl, "measure 'دایره تحقق SVG'") &&
    str_contains($metricsTmdl, "measure 'کارت پرسنل SVG'") &&
    str_contains($metricsTmdl, "measure 'عنوان عملکرد'");
$checks['both SVG measures are categorized as images'] =
    substr_count($metricsTmdl, 'dataCategory: ImageUrl') >= 2;
$checks['semantic model registers all image and ETL helper tables'] =
    str_contains($modelTmdl, 'ref table ETL_Last_Update') &&
    str_contains($modelTmdl, 'ref table RankImages');
$checks['employee images use compact file URLs without Base64 payloads'] =
    str_contains($staffTmdl, 'StaffPhotosFolder') &&
    str_contains($staffTmdl, 'file:///') &&
    str_contains($staffTmdl, 'dataCategory: ImageUrl') &&
    !str_contains($staffTmdl, 'Binary.ToText') &&
    !str_contains($staffTmdl, 'File.Contents');
$checks['rank images use compact file URLs without Base64 payloads'] =
    str_contains($rankTmdl, 'Folder.Files(TargetPicturesFolder)') &&
    str_contains($rankTmdl, 'ImagePath') &&
    str_contains($rankTmdl, 'file:///') &&
    !str_contains($rankTmdl, 'Binary.ToText') &&
    !str_contains($rankTmdl, 'ImageDataUri');

$reportJson = $readJson('report.json');
$registeredResources = json_encode($reportJson['resourcePackages'] ?? [], JSON_UNESCAPED_UNICODE);
$panelPath = $reportProjectRoot . '/StaticResources/RegisteredResources/performance-panel20261229114500.svg';
$checks['glass panel SVG resource exists and is registered'] =
    is_file($panelPath) &&
    str_contains($registeredResources, 'performance-panel20261229114500.svg') &&
    str_contains((string) file_get_contents($panelPath), 'linearGradient');

foreach ($pages as $pageName => $page) {
    $pageJson = $readJson("pages/{$pageName}/page.json");
    $checks["{$pageName} page keeps its report filter and Web-width layout"] =
        (int) ($pageJson['width'] ?? 0) === 1600 &&
        (int) ($pageJson['height'] ?? 0) === 1280 &&
        ($pageJson['displayOption'] ?? null) === 'FitToWidth' &&
        str_contains(json_encode($pageJson, JSON_UNESCAPED_UNICODE), $page['reportKey']);

    $header = $readJson("pages/{$pageName}/visuals/{$page['header']}/visual.json");
    $checks["{$pageName} has the centered Web dashboard title"] =
        ($header['visual']['visualType'] ?? null) === 'textbox' &&
        (int) ($header['position']['x'] ?? -1) === 550 &&
        str_contains(json_encode($header, JSON_UNESCAPED_UNICODE), 'نیل به هدف');

    $lastUpdate = $readJson("pages/{$pageName}/visuals/{$page['lastUpdate']}/visual.json");
    $checks["{$pageName} preserves the live last-update display"] =
        ($lastUpdate['visual']['visualType'] ?? null) === 'cardVisual' &&
        $measureProperty($lastUpdate) === 'آخرین بروزرسانی' &&
        str_contains(json_encode($lastUpdate, JSON_UNESCAPED_UNICODE), 'آخرین بروزرسانی');

    foreach ([[$page['yearSlicer'], 'jyear', 'سال شمسی'], [$page['monthSlicer'], 'jmonthName', 'ماه شمسی']] as [$id, $column, $title]) {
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
        $panelResource === 'performance-panel20261229114500.svg' &&
        (int) ($panel['position']['x'] ?? -1) === 530 &&
        (int) ($panel['position']['y'] ?? -1) === 195;

    $gauge = $readJson("pages/{$pageName}/visuals/{$page['gauge']}/visual.json");
    $gaugeState = $gauge['visual']['query']['queryState'] ?? [];
    $gaugeCategory = $gaugeState['Category']['projections'][0]['field']['Column']['Property'] ?? null;
    $gaugeMeasure = $gaugeState['Y']['projections'][0]['field']['Measure']['Property'] ?? null;
    $checks["{$pageName} central circular gauge uses a native donut chart"] =
        ($gauge['visual']['visualType'] ?? null) === 'donutChart' &&
        $gaugeCategory === 'Segment' &&
        $gaugeMeasure === 'مقدار گیج';
    $gaugeOverlayId = $pageName === 'store' ? '24000000000000000008' : '34000000000000000008';
    $gaugeOverlay = $readJson("pages/{$pageName}/visuals/{$gaugeOverlayId}/visual.json");
    $checks["{$pageName} gauge displays the dynamic percentage in its center"] =
        ($gaugeOverlay['visual']['visualType'] ?? null) === 'cardVisual' &&
        $measureProperty($gaugeOverlay) === 'متن تحقق هدف' &&
        (int) ($gaugeOverlay['position']['x'] ?? -1) === 720 &&
        (int) ($gaugeOverlay['position']['y'] ?? -1) === 340;

    $dynamicHeading = $readJson("pages/{$pageName}/visuals/{$page['dynamicHeading']}/visual.json");
    $checks["{$pageName} central heading responds to employee selection"] =
        ($dynamicHeading['visual']['visualType'] ?? null) === 'cardVisual' &&
        $measureProperty($dynamicHeading) === 'عنوان عملکرد';

    $unitNote = $readJson("pages/{$pageName}/visuals/{$page['unitNote']}/visual.json");
    $checks["{$pageName} retains the Web monetary unit note"] =
        ($unitNote['visual']['visualType'] ?? null) === 'textbox' &&
        str_contains(json_encode($unitNote, JSON_UNESCAPED_UNICODE), 'مبالغ به میلیون');

    foreach ([[$page['leftTable'], 'Left', 30], [$page['rightTable'], 'Right', 1090]] as [$id, $side, $x]) {
        $table = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $filterJson = json_encode($table['filterConfig'] ?? [], JSON_UNESCAPED_UNICODE);
        $projections = $table['visual']['query']['queryState']['Values']['projections'] ?? [];
        $columnName = $projections[0]['field']['Column']['Property'] ?? null;
        $cardMeasure = $measureNameFromProjection($projections[1] ?? []);
        $imageHeight = $table['visual']['objects']['grid'][0]['properties']['imageHeight']['expr']['Literal']['Value'] ?? null;
        $imageWidth = $table['visual']['objects']['grid'][0]['properties']['imageWidth']['expr']['Literal']['Value'] ?? null;
        $hiddenKeyWidth = $table['visual']['objects']['columnWidth'][0]['properties']['value']['expr']['Literal']['Value'] ?? null;
        $cardColumnWidth = $table['visual']['objects']['columnWidth'][1]['properties']['value']['expr']['Literal']['Value'] ?? null;
        $checks["{$pageName} {$side} employee list uses rounded SVG profile cards"] =
            ($table['visual']['visualType'] ?? null) === 'tableEx' &&
            (int) ($table['position']['x'] ?? -1) === $x &&
            (int) ($table['position']['y'] ?? -1) === 200 &&
            (int) ($table['position']['height'] ?? 0) === 620 &&
            $columnName === 'Seller_ID' &&
            $cardMeasure === 'کارت پرسنل SVG' &&
            $imageHeight === '118D' && $imageWidth === '478D' &&
            $hiddenKeyWidth === '1D' && $cardColumnWidth === '478D' &&
            str_contains($filterJson, $side) &&
            str_contains(json_encode($table['visual']['visualContainerObjects'] ?? [], JSON_UNESCAPED_UNICODE), "'None'");
    }

    $heading = $readJson("pages/{$pageName}/visuals/{$page['heading']}/visual.json");
    $checks["{$pageName} report section title is present"] =
        ($heading['visual']['visualType'] ?? null) === 'textbox' &&
        str_contains(json_encode($heading, JSON_UNESCAPED_UNICODE), 'گزارش فروش');

    foreach ($expectedKpis as $baseId => [$property, $x, $y, $width, $height]) {
        $id = str_starts_with($pageName, 'store')
            ? $baseId
            : str_replace('200000000000000000', '300000000000000000', $baseId);
        $kpi = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $position = $kpi['position'] ?? [];
        $checks["{$pageName} central KPI {$property} is correctly bound and placed"] =
            $measureProperty($kpi) === $property &&
            (int) ($position['x'] ?? -1) === $x &&
            (int) ($position['y'] ?? -1) === $y &&
            (int) ($position['width'] ?? -1) === $width &&
            (int) ($position['height'] ?? -1) === $height;
    }

    $legacyGaugeKpi = $readJson("pages/{$pageName}/visuals/{$page['legacyGaugeKpi']}/visual.json");
    $checks["{$pageName} legacy duplicate gauge card remains hidden"] = ($legacyGaugeKpi['isHidden'] ?? false) === true;

    for ($i = 1; $i <= 5; $i++) {
        $chartId = $page['chartPrefix'] . str_repeat('0', 16) . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $chart = $readJson("pages/{$pageName}/visuals/{$chartId}/visual.json");
        $state = $chart['visual']['query']['queryState'] ?? [];
        $categoryProjection = $state['Category']['projections'][0] ?? [];
        $category = $categoryProjection['field']['Column']['Expression']['SourceRef']['Entity'] ?? null;
        $categoryProperty = $categoryProjection['field']['Column']['Property'] ?? null;
        $measureRefs = [];
        foreach (($state['Y']['projections'] ?? []) as $projection) {
            $field = $projection['field']['Measure'] ?? [];
            $entity = $field['Expression']['SourceRef']['Entity'] ?? null;
            $property = $field['Property'] ?? null;
            if ($entity !== null && $property !== null) $measureRefs[] = [$entity, $property];
        }
        $definition = $expectedCharts[$i - 1];
        $checks["{$pageName} chart {$i} preserves its data binding and appears below Web layout"] =
            ($chart['visual']['visualType'] ?? null) === $definition['type'] &&
            [$category, $categoryProperty] === $definition['category'] &&
            $measureRefs === $definition['measures'] &&
            (int) ($chart['position']['y'] ?? 0) === 930 &&
            (int) ($chart['position']['y'] ?? 0) + (int) ($chart['position']['height'] ?? 0) <= (int) $pageJson['height'] &&
            (($i === 1 && !($chart['isHidden'] ?? false)) || ($i > 1 && ($chart['isHidden'] ?? false) === true));

        $buttonId = $page['buttonPrefix'] . str_repeat('0', 16) . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $button = $readJson("pages/{$pageName}/visuals/{$buttonId}/visual.json");
        $target = $button['visual']['visualContainerObjects']['visualLink'][0]['properties']['bookmark']['expr']['Literal']['Value'] ?? null;
        $checks["{$pageName} chart choice {$i} remains an active selector"] =
            ($button['visual']['visualType'] ?? null) === 'actionButton' &&
            $target === "'{$bookmarkIds[$i - 1]}'" &&
            (int) ($button['position']['y'] ?? 0) === 850;
    }
}

$bookmarkIndex = $readJson('bookmarks/bookmarks.json');
$indexedIds = array_column($bookmarkIndex['items'] ?? [], 'name');
foreach ($bookmarkIds as $i => $bookmarkId) {
    $bookmark = $readJson("bookmarks/{$bookmarkId}.bookmark.json");
    $checks["bookmark {$i} remains indexed and preserves date filter state"] =
        in_array($bookmarkId, $indexedIds, true) &&
        ($bookmark['options']['suppressData'] ?? false) === true &&
        ($bookmark['options']['suppressDisplay'] ?? false) === false &&
        ($bookmark['options']['suppressActiveSection'] ?? false) === true;
    foreach (['store' => '22', 'project' => '32'] as $pageName => $prefix) {
        $containers = $bookmark['explorationState']['sections'][$pageName]['visualContainers'] ?? [];
        $visibleCount = 0;
        for ($chartIndex = 1; $chartIndex <= 5; $chartIndex++) {
            $id = $prefix . str_repeat('0', 16) . str_pad((string) $chartIndex, 2, '0', STR_PAD_LEFT);
            $state = $containers[$id]['singleVisual']['display']['mode'] ?? 'visible';
            if ($state !== 'hidden') $visibleCount++;
            if (($chartIndex === $i + 1) !== ($state !== 'hidden')) $checks["bookmark {$i} {$pageName} visibility {$chartIndex}"] = false;
        }
        $checks["bookmark {$i} {$pageName} shows exactly one selectable chart"] = $visibleCount === 1;
    }
}

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}
echo "Power BI Web-aligned dashboard tests passed: " . count($checks) . " checks.\n";

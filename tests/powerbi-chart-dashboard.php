<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$reportRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition';
$modelRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition';
$expectedCharts = [
    ['type' => 'lineChart', 'category' => ['Dim_Date', 'J_Day'], 'measures' => [['شاخص‌ها', 'فروش خالص']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'فروش خالص']]],
    ['type' => 'clusteredColumnChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'فروش خالص'], ['شاخص‌ها', 'هدف ماه']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'درصد تحقق هدف']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'تعداد فاکتور']]],
];
$pages = [
    'store' => ['chartPrefix' => '22', 'buttonPrefix' => '21', 'leftTable' => '20000000000000000008', 'rightTable' => '24000000000000000002', 'lastUpdate' => '24000000000000000001', 'gauge' => '24000000000000000003', 'heading' => '24000000000000000004', 'kpiPrefix' => '2000000000000000000', 'reportKey' => "'store'", 'yearSlicer' => '20000000000000000006', 'monthSlicer' => '20000000000000000007', 'header' => '23000000000000000001'],
    'project' => ['chartPrefix' => '32', 'buttonPrefix' => '31', 'leftTable' => '30000000000000000008', 'rightTable' => '34000000000000000002', 'lastUpdate' => '34000000000000000001', 'gauge' => '34000000000000000003', 'heading' => '34000000000000000004', 'kpiPrefix' => '3000000000000000000', 'reportKey' => "'project'", 'yearSlicer' => '30000000000000000006', 'monthSlicer' => '30000000000000000007', 'header' => '33000000000000000001'],
];
$expectedKpis = [
    '20000000000000000001' => ['هدف کل', 590, 530, 205, 72],
    '20000000000000000002' => ['فروش خالص', 810, 530, 205, 72],
    '20000000000000000003' => ['مانده تا هدف', 590, 610, 425, 68],
    '20000000000000000004' => ['درصد تحقق روزانه', 590, 690, 205, 72],
    '20000000000000000005' => ['روز محاسبه‌شده', 810, 690, 205, 72],
    '20000000000000000009' => ['متن تحقق هدف', 700, 328, 200, 62],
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
$checks['ETL timestamp uses the same DWH source as Web'] = str_contains(
    file_get_contents($modelRoot . '/tables/ETL_Last_Update.tmdl') ?: '',
    'Last_ETL_Date'
);
$etlTmdl = file_get_contents($modelRoot . '/tables/ETL_Last_Update.tmdl') ?: '';
$checks['ETL timestamp is converted using the Persian calendar locale'] =
    str_contains($etlTmdl, 'DateTime.ToText') && str_contains($etlTmdl, 'fa-IR') && str_contains($etlTmdl, 'yyyy/MM/dd HH:mm');
$metricsTmdl = file_get_contents($modelRoot . '/tables/شاخص‌ها. tmdl') ?: '';
if ($metricsTmdl === '') $metricsTmdl = file_get_contents($modelRoot . '/tables/شاخص‌ها.tmdl') ?: '';
$checks['semantic model exposes timestamp and dashboard gauge measures'] =
    str_contains($metricsTmdl, "measure 'آخرین بروزرسانی'") &&
    str_contains($metricsTmdl, "measure 'مقدار گیج'") &&
    str_contains($metricsTmdl, "measure 'متن تحقق هدف'") &&
    str_contains($metricsTmdl, "measure 'روز محاسبه‌شده'");
$checks['semantic model registers helper tables'] =
    str_contains(file_get_contents($modelRoot . '/model.tmdl') ?: '', 'ref table ETL_Last_Update') &&
    str_contains(file_get_contents($modelRoot . '/model.tmdl') ?: '', 'ref table GaugeSegments');
$checks['staff assignments are split into Web-style left and right columns'] =
    str_contains(file_get_contents($modelRoot . '/tables/StaffAssignments.tmdl') ?: '', 'column DisplaySide') &&
    str_contains(file_get_contents($modelRoot . '/tables/StaffAssignments.tmdl') ?: '', '"Left"') &&
    str_contains(file_get_contents($modelRoot . '/tables/StaffAssignments.tmdl') ?: '', '"Right"');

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

    foreach ([[$page['leftTable'], 'Left', 30], [$page['rightTable'], 'Right', 1090]] as [$id, $side, $x]) {
        $table = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $filterJson = json_encode($table['filterConfig'] ?? [], JSON_UNESCAPED_UNICODE);
        $projections = $table['visual']['query']['queryState']['Values']['projections'] ?? [];
        $names = array_map(static fn(array $p): ?string =>
            $p['field']['Column']['Property'] ?? $p['field']['Measure']['Property'] ?? null, $projections);
        $checks["{$pageName} staff column {$side} is filtered and positioned like Web"] =
            ($table['visual']['visualType'] ?? null) === 'tableEx' &&
            (int) ($table['position']['x'] ?? -1) === $x &&
            (int) ($table['position']['y'] ?? -1) === 200 &&
            (int) ($table['position']['height'] ?? 0) === 620 &&
            str_contains($filterJson, $side) &&
            in_array('Seller_Name', $names, true) &&
            in_array('PhotoUrl', $names, true) &&
            in_array('رتبه فروش', $names, true) &&
            in_array('درصد تحقق هدف', $names, true) &&
            in_array('درصد تحقق روزانه', $names, true);
    }

    $gauge = $readJson("pages/{$pageName}/visuals/{$page['gauge']}/visual.json");
    $gaugeJson = json_encode($gauge['visual']['query']['queryState'] ?? [], JSON_UNESCAPED_UNICODE);
    $checks["{$pageName} central circular gauge is connected to its two segments"] =
        ($gauge['visual']['visualType'] ?? null) === 'donutChart' &&
        str_contains($gaugeJson, 'GaugeSegments') &&
        str_contains($gaugeJson, 'مقدار گیج');

    $heading = $readJson("pages/{$pageName}/visuals/{$page['heading']}/visual.json");
    $checks["{$pageName} report section title is present"] =
        ($heading['visual']['visualType'] ?? null) === 'textbox' &&
        str_contains(json_encode($heading, JSON_UNESCAPED_UNICODE), 'گزارش فروش');

    $kpiSpecs = $expectedKpis;
    foreach ($kpiSpecs as $baseId => [$property, $x, $y, $width, $height]) {
        $id = str_starts_with($pageName, 'store') ? $baseId : str_replace('200000000000000000', '300000000000000000', $baseId);
        $kpi = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $actualPosition = $kpi['position'] ?? [];
        $checks["{$pageName} central KPI {$property} is correctly bound and placed"] =
            $measureProperty($kpi) === $property &&
            (int) ($actualPosition['x'] ?? -1) === $x &&
            (int) ($actualPosition['y'] ?? -1) === $y &&
            (int) ($actualPosition['width'] ?? -1) === $width &&
            (int) ($actualPosition['height'] ?? -1) === $height;
    }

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

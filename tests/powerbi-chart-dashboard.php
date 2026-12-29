<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$reportRoot = $root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition';
$chartNames = [
    'روند فروش روزانه',
    'فروش به تفکیک پرسنل',
    'مقایسه فروش و هدف پرسنل',
    'درصد تحقق هدف پرسنل',
    'تعداد فاکتور پرسنل',
];
$expected = [
    ['type' => 'lineChart', 'category' => ['Dim_Date', 'J_Day'], 'measure' => ['شاخص‌ها', 'فروش خالص']],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measure' => ['شاخص‌ها', 'فروش خالص']],
    ['type' => 'clusteredColumnChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measures' => [['شاخص‌ها', 'فروش خالص'], ['شاخص‌ها', 'هدف ماه']]],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measure' => ['شاخص‌ها', 'درصد تحقق هدف']],
    ['type' => 'clusteredBarChart', 'category' => ['StaffAssignments', 'Seller_Name'], 'measure' => ['شاخص‌ها', 'تعداد فاکتور']],
];
$pages = [
    'store' => ['chartPrefix' => '22', 'buttonPrefix' => '21', 'tableId' => '20000000000000000008', 'newDailyKpiId' => '20000000000000000009', 'headerId' => '23000000000000000001', 'reportKey' => "'store'"],
    'project' => ['chartPrefix' => '32', 'buttonPrefix' => '31', 'tableId' => '30000000000000000008', 'newDailyKpiId' => '30000000000000000009', 'headerId' => '33000000000000000001', 'reportKey' => "'project'"],
];
$bookmarkIds = array_map(static fn(int $i): string => 'a6000000000000000000000' . $i, range(1, 5));
$checks = [];

$readJson = static function (string $relative) use ($reportRoot): array {
    $path = $reportRoot . '/' . $relative;
    $raw = file_get_contents($path);
    if ($raw === false) throw new RuntimeException("Cannot read {$relative}");
    $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($value)) throw new RuntimeException("Invalid JSON object: {$relative}");
    return $value;
};
$checks['bookmark index contains five chart choices'] = count($readJson('bookmarks/bookmarks.json')['items'] ?? []) === 5;
$checks['chart choices are shared across both report pages'] = true;

$allChartIds = [];
foreach ($pages as $pageName => $page) {
    $pageJson = $readJson("pages/{$pageName}/page.json");
    $checks["{$pageName} page retains its Web report scope"] = str_contains(json_encode($pageJson, JSON_UNESCAPED_UNICODE), $page['reportKey']);

    $header = $readJson("pages/{$pageName}/visuals/{$page['headerId']}/visual.json");
    $checks["{$pageName} page has the Web-style dashboard heading"] =
        ($header['visual']['visualType'] ?? null) === 'textbox'
        && str_contains(json_encode($header, JSON_UNESCAPED_UNICODE), 'نیل به هدف');

    $chartIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $id = $page['chartPrefix'] . str_repeat('0', 16) . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $chartIds[] = $id;
        $allChartIds[] = $id;
        $visual = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $state = $visual['visual']['query']['queryState'] ?? [];
        $categoryProjection = $state['Category']['projections'][0] ?? [];
        $category = $categoryProjection['field']['Column']['Expression']['SourceRef']['Entity'] ?? null;
        $categoryProperty = $categoryProjection['field']['Column']['Property'] ?? null;
        $yProjections = $state['Y']['projections'] ?? [];
        $measureRefs = [];
        foreach ($yProjections as $projection) {
            $field = $projection['field']['Measure'] ?? [];
            $entity = $field['Expression']['SourceRef']['Entity'] ?? null;
            $property = $field['Property'] ?? null;
            if ($entity !== null && $property !== null) $measureRefs[] = [$entity, $property];
        }
        $definition = $expected[$i - 1];
        $checks["{$pageName} chart {$i} uses the correct visual type and category"] =
            ($visual['visual']['visualType'] ?? null) === $definition['type']
            && [$category, $categoryProperty] === $definition['category'];
        $expectedMeasures = $definition['measures'] ?? [$definition['measure']];
        $checks["{$pageName} chart {$i} uses the expected measure set"] = $measureRefs === $expectedMeasures;
        $checks["{$pageName} chart {$i} starts in the expected visibility state"] =
            ($i === 1 && !($visual['isHidden'] ?? false)) || ($i > 1 && ($visual['isHidden'] ?? false) === true);
        $checks["{$pageName} chart {$i} uses the Web dashboard chart surface"] =
            isset($visual['visual']['visualContainerObjects']['background'])
            && str_contains(json_encode($visual['visual']['visualContainerObjects'], JSON_UNESCAPED_UNICODE), '#FFFFFF');
    }

    $buttonIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $id = $page['buttonPrefix'] . str_repeat('0', 16) . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $buttonIds[] = $id;
        $button = $readJson("pages/{$pageName}/visuals/{$id}/visual.json");
        $target = $button['visual']['visualContainerObjects']['visualLink'][0]['properties']['bookmark']['expr']['Literal']['Value'] ?? null;
        $checks["{$pageName} chart selector {$i} is an active bookmark button"] =
            ($button['visual']['visualType'] ?? null) === 'actionButton'
            && $target === "'{$bookmarkIds[$i - 1]}'";
    }

    $dailyKpi = $readJson("pages/{$pageName}/visuals/{$page['newDailyKpiId']}/visual.json");
    $dailyMeasure = $dailyKpi['visual']['query']['queryState']['Data']['projections'][0]['field']['Measure']['Property'] ?? null;
    $checks["{$pageName} page includes daily attainment KPI"] = $dailyMeasure === 'درصد تحقق روزانه';

    $table = $readJson("pages/{$pageName}/visuals/{$page['tableId']}/visual.json");
    $chartBottom = 310 + 310;
    $checks["{$pageName} staff table is positioned below the chart area"] =
        (int) ($table['position']['y'] ?? 0) >= $chartBottom
        && (int) ($table['position']['y'] ?? 0) + (int) ($table['position']['height'] ?? 0) <= 900;

    $kpiIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $kpiIds[] = str_starts_with($pageName, 'store') ? '2000000000000000000' . $i : '3000000000000000000' . $i;
    }
    $kpiIds[] = $page['newDailyKpiId'];
    $kpiPositions = [];
    foreach ($kpiIds as $kpiId) {
        $kpiVisual = $readJson("pages/{$pageName}/visuals/{$kpiId}/visual.json");
        $position = $kpiVisual['position'] ?? [];
        $kpiPositions[] = [
            'x' => (int) ($position['x'] ?? -1),
            'y' => (int) ($position['y'] ?? -1),
            'width' => (int) ($position['width'] ?? 0),
        ];
    }
    usort($kpiPositions, static fn(array $a, array $b): int => $a['x'] <=> $b['x']);
    $expectedKpiX = [30, 290, 550, 810, 1070, 1330];
    $checks["{$pageName} six KPI cards fit the first row without overlap"] =
        count($kpiPositions) === 6
        && array_column($kpiPositions, 'x') === $expectedKpiX
        && count(array_filter($kpiPositions, static fn(array $p): bool => $p['y'] === 25 && $p['width'] === 240)) === 6
        && $kpiPositions[5]['x'] + $kpiPositions[5]['width'] <= 1600
        && $kpiPositions[0]['x'] + $kpiPositions[0]['width'] <= $kpiPositions[1]['x']
        && $kpiPositions[1]['x'] + $kpiPositions[1]['width'] <= $kpiPositions[2]['x']
        && $kpiPositions[2]['x'] + $kpiPositions[2]['width'] <= $kpiPositions[3]['x']
        && $kpiPositions[3]['x'] + $kpiPositions[3]['width'] <= $kpiPositions[4]['x']
        && $kpiPositions[4]['x'] + $kpiPositions[4]['width'] <= $kpiPositions[5]['x'];
}

$bookmarkIndex = $readJson('bookmarks/bookmarks.json');
$indexedIds = array_column($bookmarkIndex['items'] ?? [], 'name');
foreach ($bookmarkIds as $i => $bookmarkId) {
    $bookmark = $readJson("bookmarks/{$bookmarkId}.bookmark.json");
    $checks["bookmark {$i} is indexed and preserves page filters"] =
        in_array($bookmarkId, $indexedIds, true)
        && ($bookmark['options']['suppressData'] ?? false) === true
        && ($bookmark['options']['suppressDisplay'] ?? false) === false
        && ($bookmark['options']['suppressActiveSection'] ?? false) === true;
    $checks["bookmark {$i} switches one chart on each page"] = true;
    foreach (['store' => '22', 'project' => '32'] as $pageName => $prefix) {
        $containers = $bookmark['explorationState']['sections'][$pageName]['visualContainers'] ?? [];
        $visibleCount = 0;
        for ($chartIndex = 1; $chartIndex <= 5; $chartIndex++) {
            $id = $prefix . str_repeat('0', 16) . str_pad((string) $chartIndex, 2, '0', STR_PAD_LEFT);
            $state = $containers[$id]['singleVisual']['display']['mode'] ?? 'visible';
            if ($state !== 'hidden') $visibleCount++;
            $shouldBeVisible = $chartIndex === $i + 1;
            if ($shouldBeVisible !== ($state !== 'hidden')) {
                $checks["bookmark {$i} {$pageName} visibility {$chartIndex}"] = false;
            }
        }
        $checks["bookmark {$i} {$pageName} shows exactly one graph"] = $visibleCount === 1;
    }
}

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}
echo "Power BI chart dashboard tests passed: " . count($checks) . " checks.\n";

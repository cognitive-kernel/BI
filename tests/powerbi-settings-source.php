<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl');
$overrides = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/TargetOverrides.tmdl');
$measures = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl');
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl');
$relationships = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/relationships.tmdl');
$storePage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/page.json');
$projectPage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/project/page.json');


$storeMonthSlicer = json_decode(file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/visuals/20000000000000000007/visual.json'), true);
$storeMonthProjections = $storeMonthSlicer['visual']['query']['queryState']['Values']['projections'] ?? [];

$checks = [
    'Power BI reads staff assignments from Web SQLite' => str_contains($staff, 'FROM report_staff AS rs'),
    'Power BI reads staff photos from Web SQLite' => str_contains($staff, 'LEFT JOIN staff_photos AS sp'),
    'Power BI includes only active staff assignments' => str_contains($staff, '[Active] = 1'),
    'Staff assignments are related to the seller dimension' => str_contains($relationships, 'fromColumn: StaffAssignments.Seller_ID') && str_contains($relationships, 'toColumn: Dim_Seller.Seller_ID_BK') && str_contains($relationships, 'fromCardinality: many') && str_contains($relationships, 'toCardinality: one'),
    'Power BI reads target overrides from Web SQLite' => str_contains($overrides, 'FROM report_targets'),
    'Target override measure is scoped by report key' => str_contains($measures, 'TargetOverrides[ReportKey] = Report'),
    'Store month slicer contains only date columns, not measures' => count($storeMonthProjections) === 2 && count(array_filter($storeMonthProjections, static fn($projection) => isset($projection['field']['Measure']))) === 0,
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

<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$staff = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/StaffAssignments.tmdl');
$overrides = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/TargetOverrides.tmdl');
$measures = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/tables/شاخص‌ها.tmdl');
$expressions = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.SemanticModel/definition/expressions.tmdl');
$storePage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/store/page.json');
$projectPage = file_get_contents($root . '/powerbi-neil-be-hadaf/نیل به هدف.Report/definition/pages/project/page.json');

$checks = [
    'Power BI reads staff assignments from Web SQLite' => str_contains($staff, 'FROM report_staff AS rs'),
    'Power BI reads staff photos from Web SQLite' => str_contains($staff, 'LEFT JOIN staff_photos AS sp'),
    'Power BI includes only active staff assignments' => str_contains($staff, '[Active] = 1'),
    'Power BI reads target overrides from Web SQLite' => str_contains($overrides, 'FROM report_targets'),
    'Target override measure is scoped by report key' => str_contains($measures, 'TargetOverrides[ReportKey] = Report'),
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

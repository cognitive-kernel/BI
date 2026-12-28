<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$checks = [
    'Farvardin has 31 days' => PowerBiData::daysInJalaliMonth(1) === 31,
    'Shahrivar has 31 days' => PowerBiData::daysInJalaliMonth(6) === 31,
    'Mehr has 30 days' => PowerBiData::daysInJalaliMonth(7) === 30,
    'Bahman has 30 days' => PowerBiData::daysInJalaliMonth(11) === 30,
    'Esfand follows the PBIX 29-day rule' => PowerBiData::daysInJalaliMonth(12) === 29,
    'Target to date uses elapsed month days' => PowerBiData::targetToDate(3100000, 31, 10) === 1000000.0,
    'Target to date is zero before the first invoice day' => PowerBiData::targetToDate(3100000, 31, 0) === 0.0,
    'Monthly attainment is zero when target is missing' => PowerBiData::attainmentPercent(500, 0) === 0.0,
    'Daily attainment uses target to date' => PowerBiData::attainmentPercent(250, 500) === 50.0,
    'RANKX uses competition ranking for ties' => PowerBiData::competitionRanks([
        101 => 1000,
        102 => 1000,
        103 => 700,
        104 => 0,
    ]) === [
        101 => 1,
        102 => 1,
        103 => 3,
        104 => 4,
    ],
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
}
echo "Report calculation tests passed: " . count($checks) . " checks.\n";

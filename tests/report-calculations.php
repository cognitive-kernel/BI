<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$checks = [
    'Farvardin has 31 days' => PowerBiData::daysInJalaliMonth(1) === 31,
    'Shahrivar has 31 days' => PowerBiData::daysInJalaliMonth(6) === 31,
    'Mehr has 30 days' => PowerBiData::daysInJalaliMonth(7) === 30,
    'Bahman has 30 days' => PowerBiData::daysInJalaliMonth(11) === 30,
    'Esfand follows the PBIX 29-day rule' => PowerBiData::daysInJalaliMonth(12) === 29,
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

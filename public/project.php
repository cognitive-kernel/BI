<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_page('project_report');

$jalali = jalali_now();
$yearRaw = (string) ($_GET['year'] ?? $jalali['year']);
$monthRaw = (string) ($_GET['month'] ?? $jalali['month']);
$error = '';
$year = (int) $jalali['year'];
$monthNumber = (int) $jalali['month'];
$rows = [];

if (!preg_match('/^\d{4}$/', $yearRaw) || !preg_match('/^\d{1,2}$/', $monthRaw)) {
    http_response_code(400);
    $error = 'سال یا ماه شمسی معتبر نیست.';
} else {
    $requestedYear = (int) $yearRaw;
    $requestedMonth = (int) $monthRaw;
    if ($requestedYear < 1300 || $requestedYear > 1600 || $requestedMonth < 1 || $requestedMonth > 12) {
        http_response_code(400);
        $error = 'بازه گزارش باید شامل سال ۱۳۰۰ تا ۱۶۰۰ و ماه ۱ تا ۱۲ باشد.';
    } else {
        $year = $requestedYear;
        $monthNumber = $requestedMonth;
        try {
            $rows = PowerBiData::report('project', $year, str_pad((string) $monthNumber, 2, '0', STR_PAD_LEFT));
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }
    }
}

$month = str_pad((string) $monthNumber, 2, '0', STR_PAD_LEFT);
require dirname(__DIR__) . '/views/report.php';

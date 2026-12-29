<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class StaffAssignmentsWorkbook
{
    private const SHEET = 'Assignments';
    private const HEADERS = ['ReportKey', 'Seller_ID', 'Seller_Name', 'SortOrder', 'Active'];

    private static function path(): string
    {
        return (string) envv('STAFF_ASSIGNMENTS_XLSX', '\\\\192.168.1.110\\Share\\StaffAssignments.xlsx');
    }

    private static function load(bool $createSheet = true): Spreadsheet
    {
        $path = self::path();
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('فایل StaffAssignments.xlsx در مسیر تنظیم‌شده قابل خواندن نیست: ' . ($path ?: '(خالی)'));
        }
        $book = IOFactory::load($path);
        if (!$book->getSheetByName(self::SHEET) && $createSheet) {
            $sheet = $book->getSheet(0);
            if ($sheet->getHighestDataRow() === 1 && $sheet->getHighestDataColumn() === 'A' && $sheet->getCell('A1')->getValue() === null) {
                $sheet->setTitle(self::SHEET);
            } else {
                $sheet = $book->createSheet();
                $sheet->setTitle(self::SHEET);
            }
        }
        $sheet = $book->getSheetByName(self::SHEET);
        if ($sheet && $sheet->getCell('A1')->getValue() === null) {
            foreach (self::HEADERS as $index => $header) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '1', $header);
            }
        }
        return $book;
    }

    private static function sheet(Spreadsheet $book): Worksheet
    {
        $sheet = $book->getSheetByName(self::SHEET);
        if (!$sheet) throw new RuntimeException('شیت Assignments در فایل StaffAssignments.xlsx پیدا نشد.');
        $headers = [];
        foreach (self::HEADERS as $index => $header) {
            $headers[$header] = (string) $sheet->getCell(Coordinate::stringFromColumnIndex($index + 1) . '1')->getValue();
        }
        if ($headers !== array_combine(self::HEADERS, self::HEADERS)) {
            throw new RuntimeException('ساختار شیت Assignments معتبر نیست؛ ستون‌های ReportKey، Seller_ID، Seller_Name، SortOrder و Active الزامی هستند.');
        }
        return $sheet;
    }

    public static function all(): array
    {
        $book = self::load();
        try {
            $sheet = self::sheet($book);
            $rows = [];
            for ($row = 2, $last = $sheet->getHighestDataRow(); $row <= $last; $row++) {
                $key = strtolower(trim((string) $sheet->getCell('A' . $row)->getValue()));
                $id = (int) $sheet->getCell('B' . $row)->getValue();
                $name = trim((string) $sheet->getCell('C' . $row)->getValue());
                if (!in_array($key, ['store', 'project'], true) || $id <= 0 || $name === '') continue;
                $rows[] = [
                    'report_key' => $key,
                    'seller_id' => $id,
                    'seller_name' => $name,
                    'sort_order' => (int) $sheet->getCell('D' . $row)->getValue(),
                    'active' => (int) $sheet->getCell('E' . $row)->getValue() === 1 ? 1 : 0,
                ];
            }
            return $rows;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public static function forReport(string $reportKey): array
    {
        if (!in_array($reportKey, ['store', 'project'], true)) {
            throw new InvalidArgumentException('نوع گزارش نامعتبر است.');
        }
        return array_values(array_filter(
            self::all(),
            static fn(array $row): bool => $row['report_key'] === $reportKey && $row['active'] === 1
        ));
    }

    public static function saveReports(array $assignments): void
    {
        $path = self::path();
        $lockPath = $path . '.lock';
        $lock = @fopen($lockPath, 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            if (is_resource($lock)) fclose($lock);
            throw new RuntimeException('قفل فایل تخصیص پرسنل دریافت نشد؛ ممکن است فایل در حال استفاده باشد.');
        }

        try {
            $book = self::load();
            try {
                $sheet = self::sheet($book);
                $existing = self::all();
                $byReport = [];
                foreach (['store', 'project'] as $key) {
                    $byReport[$key] = [];
                    foreach ($existing as $row) {
                        if ($row['report_key'] === $key) $byReport[$key][] = $row;
                    }
                }
                foreach ($assignments as $key => $people) {
                    if (!in_array($key, ['store', 'project'], true) || !is_array($people)) continue;
                    $byReport[$key] = [];
                    foreach (array_values($people) as $position => $person) {
                        $id = (int) ($person['seller_id'] ?? 0);
                        $name = trim((string) ($person['seller_name'] ?? ''));
                        if ($id <= 0 || $name === '') continue;
                        $byReport[$key][] = [
                            'report_key' => $key,
                            'seller_id' => $id,
                            'seller_name' => $name,
                            'sort_order' => $position,
                            'active' => 1,
                        ];
                    }
                }

                $last = $sheet->getHighestDataRow();
                if ($last > 1) $sheet->removeRow(2, $last - 1);
                $rowNumber = 2;
                foreach (['store', 'project'] as $key) {
                    foreach ($byReport[$key] as $record) {
                        $values = [$record['report_key'], $record['seller_id'], $record['seller_name'], $record['sort_order'], $record['active']];
                        foreach ($values as $column => $value) {
                            $sheet->setCellValue(Coordinate::stringFromColumnIndex($column + 1) . $rowNumber, $value);
                        }
                        $rowNumber++;
                    }
                }

                $temporary = $path . '.tmp.xlsx';
                $writer = IOFactory::createWriter($book, 'Xlsx');
                $writer->save($temporary);
                if (!@rename($temporary, $path)) {
                    @unlink($temporary);
                    throw new RuntimeException('جایگزینی فایل StaffAssignments.xlsx ناموفق بود.');
                }
            } finally {
                $book->disconnectWorksheets();
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function syncFromPdo(PDO $pdo): void
    {
        $query = $pdo->query('SELECT report_key, seller_id, seller_name FROM report_staff WHERE active = 1 ORDER BY report_key, sort_order, seller_name');
        $assignments = ['store' => [], 'project' => []];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string) $row['report_key'];
            if (!isset($assignments[$key])) continue;
            $assignments[$key][] = [
                'seller_id' => (int) $row['seller_id'],
                'seller_name' => (string) $row['seller_name'],
            ];
        }

        $expected = [];
        foreach (['store', 'project'] as $key) {
            foreach ($assignments[$key] as $position => $person) {
                $expected[] = [
                    'report_key' => $key,
                    'seller_id' => (int) $person['seller_id'],
                    'seller_name' => (string) $person['seller_name'],
                    'sort_order' => $position,
                    'active' => 1,
                ];
            }
        }
        $current = self::all();
        if ($expected !== [] && $current === $expected) return;
        self::saveReports($assignments);
    }

    public static function diagnostics(): array
    {
        $path = self::path();
        if (!is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'detail' => 'فایل StaffAssignments.xlsx در مسیر تنظیم‌شده قابل خواندن نیست.'];
        }
        try {
            $rows = self::all();
            return ['ok' => true, 'detail' => 'فایل تخصیص پرسنل قابل خواندن است؛ ' . count($rows) . ' ردیف ثبت شده است.'];
        } catch (Throwable $exception) {
            return ['ok' => false, 'detail' => $exception->getMessage()];
        }
    }
}

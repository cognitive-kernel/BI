<?php
declare(strict_types=1);

final class PowerBiData
{
    private static ?PDO $dwh = null;
    private static ?array $excelRowsCache = null;
    private static array $reportWarnings = [];

    public static function reportWarnings(): array
    {
        return self::$reportWarnings;
    }

    private static function dwh(): PDO
    {
        if (self::$dwh instanceof PDO) return self::$dwh;

        $host = (string) envv('DWH_HOST', '192.168.1.76');
        $database = (string) envv('DWH_DATABASE', 'DWH');
        $encrypt = filter_var(envv('DWH_ENCRYPT', 'true'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        $trust = filter_var(envv('DWH_TRUST_SERVER_CERTIFICATE', 'true'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        $dsn = "sqlsrv:Server={$host};Database={$database};Encrypt={$encrypt};TrustServerCertificate={$trust}";

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (defined('PDO::SQLSRV_ATTR_QUERY_TIMEOUT')) {
            $options[constant('PDO::SQLSRV_ATTR_QUERY_TIMEOUT')] = 30;
        }

        self::$dwh = new PDO(
            $dsn,
            (string) envv('DWH_USERNAME', ''),
            (string) envv('DWH_PASSWORD', ''),
            $options
        );
        return self::$dwh;
    }

    private static function cacheDirectory(): string
    {
        $directory = BASE_PATH . '/storage/cache';
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('امکان ایجاد پوشه cache وجود ندارد.');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('پوشه storage/cache دسترسی نوشتن ندارد.');
        }
        return $directory;
    }

    private static function readCache(string $key, int $ttl): ?array
    {
        $file = self::cacheDirectory() . '/' . $key . '.json';
        if (!is_file($file) || filemtime($file) < time() - $ttl) return null;
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    private static function writeCache(string $key, array $data): void
    {
        $file = self::cacheDirectory() . '/' . $key . '.json';
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // LOCK_EX avoids replace/rename differences between Linux and Windows/XAMPP.
        if (file_put_contents($file, $json, LOCK_EX) === false) {
            throw new RuntimeException('ذخیره cache گزارش ناموفق بود.');
        }
    }

    public static function daysInJalaliMonth(int $month): int
    {
        if ($month < 1 || $month > 12) throw new InvalidArgumentException('ماه شمسی باید بین ۱ تا ۱۲ باشد.');
        if ($month <= 6) return 31;
        if ($month <= 11) return 30;
        return 29; // Matches the original Power BI calculated column Days_In_Month.
    }

    public static function targetToDate(float $target, int $daysInMonth, int $lastDay): float
    {
        if ($daysInMonth <= 0) throw new InvalidArgumentException('تعداد روزهای ماه باید مثبت باشد.');
        if ($lastDay < 0 || $lastDay > $daysInMonth) {
            throw new InvalidArgumentException('روز سپری‌شده خارج از محدوده ماه است.');
        }
        return ($target / $daysInMonth) * $lastDay;
    }

    public static function attainmentPercent(float $actual, float $target): float
    {
        return $target > 0 ? ($actual / $target) * 100 : 0.0;
    }

    /**
     * RANKX over the assigned sellers uses descending SKIP ranking:
     * 1, 1, 3, 4 for values [1000, 1000, 700, 0].
     */
    public static function competitionRanks(array $valuesBySeller): array
    {
        $values = array_map('floatval', $valuesBySeller);
        $ranks = [];
        foreach ($values as $sellerId => $value) {
            $rank = 1;
            foreach ($values as $otherValue) {
                if ($otherValue > $value) $rank++;
            }
            $ranks[(int) $sellerId] = $rank;
        }
        return $ranks;
    }

    private static function excelRows(): array
    {
        if (self::$excelRowsCache !== null) return self::$excelRowsCache;
        if (!class_exists('PhpOffice' . chr(92) . 'PhpSpreadsheet' . chr(92) . 'IOFactory')) {
            throw new RuntimeException('وابستگی‌های Composer نصب نشده‌اند؛ ابتدا composer install را اجرا کنید.');
        }
        $path = (string) envv('TARGET_XLSX', '\\\\192.168.1.76\\Share\\Target.xlsx');
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('فایل Target.xlsx در مسیر تنظیم‌شده قابل خواندن نیست: ' . ($path ?: '(خالی)'));
        }

        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        try {
            $sheet = $book->getSheetByName((string) envv('TARGET_SHEET', 'Target'));
            if (!$sheet) throw new RuntimeException('Sheet با نام Target در فایل Excel پیدا نشد.');

            $rawRows = $sheet->toArray(null, true, true, true);
            if (!$rawRows) return self::$excelRowsCache = [];

            $headerRow = array_shift($rawRows);
            $headers = [];
            foreach ($headerRow as $column => $name) {
                $name = trim((string) $name);
                if ($name !== '') $headers[$column] = $name;
            }

            foreach (['Seller_ID_BK', 'Seller_Name', 'Target', 'Year', 'Month'] as $required) {
                if (!in_array($required, $headers, true)) {
                    throw new RuntimeException("ستون ضروری {$required} در شیت Target وجود ندارد.");
                }
            }

            $out = [];
            foreach ($rawRows as $row) {
                $record = [];
                foreach ($headers as $column => $name) $record[$name] = $row[$column] ?? null;

                $sellerId = (int) ($record['Seller_ID_BK'] ?? 0);
                $sellerName = trim((string) ($record['Seller_Name'] ?? ''));
                if ($sellerId <= 0 || $sellerName === '') continue;

                $monthDigits = preg_replace('/[^0-9]/', '', trim((string) ($record['Month'] ?? '')));
                $month = str_pad($monthDigits, 2, '0', STR_PAD_LEFT);
                if ($month === '00' || (int) $month > 12) continue;

                $out[] = [
                    'seller_id' => $sellerId,
                    'seller_name' => $sellerName,
                    'year' => (int) ($record['Year'] ?? 0),
                    'month' => $month,
                    'target' => (float) ($record['Target'] ?? 0),
                ];
            }
            self::$excelRowsCache = $out;
            return $out;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public static function excelStaff(): array
    {
        $staff = [];
        foreach (self::excelRows() as $row) {
            $staff[$row['seller_id']] = [
                'seller_id' => $row['seller_id'],
                'seller_name' => $row['seller_name'],
            ];
        }
        return array_values($staff);
    }

    public static function targets(int $year, string $month): array
    {
        $month = str_pad((string) (int) $month, 2, '0', STR_PAD_LEFT);
        $path = (string) envv('TARGET_XLSX', '\\\\192.168.1.76\\Share\\Target.xlsx');
        $fileVersion = is_file($path) ? ((string) filemtime($path) . ':' . (string) filesize($path)) : 'missing';
        $cacheKey = 'targets_' . $year . '_' . $month . '_' . hash('sha1', $path . ':' . $fileVersion);
        $cached = self::readCache($cacheKey, 300);
        if ($cached !== null) return $cached;

        $targets = [];
        foreach (self::excelRows() as $row) {
            if ($row['year'] === $year && $row['month'] === $month) {
                // Target is one row per seller and selected Year/Month in the PBIX source.
                $targets[$row['seller_id']] = $row;
            }
        }
        $result = array_values($targets);
        self::writeCache($cacheKey, $result);
        return $result;
    }

    /**
     * Power BI's Total_price is a DAX calculated column:
     * IF(Is_Return = FALSE(), Net_Price, -Net_Price).
     * Invoice status filtering belongs to Target[Sale], not this calculated column.
     */
    public static function sales(array $sellerIds, int $year, string $month): array
    {
        $sellerIds = array_values(array_unique(array_filter(
            array_map('intval', $sellerIds),
            static fn($id) => $id > 0
        )));
        if (!$sellerIds) return [];

        $monthNumber = (int) $month;
        $ttl = max(15, (int) envv('REPORT_CACHE_SECONDS', 60));
        $cacheKey = 'sales_' . hash('sha256', implode(',', $sellerIds) . "_{$year}_{$monthNumber}");
        $cached = self::readCache($cacheKey, $ttl);
        if ($cached !== null) return $cached;

        $placeholders = implode(',', array_fill(0, count($sellerIds), '?'));
        $sql = "
            SELECT
                f.Seller_ID AS seller_id,
                SUM(CASE WHEN f.Is_Return = 1 THEN -f.Net_Price ELSE f.Net_Price END) AS sale_amount,
                COUNT(DISTINCT f.Invoice_ID) AS invoice_count,
                COUNT(DISTINCT f.Customer_ID) AS customer_count,
                COUNT(DISTINCT f.Invoice_Item_ID) AS invoice_item_count
            FROM sale.Fact_Invoice AS f
            INNER JOIN sale.Dim_Seller AS s
                ON s.Seller_ID_BK = f.Seller_ID
            INNER JOIN sale.Dim_Date AS d
                ON d.MiladiDateKey = f.Gr_Date
            WHERE s.Seller_ID_BK IN ({$placeholders})
              AND d.jyear = ?
              AND d.jmonthN = ?
              AND (f.Invoice_Status NOT IN (1, 6) OR f.Invoice_Status IS NULL)
            GROUP BY f.Seller_ID
        ";

        $statement = self::dwh()->prepare($sql);
        $statement->execute(array_merge($sellerIds, [$year, $monthNumber]));

        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $result[(int) $row['seller_id']] = $row;
        }
        self::writeCache($cacheKey, $result);
        return $result;
    }

    /**
     * Max day in the original PBIX is calculated from all Fact_Invoice records
     * for the selected Jalali year/month, without the Invoice_Status exclusion.
     */
    public static function lastSaleDay(int $year, string $month): int
    {
        $monthNumber = (int) $month;
        $cacheKey = "last_day_{$year}_{$monthNumber}";
        $cached = self::readCache($cacheKey, 120);
        if ($cached !== null) return (int) ($cached['day'] ?? 0);

        $sql = "
            SELECT MAX(d.J_Day) AS last_day
            FROM sale.Fact_Invoice AS f
            INNER JOIN sale.Dim_Date AS d
                ON d.MiladiDateKey = f.Gr_Date
            WHERE d.jyear = ? AND d.jmonthN = ?
        ";
        $statement = self::dwh()->prepare($sql);
        $statement->execute([$year, $monthNumber]);
        $day = (int) ($statement->fetchColumn() ?: 0);
        $day = max(0, min(self::daysInJalaliMonth($monthNumber), $day));

        self::writeCache($cacheKey, ['day' => $day]);
        return $day;
    }

    public static function lastUpdated(): ?string
    {
        $cached = self::readCache('last_etl_update', 60);
        if ($cached !== null) return $cached['value'] ?? null;

        $query = self::dwh()->query('SELECT MIN(Last_Date) AS last_updated FROM dbo.Last_ETL_Date');
        $value = $query->fetchColumn();
        $value = $value ? (string) $value : null;
        self::writeCache('last_etl_update', ['value' => $value]);
        return $value;
    }

    public static function diagnostics(): array
    {
        $checks = [];
        $drivers = PDO::getAvailableDrivers();
        $checks['php_pdo_sqlsrv'] = [
            'ok' => in_array('sqlsrv', $drivers, true),
            'detail' => in_array('sqlsrv', $drivers, true)
                ? 'درایور PDO_SQLSRV فعال است.'
                : 'درایور PDO_SQLSRV نصب یا فعال نیست.',
        ];
        $checks['php_pdo_sqlite'] = [
            'ok' => extension_loaded('pdo_sqlite'),
            'detail' => extension_loaded('pdo_sqlite') ? 'افزونه SQLite فعال است.' : 'افزونه pdo_sqlite فعال نیست.',
        ];
        $checks['php_intl'] = [
            'ok' => extension_loaded('intl'),
            'detail' => extension_loaded('intl') ? 'افزونه تاریخ شمسی فعال است.' : 'افزونه intl فعال نیست.',
        ];
        $checks['php_mbstring'] = [
            'ok' => extension_loaded('mbstring'),
            'detail' => extension_loaded('mbstring') ? 'افزونه پردازش متن فعال است.' : 'افزونه mbstring فعال نیست.',
        ];

        try {
            $people = self::excelStaff();
            $checks['excel'] = [
                'ok' => count($people) > 0,
                'detail' => count($people) > 0
                    ? count($people) . ' پرسنل از فایل Target.xlsx خوانده شد.'
                    : 'فایل و شیت باز شدند اما پرسنلی در داده‌ها پیدا نشد.',
            ];
        } catch (Throwable $exception) {
            $checks['excel'] = ['ok' => false, 'detail' => $exception->getMessage()];
        }

        try {
            $query = self::dwh()->query(
                'SELECT TOP (0)
                    f.Seller_ID, f.Net_Price, f.Is_Return, f.Invoice_Status,
                    f.Invoice_ID, f.Customer_ID, f.Invoice_Item_ID, f.Gr_Date,
                    s.Seller_ID_BK, d.MiladiDateKey, d.jyear, d.jmonthN, d.J_Day
                 FROM sale.Fact_Invoice AS f
                 INNER JOIN sale.Dim_Seller AS s ON s.Seller_ID_BK = f.Seller_ID
                 INNER JOIN sale.Dim_Date AS d ON d.MiladiDateKey = f.Gr_Date'
            );
            $query->closeCursor();
            $checks['dwh_sales'] = [
                'ok' => true,
                'detail' => 'اتصال DWH برقرار است و جداول و ستون‌های موردنیاز گزارش فروش قابل خواندن هستند.',
            ];
        } catch (Throwable $exception) {
            $checks['dwh_sales'] = ['ok' => false, 'detail' => $exception->getMessage()];
        }

        try {
            $query = self::dwh()->query('SELECT TOP (0) ID, ETL_Name, Last_Date FROM dbo.Last_ETL_Date');
            $query->closeCursor();
            $checks['dwh_etl'] = [
                'ok' => true,
                'detail' => 'جدول dbo.Last_ETL_Date و ستون‌های موردنیاز قابل خواندن هستند.',
            ];
        } catch (Throwable $exception) {
            $checks['dwh_etl'] = ['ok' => false, 'detail' => $exception->getMessage()];
        }

        $imageDirectory = (string) envv('TARGET_PICTURES', '\\\\192.168.1.76\\Share\\Target_pic');
        $realDirectory = $imageDirectory !== '' ? realpath($imageDirectory) : false;
        if ($realDirectory === false || !is_dir($realDirectory) || !is_readable($realDirectory)) {
            $checks['photos'] = [
                'ok' => false,
                'detail' => 'پوشه Target_pic وجود ندارد یا حساب سرویس وب اجازه خواندن آن را ندارد.',
            ];
        } else {
            $files = glob($realDirectory . DIRECTORY_SEPARATOR . '*') ?: [];
            $imageCount = 0;
            foreach ($files as $file) {
                if (is_file($file) && preg_match('/^\\d+\\.(jpg|jpeg|png|gif|webp)$/i', basename($file))) $imageCount++;
            }
            $checks['photos'] = [
                'ok' => $imageCount > 0,
                'detail' => $imageCount > 0
                    ? $imageCount . ' فایل تصویر شماره‌گذاری‌شده پیدا شد.'
                    : 'پوشه قابل خواندن است اما تصویرهایی با نام رتبه (مانند 1.jpg) پیدا نشد.',
            ];
        }

        return $checks;
    }

    private static function seedDefaults(string $reportKey): void
    {
        global $pdo;
        if (!in_array($reportKey, ['store', 'project'], true)) {
            throw new InvalidArgumentException('نوع گزارش نامعتبر است.');
        }

        $pdo->prepare('INSERT OR IGNORE INTO report_config(report_key, defaults_seeded) VALUES(?, 0)')
            ->execute([$reportKey]);
        $query = $pdo->prepare('SELECT defaults_seeded FROM report_config WHERE report_key = ?');
        $query->execute([$reportKey]);
        if ((int) $query->fetchColumn() === 1) return;

        // Initialize all source employees; later assignments are controlled by settings.
        // If Excel is temporarily unavailable, keep existing assignments and retry seeding later.
        try {
            $defaultStaff = self::excelStaff();
        } catch (Throwable $exception) {
            self::$reportWarnings[] = 'خواندن فهرست اولیه پرسنل از Target.xlsx ناموفق بود: ' . $exception->getMessage();
            return;
        }
        $insert = $pdo->prepare(
            'INSERT OR IGNORE INTO report_staff(report_key, seller_id, seller_name, sort_order, active)
             VALUES (?, ?, ?, ?, 1)'
        );
        $order = 0;
        foreach ($defaultStaff as $person) {
            $insert->execute([$reportKey, $person['seller_id'], $person['seller_name'], $order++]);
        }

        $pdo->prepare('UPDATE report_config SET defaults_seeded = 1 WHERE report_key = ?')
            ->execute([$reportKey]);
    }

    public static function report(string $reportKey, int $year, string $month): array
    {
        global $pdo;
        self::$reportWarnings = [];
        self::seedDefaults($reportKey);

        $query = $pdo->prepare(
            'SELECT seller_id, seller_name
             FROM report_staff
             WHERE report_key = ? AND active = 1
             ORDER BY sort_order, seller_name'
        );
        $query->execute([$reportKey]);
        $staff = $query->fetchAll();

        try {
            $sourceTargets = self::targets($year, $month);
        } catch (Throwable $exception) {
            $sourceTargets = [];
            self::$reportWarnings[] = 'خواندن هدف‌ها از Target.xlsx ناموفق بود: ' . $exception->getMessage();
        }
        $targetMap = [];
        foreach ($sourceTargets as $target) {
            $targetMap[(int) $target['seller_id']] = $target;
        }

        $overrides = $pdo->prepare(
            'SELECT seller_id, target_amount
             FROM report_targets
             WHERE report_key = ? AND year = ? AND month = ?'
        );
        $overrides->execute([$reportKey, $year, str_pad((string) (int) $month, 2, '0', STR_PAD_LEFT)]);
        foreach ($overrides->fetchAll() as $target) {
            $id = (int) $target['seller_id'];
            $targetMap[$id] = array_merge(
                $targetMap[$id] ?? ['seller_id' => $id, 'seller_name' => ''],
                ['target' => (float) $target['target_amount']]
            );
        }

        // The report population is defined by active assignments in settings.
        // Load sales and calculate ranks for every assigned seller, including
        // sellers who have no Target.xlsx row for the selected month.
        $staffIds = array_values(array_unique(array_map(
            static fn($person) => (int) $person['seller_id'],
            $staff
        )));
        $salesAvailable = true;
        try {
            $allSales = self::sales($staffIds, $year, $month);
        } catch (Throwable $exception) {
            $allSales = [];
            $salesAvailable = false;
            self::$reportWarnings[] = 'اتصال یا خواندن فروش از DWH ناموفق بود؛ اطلاعات فروش تا برقراری اتصال در دسترس نیست: ' . $exception->getMessage();
        }
        $rankValues = [];
        foreach ($staffIds as $id) {
            $rankValues[$id] = (float) ($allSales[$id]['sale_amount'] ?? 0);
        }
        $rankBySeller = self::competitionRanks($rankValues);

        $lastDay = 0;
        if ($salesAvailable) {
            try {
                $lastDay = self::lastSaleDay($year, $month);
            } catch (Throwable $exception) {
                self::$reportWarnings[] = 'دریافت روز آخر فروش از DWH ناموفق بود: ' . $exception->getMessage();
            }
        }
        $daysInMonth = self::daysInJalaliMonth((int) $month);
        $rows = [];
        foreach ($staff as $person) {
            $id = (int) $person['seller_id'];
            // Every active seller assigned in settings must appear, even when the source Target.xlsx has no row for this month.
            $target = (float) ($targetMap[$id]['target'] ?? 0);
            $sale = (float) ($allSales[$id]['sale_amount'] ?? 0);
            $targetToday = self::targetToDate($target, $daysInMonth, $lastDay);

            $rows[] = [
                'seller_id' => $id,
                'seller_name' => $person['seller_name'],
                'target' => $target,
                'sale' => $sale,
                'sales_available' => $salesAvailable,
                'progress' => self::attainmentPercent($sale, $target),
                'target_today' => $targetToday,
                'daily_progress' => self::attainmentPercent($sale, $targetToday),
                'last_sale_day' => $lastDay,
                'days_in_month' => $daysInMonth,
                'invoice_count' => (int) ($allSales[$id]['invoice_count'] ?? 0),
                'customer_count' => (int) ($allSales[$id]['customer_count'] ?? 0),
                'invoice_item_count' => (int) ($allSales[$id]['invoice_item_count'] ?? 0),
                'rank' => (int) ($rankBySeller[$id] ?? count($rankValues) + 1),
            ];
        }
        usort($rows, static fn($a, $b) => [$a['rank'], $a['seller_name']] <=> [$b['rank'], $b['seller_name']]);
        return $rows;
    }
}

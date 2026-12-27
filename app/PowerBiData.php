<?php
declare(strict_types=1);

final class PowerBiData
{
    private static ?PDO $dwh = null;

    private static function dwh(): PDO
    {
        if (self::$dwh instanceof PDO) return self::$dwh;

        $host = (string) envv('DWH_HOST', '.');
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
        $temporary = $file . '.' . bin2hex(random_bytes(5)) . '.tmp';
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $json, LOCK_EX) === false || !rename($temporary, $file)) {
            @unlink($temporary);
            throw new RuntimeException('ذخیره cache گزارش ناموفق بود.');
        }
    }

    private static function excelRows(): array
    {
        $path = (string) envv('TARGET_XLSX', '');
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
            if (!$rawRows) return [];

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

                $monthValue = trim((string) ($record['Month'] ?? ''));
                $monthDigits = preg_replace('/[^0-9]/', '', $monthValue);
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
        $cacheKey = "targets_{$year}_{$month}";
        $cached = self::readCache($cacheKey, 300);
        if ($cached !== null) return $cached;

        $targets = [];
        foreach (self::excelRows() as $row) {
            if ($row['year'] === $year && $row['month'] === $month) {
                $targets[$row['seller_id']] = $row;
            }
        }
        $result = array_values($targets);
        self::writeCache($cacheKey, $result);
        return $result;
    }

    /**
     * Power BI defines Total_price as a DAX calculated column:
     * IF(Is_Return = FALSE(), Net_Price, -Net_Price).
     * It is not a physical SQL column, so the same expression must be
     * calculated in SQL instead of selecting a nonexistent Total_price field.
     */
    public static function sales(array $sellerIds, int $year, string $month): array
    {
        $sellerIds = array_values(array_unique(array_filter(array_map('intval', $sellerIds), static fn($id) => $id > 0)));
        if (!$sellerIds) return [];

        $month = (int) $month;
        $ttl = max(15, (int) envv('REPORT_CACHE_SECONDS', 60));
        $cacheKey = 'sales_' . hash('sha256', implode(',', $sellerIds) . "_{$year}_{$month}");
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
              AND f.Invoice_Status NOT IN (1, 6)
            GROUP BY f.Seller_ID
        ";

        $statement = self::dwh()->prepare($sql);
        $statement->execute(array_merge($sellerIds, [$year, $month]));

        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $result[(int) $row['seller_id']] = $row;
        }

        self::writeCache($cacheKey, $result);
        return $result;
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

        $allowedNames = $reportKey === 'store'
            ? ['فاطمه بیات', 'مهسا طیبی', 'سبا ایمانی', 'نگار امینی', 'مرضیه سعیدی', 'فاطمه محمدیاری']
            : ['جلال کاویانی'];

        $insert = $pdo->prepare(
            'INSERT OR IGNORE INTO report_staff(report_key, seller_id, seller_name, sort_order, active)
             VALUES (?, ?, ?, ?, 1)'
        );
        $order = 0;
        foreach (self::excelStaff() as $person) {
            if (in_array($person['seller_name'], $allowedNames, true)) {
                $insert->execute([$reportKey, $person['seller_id'], $person['seller_name'], $order++]);
            }
        }

        $pdo->prepare('UPDATE report_config SET defaults_seeded = 1 WHERE report_key = ?')
            ->execute([$reportKey]);
    }

    public static function report(string $reportKey, int $year, string $month): array
    {
        global $pdo;
        self::seedDefaults($reportKey);

        $query = $pdo->prepare(
            'SELECT seller_id, seller_name
             FROM report_staff
             WHERE report_key = ? AND active = 1
             ORDER BY sort_order, seller_name'
        );
        $query->execute([$reportKey]);
        $staff = $query->fetchAll();

        $targetMap = [];
        foreach (self::targets($year, $month) as $target) {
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

        // Power BI ranks Target rows across the full Excel target roster for the selected month,
        // not only the subset enabled for the current report page.
        $allPeople = self::excelStaff();
        $allIds = array_map(static fn($person) => (int) $person['seller_id'], $allPeople);
        $sales = self::sales($allIds, $year, $month);

        $rankValues = [];
        foreach ($allIds as $id) $rankValues[] = (float) ($sales[$id]['sale_amount'] ?? 0);
        $distinctValues = array_values(array_unique($rankValues));
        rsort($distinctValues, SORT_NUMERIC);
        $rankBySeller = [];
        foreach ($allIds as $id) {
            $value = (float) ($sales[$id]['sale_amount'] ?? 0);
            $rankBySeller[$id] = array_search($value, $distinctValues, true) + 1;
        }

        $rows = [];
        foreach ($staff as $person) {
            $id = (int) $person['seller_id'];
            $target = (float) ($targetMap[$id]['target'] ?? 0);
            $sale = (float) ($sales[$id]['sale_amount'] ?? 0);
            $rows[] = [
                'seller_id' => $id,
                'seller_name' => $person['seller_name'],
                'target' => $target,
                'sale' => $sale,
                'progress' => $target > 0 ? ($sale / $target) * 100 : 0,
                'invoice_count' => (int) ($sales[$id]['invoice_count'] ?? 0),
                'customer_count' => (int) ($sales[$id]['customer_count'] ?? 0),
                'invoice_item_count' => (int) ($sales[$id]['invoice_item_count'] ?? 0),
                'rank' => (int) ($rankBySeller[$id] ?? count($allIds) + 1),
            ];
        }
        return $rows;
    }
}

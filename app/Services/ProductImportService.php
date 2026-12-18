<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Repositories\ProductRepository;
use Shuchkin\SimpleXLSX;
use Shuchkin\SimpleXLSXGen;

/**
 * Bulk product import via Excel (.xlsx) or CSV (UTF-8) with staged preview & template export (FR-01).
 */
final class ProductImportService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_ROWS = 2000;

    /** Canonical column order matching downloadable templates. */
    public const COLUMNS = [
        'sku' => 'کد کالا (SKU)*',
        'name' => 'نام محصول*',
        'price_retail' => 'قیمت حضوری*',
        'price_online' => 'قیمت اینترنتی',
        'price_wholesale' => 'قیمت عمده',
        'stock_qty' => 'موجودی اولیه',
        'low_stock_threshold' => 'آستانه هشدار',
        'unit' => 'واحد',
        'gaz_type' => 'نوع گز',
        'nut_type' => 'نوع مغز',
        'nut_percentage' => 'درصد مغز',
        'weight_grams' => 'وزن (گرم)',
        'packaging_type' => 'نوع بسته‌بندی',
        'description' => 'توضیحات',
    ];

    public function __construct(
        private readonly string $basePath,
        private readonly string $codeRoot,
        private readonly Database $db,
        private readonly ProductRepository $products,
        private readonly ProductService $productService,
        private readonly AuditLogger $audit
    ) {
    }

    /** @return array{bytes:string, content_type:string, filename:string} */
    public function buildTemplate(string $format = 'xlsx'): array
    {
        $headers = array_values(self::COLUMNS);
        $sample1 = ['GZ-LP-42', 'گز لقمه‌ای پسته ۴۲٪', 680000, 650000, 560000, 40, 10, 'جعبه', 'لقمه‌ای', 'پسته', 42, 450, 'کادویی', 'نمونه ردیف ۱'];
        $sample2 = ['GZ-AP-32', 'گز آردی بادام ۳۲٪', 490000, 0, 410000, 25, 8, 'جعبه', 'آردی', 'بادام', 32, 500, 'مقوایی', ''];

        if ($format === 'csv') {
            $fp = fopen('php://temp', 'r+b');
            fwrite($fp, "\xEF\xBB\xBF");
            fputcsv($fp, $headers);
            fputcsv($fp, $sample1);
            fputcsv($fp, $sample2);
            rewind($fp);
            $csv = (string) stream_get_contents($fp);
            fclose($fp);
            return [
                'bytes' => $csv,
                'content_type' => 'text/csv; charset=utf-8',
                'filename' => 'products-import-template.csv',
            ];
        }

        $this->ensureVendor();
        $bytes = (string) SimpleXLSXGen::fromArray([$headers, $sample1, $sample2]);
        return [
            'bytes' => $bytes,
            'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'filename' => 'products-import-template.xlsx',
        ];
    }

    /**
     * Parse and validate raw file bytes + extension, returning staged preview token and row breakdown.
     *
     * @return array{
     *   token:string,
     *   total_rows:int,
     *   valid_count:int,
     *   error_count:int,
     *   mode:string,
     *   rows:array<int, array<string, mixed>>
     * }
     */
    public function stagePreview(string $fileBytes, string $originalName, string $mode = 'upsert'): array
    {
        $mode = in_array($mode, ['create_only', 'upsert'], true) ? $mode : 'upsert';
        $size = strlen($fileBytes);
        if ($size === 0) {
            throw new ValidationException(['file' => ['فایل انتخاب‌شده خالی است.']]);
        }
        if ($size > self::MAX_BYTES) {
            throw new ValidationException(['file' => ['حجم فایل نباید بیشتر از ۵ مگابایت باشد.']]);
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            throw new ValidationException(['file' => ['تنها فرمت‌های .xlsx و .csv مجاز هستند.']]);
        }

        $rawRows = $ext === 'xlsx' ? $this->parseXlsx($fileBytes) : $this->parseCsv($fileBytes);
        if (count($rawRows) < 2) {
            throw new ValidationException(['file' => ['فایل باید شامل سطر عنوان و حداقل یک ردیف داده باشد.']]);
        }

        $dataRows = array_slice($rawRows, 1);
        if (count($dataRows) > self::MAX_ROWS) {
            throw new ValidationException(['file' => ['حداکثر تعداد مجاز ردیف در هر بار ورود ' . self::MAX_ROWS . ' عدد است.']]);
        }

        $keys = array_keys(self::COLUMNS);
        $seenSkus = [];
        $previewRows = [];
        $validPayloads = [];
        $validCount = 0;
        $errorCount = 0;

        foreach ($dataRows as $idx => $cells) {
            $lineNo = $idx + 2;
            $cells = array_values((array) $cells);
            $joined = trim(implode('', array_map(static fn($v): string => trim((string) $v), $cells)));
            if ($joined === '') {
                continue;
            }

            $assoc = [];
            foreach ($keys as $ci => $k) {
                $assoc[$k] = trim((string) ($cells[$ci] ?? ''));
            }

            $rowErrors = [];
            $sku = strtoupper(Digits::toLatin($assoc['sku']));
            if ($sku === '' || preg_match('/^[A-Z0-9_-]{2,64}$/', $sku) !== 1) {
                $rowErrors[] = 'کد کالا (SKU) نامعتبر است (حروف لاتین، عدد، خط تیره یا _).';
            } elseif (isset($seenSkus[$sku])) {
                $rowErrors[] = 'کد کالا در فایل تکراری است (ردیف ' . $seenSkus[$sku] . ').';
            } else {
                $seenSkus[$sku] = $lineNo;
            }

            $name = $assoc['name'];
            if (mb_strlen($name) < 2 || mb_strlen($name) > 190) {
                $rowErrors[] = 'نام محصول باید بین ۲ تا ۱۹۰ کاراکتر باشد.';
            }

            $priceRetail = $this->parseOptionalInt($assoc['price_retail'], 'قیمت حضوری', $rowErrors, true);
            $priceOnline = $this->parseOptionalInt($assoc['price_online'], 'قیمت اینترنتی', $rowErrors, false);
            $priceWholesale = $this->parseOptionalInt($assoc['price_wholesale'], 'قیمت عمده', $rowErrors, false);
            $stockQty = $this->parseOptionalInt($assoc['stock_qty'], 'موجودی اولیه', $rowErrors, false);
            $lowStock = $this->parseOptionalInt($assoc['low_stock_threshold'], 'آستانه هشدار', $rowErrors, false, 10);
            $nutPct = $this->parseOptionalInt($assoc['nut_percentage'], 'درصد مغز', $rowErrors, false);
            $weight = $this->parseOptionalInt($assoc['weight_grams'], 'وزن', $rowErrors, false);

            if ($nutPct > 100) {
                $rowErrors[] = 'درصد مغز نباید بیشتر از ۱۰۰ باشد.';
            }

            $gazType = Digits::normalizePersianText($assoc['gaz_type']);
            if ($gazType !== '' && !in_array($gazType, ProductService::GAZ_TYPES, true)) {
                $rowErrors[] = 'نوع گز نامعتبر است (' . implode('، ', ProductService::GAZ_TYPES) . ').';
            }
            $nutType = Digits::normalizePersianText($assoc['nut_type']);
            if ($nutType !== '' && !in_array($nutType, ProductService::NUT_TYPES, true)) {
                $rowErrors[] = 'نوع مغز نامعتبر است (' . implode('، ', ProductService::NUT_TYPES) . ').';
            }

            $existing = $sku !== '' ? $this->products->findBySku($sku) : null;
            $action = $existing !== null ? 'update' : 'create';
            if ($existing !== null && $mode === 'create_only') {
                $rowErrors[] = 'کد کالا قبلاً در سیستم ثبت شده است (حالت فقط افزودن).';
            }

            $payload = [
                'sku' => $sku,
                'name' => $name,
                'price_retail' => $priceRetail,
                'price_online' => $priceOnline,
                'price_wholesale' => $priceWholesale,
                'stock_qty' => $stockQty,
                'low_stock_threshold' => $lowStock,
                'unit' => $assoc['unit'] !== '' ? $assoc['unit'] : 'جعبه',
                'gaz_type' => $gazType,
                'nut_type' => $nutType,
                'nut_percentage' => $nutPct > 0 ? $nutPct : null,
                'weight_grams' => $weight > 0 ? $weight : null,
                'packaging_type' => $assoc['packaging_type'],
                'description' => $assoc['description'],
                'is_active' => 1,
            ];

            $isValid = $rowErrors === [];
            if ($isValid) {
                $validCount++;
                $validPayloads[] = [
                    'line' => $lineNo,
                    'action' => $action,
                    'existing_id' => $existing !== null ? (int) $existing['id'] : null,
                    'payload' => $payload,
                ];
            } else {
                $errorCount++;
            }

            $previewRows[] = [
                'line' => $lineNo,
                'sku' => $sku !== '' ? $sku : $assoc['sku'],
                'name' => $name,
                'price_retail' => $priceRetail,
                'stock_qty' => $stockQty,
                'action' => $action,
                'valid' => $isValid,
                'errors' => $rowErrors,
            ];
        }

        if ($previewRows === []) {
            throw new ValidationException(['file' => ['هیچ ردیف غیرخالی در فایل یافت نشد.']]);
        }

        $token = bin2hex(random_bytes(16));
        $dir = $this->stagingDir();
        file_put_contents($dir . DIRECTORY_SEPARATOR . $token . '.json', json_encode([
            'mode' => $mode,
            'created_at' => time(),
            'items' => $validPayloads,
        ], JSON_UNESCAPED_UNICODE));

        return [
            'token' => $token,
            'total_rows' => count($previewRows),
            'valid_count' => $validCount,
            'error_count' => $errorCount,
            'mode' => $mode,
            'rows' => $previewRows,
        ];
    }

    /**
     * Commit all validated rows from a staged preview token inside a single atomic transaction.
     *
     * @param array<string, mixed> $actor
     * @return array{created:int, updated:int}
     */
    public function commit(array $actor, string $token, ?Request $request = null): array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            throw new ValidationException(['token' => ['شناسه پیش‌نمایش نامعتبر یا منقضی است.']]);
        }
        $dir = realpath($this->stagingDir());
        $file = $dir !== false ? realpath($dir . DIRECTORY_SEPARATOR . $token . '.json') : false;
        if ($dir === false || $file === false || !str_starts_with($file, $dir . DIRECTORY_SEPARATOR) || !is_file($file)) {
            throw new ValidationException(['token' => ['فایل پیش‌نمایش یافت نشد یا قبلاً اجرا شده است.']]);
        }

        $staged = json_decode((string) file_get_contents($file), true);
        @unlink($file);

        if (!is_array($staged) || empty($staged['items']) || !is_array($staged['items'])) {
            throw new ValidationException(['token' => ['هیچ ردیف معتبری برای ثبت وجود ندارد.']]);
        }
        if (time() - (int) ($staged['created_at'] ?? 0) > 3600) {
            throw new ValidationException(['token' => ['مهلت پیش‌نمایش به پایان رسیده است؛ لطفاً دوباره فایل را بارگذاری کنید.']]);
        }

        $mode = (string) ($staged['mode'] ?? 'upsert');
        $created = 0;
        $updated = 0;

        $this->db->writeTransaction(function () use ($actor, $staged, $mode, &$created, &$updated): void {
            foreach ($staged['items'] as $entry) {
                $payload = (array) $entry['payload'];
                $existing = $this->products->findBySku((string) $payload['sku']);
                if ($existing !== null) {
                    if ($mode === 'upsert') {
                        $this->productService->update($actor, (int) $existing['id'], $payload);
                        $updated++;
                    }
                } else {
                    $this->productService->create($actor, $payload);
                    $created++;
                }
            }
        });

        $this->audit->log($actor, 'product.bulk_imported', 'product', null, null, [
            'mode' => $mode,
            'created' => $created,
            'updated' => $updated,
        ], $request);

        return ['created' => $created, 'updated' => $updated];
    }

    /** @return array<int, array<int, mixed>> */
    private function parseXlsx(string $bytes): array
    {
        if (!str_starts_with($bytes, 'PK')) {
            throw new ValidationException(['file' => ['فایل اکسل انتخاب‌شده معتبر یا استاندارد (.xlsx) نیست.']]);
        }
        $this->ensureVendor();
        $xlsx = SimpleXLSX::parseData($bytes);
        if ($xlsx === false) {
            throw new ValidationException(['file' => ['خطا در خواندن فایل اکسل: ساختار فایل خراب است.']]);
        }
        return $xlsx->rows();
    }

    /** @return array<int, array<int, string>> */
    private function parseCsv(string $bytes): array
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        $fp = fopen('php://temp', 'r+b');
        fwrite($fp, $bytes);
        rewind($fp);
        $rows = [];
        while (($row = fgetcsv($fp)) !== false) {
            $rows[] = array_map(static fn($v): string => (string) ($v ?? ''), $row);
        }
        fclose($fp);
        return $rows;
    }

    /** @param string[] $errors */
    private function parseOptionalInt(string $raw, string $label, array &$errors, bool $required, int $default = 0): int
    {
        $clean = str_replace([',', ' ', '٬'], '', Digits::toLatin(trim($raw)));
        if ($clean === '') {
            if ($required) {
                $errors[] = "{$label} الزامی است.";
            }
            return $default;
        }
        if (preg_match('/^\d+(\.0+)?$/', $clean) !== 1) {
            $errors[] = "{$label} باید عدد صحیح نامنفی باشد.";
            return $default;
        }
        return (int) $clean;
    }

    private function stagingDir(): string
    {
        $dir = $this->basePath . '/storage/cache/imports';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private function ensureVendor(): void
    {
        $autoload = $this->codeRoot . '/vendor/autoload.php';
        if (!class_exists(SimpleXLSX::class) && is_file($autoload)) {
            require_once $autoload;
        }
    }
}

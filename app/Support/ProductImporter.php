<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * FR-01 — bulk product import (CSV + XLSX).
 * Pipeline: parse → normalize (Persian digits etc.) → validate per row → preview → commit.
 * Never writes to the database during parsing/preview.
 */
final class ProductImporter
{
    public const COLUMNS = [
        'sku', 'name', 'product_type', 'nut_type', 'nut_percent', 'weight_g', 'packaging',
        'base_price', 'price_online', 'price_wholesale', 'stock', 'low_stock_threshold', 'batch_no', 'expiry_date',
    ];

    public const TYPE_LABELS = ['loghmeh' => 'لقمه‌ای', 'ardi' => 'آردی', 'angabini' => 'انگبینی', 'sugar_free' => 'بدون قند', 'gift' => 'کادویی'];
    public const NUT_LABELS = ['pistachio' => 'پسته', 'almond' => 'بادام', 'mixed' => 'مخلوط', 'none' => 'بدون مغز'];

    private const MAX_ROWS = 2000;

    /** @return array{ok:bool, error?:string, headers?:array<int,string>, rows?:array<int,array<string,string>>} */
    public static function parseUpload(array $file): array
    {
        $cliFixture = PHP_SAPI === 'cli' && isset($file['tmp_name']) && is_readable((string)$file['tmp_name']);
        if (!$cliFixture && (!isset($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name']))) {
            return ['ok' => false, 'error' => 'فایل دریافت نشد.'];
        }
        if ($file['size'] > 8 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'حجم فایل بیش از ۸ مگابایت است.'];
        }
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext === 'xlsx') {
            return self::parseXlsx((string)$file['tmp_name']);
        }
        if ($ext === 'csv' || $ext === 'txt') {
            return self::parseCsv((string)$file['tmp_name']);
        }
        return ['ok' => false, 'error' => 'فرمت فایل باید CSV یا XLSX باشد.'];
    }

    /** @return array{ok:bool, error?:string, headers?:array<int,string>, rows?:array<int,array<string,string>>} */
    public static function parseCsv(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return ['ok' => false, 'error' => 'خواندن فایل ممکن نشد.'];
        }
        // Strip UTF-8 BOM
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $lines = explode("\n", $raw);
        $lines = array_values(array_filter($lines, static fn(string $l): bool => trim($l) !== ''));
        if ($lines === []) {
            return ['ok' => false, 'error' => 'فایل خالی است.'];
        }
        $delimiter = (substr_count($lines[0], ';') > substr_count($lines[0], ',')) ? ';' : ',';
        $headers = array_map(static fn($h) => self::normHeader((string)$h), str_getcsv($lines[0], $delimiter, '"', ''));
        $rows = [];
        $count = 0;
        foreach (array_slice($lines, 1) as $line) {
            $count++;
            if ($count > self::MAX_ROWS) {
                return ['ok' => false, 'error' => 'حداکثر ' . PersianText::toFa((string)self::MAX_ROWS) . ' ردیف در هر ایمپورت مجاز است.'];
            }
            $cols = str_getcsv($line, $delimiter, '"', '');
            $row = [];
            foreach ($headers as $i => $key) {
                $row[$key] = isset($cols[$i]) ? trim((string)$cols[$i]) : '';
            }
            $rows[] = $row;
        }
        return ['ok' => true, 'headers' => $headers, 'rows' => $rows];
    }

    /** @return array{ok:bool, error?:string, headers?:array<int,string>, rows?:array<int,array<string,string>>} */
    public static function parseXlsx(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'error' => 'افزونهٔ zip در PHP این سرور نصب نیست؛ لطفاً از فایل CSV استفاده کنید.'];
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return ['ok' => false, 'error' => 'فایل XLSX باز نشد (نام‌فایل/محتوا معتبر نیست).'];
        }
        try {
            // shared strings
            $shared = [];
            $ss = $zip->getFromName('xl/sharedStrings.xml');
            if ($ss !== false && $ss !== '') {
                $xml = @simplexml_load_string($ss);
                if ($xml !== false) {
                    foreach ($xml->si as $si) {
                        $text = '';
                        if (isset($si->t)) {
                            $text = (string)$si->t;
                        } else {
                            foreach ($si->r as $r) {
                                $text .= (string)$r->t;
                            }
                        }
                        $shared[] = $text;
                    }
                }
            }
            // find first worksheet
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                return ['ok' => false, 'error' => 'شیت اول در فایل XLSX یافت نشد.'];
            }
            $sheet = @simplexml_load_string($sheetXml);
            if ($sheet === false) {
                return ['ok' => false, 'error' => 'ساختار شیت XLSX نامعتبر است.'];
            }
            $matrix = [];
            foreach ($sheet->sheetData->row ?? [] as $rowNode) {
                $cells = [];
                foreach ($rowNode->c ?? [] as $cell) {
                    $ref = (string)$cell['r'];
                    $colIndex = self::colToIndex((string)preg_replace('/[0-9]+/', '', $ref));
                    $type = (string)($cell['t'] ?? '');
                    if ($type === 's') {
                        $value = $shared[(int)$cell->v] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = (string)($cell->is->t ?? '');
                    } else {
                        $value = (string)($cell->v ?? '');
                    }
                    $cells[$colIndex] = trim($value);
                }
                if ($cells !== []) {
                    ksort($cells);
                    $matrix[] = $cells;
                }
            }
            $zip->close();
            if ($matrix === []) {
                return ['ok' => false, 'error' => 'شیت اکسل خالی است.'];
            }
            $headerCells = array_shift($matrix);
            $headers = [];
            foreach ($headerCells as $idx => $h) {
                $headers[$idx] = self::normHeader((string)$h);
            }
            $rows = [];
            $count = 0;
            foreach ($matrix as $cells) {
                $count++;
                if ($count > self::MAX_ROWS) {
                    return ['ok' => false, 'error' => 'حداکثر ' . PersianText::toFa((string)self::MAX_ROWS) . ' ردیف در هر ایمپورت مجاز است.'];
                }
                $row = [];
                foreach ($headers as $idx => $key) {
                    $row[$key] = trim((string)($cells[$idx] ?? ''));
                }
                $rows[] = $row;
            }
            return ['ok' => true, 'headers' => array_values($headers), 'rows' => $rows];
        } catch (\Throwable $e) {
            $zip->close();
            return ['ok' => false, 'error' => 'خواندن XLSX با خطا مواجه شد: ' . $e->getMessage()];
        }
    }

    private static function normHeader(string $header): string
    {
        $h = trim(PersianText::toEn(mb_strtolower($header)));
        $h = str_replace([' ', '-', '.', '‌'], '_', $h);
        // common Persian header aliases → canonical
        $aliases = [
            'نام' => 'name', 'محصول' => 'name', 'نام_محصول' => 'name', 'کد' => 'sku', 'کد_محصول' => 'sku', 'شناسه' => 'sku',
            'نوع' => 'product_type', 'نوع_محصول' => 'product_type', 'مغز' => 'nut_type', 'نوع_مغز' => 'nut_type',
            'درصد_مغز' => 'nut_percent', 'وزن' => 'weight_g', 'وزن_گرم' => 'weight_g', 'بسته' => 'packaging', 'بسته_بندی' => 'packaging',
            'قیمت' => 'base_price', 'قیمت_پایه' => 'base_price', 'قیمت_آنلاین' => 'price_online', 'قیمت_عمده' => 'price_wholesale',
            'موجودی' => 'stock', 'آستانه' => 'low_stock_threshold', 'بچ' => 'batch_no', 'شماره_بچ' => 'batch_no', 'انقضا' => 'expiry_date', 'تاریخ_انقضا' => 'expiry_date',
        ];
        return $aliases[$h] ?? $h;
    }

    private static function colToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $index - 1);
    }

    /**
     * Validate parsed rows against DB state. Returns annotated rows (no DB writes).
     * @return array<int,array{row:int, status:string, errors:array<int,string>, data:array<string,mixed>, csv:array<int,string>}>
     */
    public static function validateRows(array $rows, bool $updateExisting): array
    {
        $out = [];
        $seenSku = [];
        $existingSkus = [];
        $skuList = [];
        foreach ($rows as $row) {
            $sku = trim(PersianText::toEn((string)($row['sku'] ?? '')));
            if ($sku !== '') {
                $skuList[$sku] = true;
            }
        }
        if ($skuList) {
            $marks = implode(',', array_fill(0, count($skuList), '?'));
            foreach (Database::all("SELECT id, sku FROM products WHERE sku IN ({$marks})", array_keys($skuList)) as $r) {
                $existingSkus[$r['sku']] = (int)$r['id'];
            }
        }

        foreach ($rows as $i => $row) {
            $errors = [];
            $rowNum = $i + 2; // 1-based + header

            $name = trim((string)($row['name'] ?? ''));
            if (mb_strlen($name) < 2) {
                $errors[] = 'نام محصول الزامی است (حداقل ۲ حرف).';
            }

            $sku = trim(PersianText::toEn((string)($row['sku'] ?? '')));
            if ($sku !== '' && mb_strlen($sku) > 60) {
                $errors[] = 'SKU حداکثر ۶۰ کاراکتر.';
            }
            if ($sku !== '') {
                if (isset($seenSku[$sku])) {
                    $errors[] = 'SKU در همین فایل تکراری است (ردیف ' . PersianText::toFa((string)($seenSku[$sku])) . ').';
                } else {
                    $seenSku[$sku] = $rowNum;
                }
            }

            $productType = strtolower(trim((string)($row['product_type'] ?? 'loghmeh'))) ?: 'loghmeh';
            if (!isset(self::TYPE_LABELS[$productType])) {
                // allow Persian labels in the file
                $faType = array_search(trim((string)($row['product_type'] ?? '')), self::TYPE_LABELS, true);
                if ($faType !== false) {
                    $productType = $faType;
                } else {
                    $errors[] = 'نوع محصول نامعتبر (گزینه‌ها: ' . implode('، ', self::TYPE_LABELS) . ').';
                }
            }

            $nutType = strtolower(trim((string)($row['nut_type'] ?? 'none'))) ?: 'none';
            if (!isset(self::NUT_LABELS[$nutType])) {
                $faNut = array_search(trim((string)($row['nut_type'] ?? '')), self::NUT_LABELS, true);
                if ($faNut !== false) {
                    $nutType = $faNut;
                } else {
                    $errors[] = 'نوع مغز نامعتبر (گزینه‌ها: ' . implode('، ', self::NUT_LABELS) . ').';
                }
            }

            $nutPercent = (int)PersianText::toEn((string)($row['nut_percent'] ?? '0'));
            if ($nutType !== 'none' && ($nutPercent < 1 || $nutPercent > 100)) {
                $errors[] = 'درصد مغز باید بین ۱ تا ۱۰۰ باشد.';
            }

            $weightG = max(0, (int)PersianText::toEn((string)($row['weight_g'] ?? '0')));
            $packaging = trim((string)($row['packaging'] ?? ''));
            $basePrice = Money::parse($row['base_price'] ?? '0');
            $priceOnline = Money::parse($row['price_online'] ?? (string)$basePrice);
            $priceWholesale = Money::parse($row['price_wholesale'] ?? (string)$basePrice);
            $stock = max(0, (int)PersianText::toEn((string)($row['stock'] ?? '0')));
            $lowStock = max(0, (int)PersianText::toEn((string)($row['low_stock_threshold'] ?? '10')));
            $batchNo = trim((string)($row['batch_no'] ?? ''));

            $expiryRaw = trim(PersianText::toEn((string)($row['expiry_date'] ?? '')));
            $expiry = null;
            if ($expiryRaw !== '') {
                if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $expiryRaw, $m) || !Jalali::isValid((int)$m[1], (int)$m[2], (int)$m[3])) {
                    $errors[] = 'تاریخ انقضا معتبر نیست (نمونه: 1405/06/30).';
                } else {
                    $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
                    $expiry = sprintf('%04d-%02d-%02d', $g['gy'], $g['gm'], $g['gd']);
                }
            }

            $status = 'new';
            $existingId = null;
            if ($sku !== '' && isset($existingSkus[$sku])) {
                if ($updateExisting) {
                    $status = 'update';
                    $existingId = $existingSkus[$sku];
                } else {
                    $errors[] = 'SKU در دیتابیس موجود است (گزینهٔ به‌روزرسانی غیرفعال است).';
                }
            }
            if ($errors !== []) {
                $status = 'error';
            }

            $data = [
                'sku' => $sku, 'name' => $name, 'product_type' => $productType, 'nut_type' => $nutType,
                'nut_percent' => $nutType === 'none' ? null : $nutPercent, 'weight_g' => $weightG,
                'packaging' => $packaging !== '' ? $packaging : null,
                'base_price' => $basePrice, 'price_online' => $priceOnline, 'price_wholesale' => $priceWholesale,
                'stock' => $stock, 'low_stock_threshold' => $lowStock,
                'batch_no' => $batchNo !== '' ? $batchNo : null, 'expiry_date' => $expiry,
                'existing_id' => $existingId,
            ];
            $out[] = [
                'row' => $rowNum,
                'status' => $status,
                'errors' => $errors,
                'data' => $data,
                'csv' => [$rowNum, $status, implode(' | ', $errors), $name, $sku],
            ];
        }
        return $out;
    }

    /** @return array{new:int,update:int,error:int,total:int} */
    public static function stats(array $validated): array
    {
        $stats = ['new' => 0, 'update' => 0, 'error' => 0, 'total' => count($validated)];
        foreach ($validated as $v) {
            $stats[$v['status']]++;
        }
        return $stats;
    }
}

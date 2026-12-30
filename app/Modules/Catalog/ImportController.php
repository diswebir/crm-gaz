<?php
declare(strict_types=1);

namespace App\Modules\Catalog;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Money;
use App\Support\PersianText;
use App\Support\ProductImporter;

/**
 * FR-01 — bulk product import: template download → upload → validated preview → commit.
 */
final class ImportController
{
    private const SESSION_KEY = 'products_import_preview';

    public function form(): void
    {
        Auth::requirePerm('products.manage');
        View::render('products/import', [
            'typeLabels' => ProductImporter::TYPE_LABELS,
            'nutLabels' => ProductImporter::NUT_LABELS,
            'preview' => null,
        ]);
    }

    /** GET /products/import/template?format=csv|xlsx — sample file with one example row. */
    public function template(): void
    {
        Auth::requirePerm('products.manage');
        $format = strtolower((string)Request::query('format', 'csv'));
        $sampleRows = [
            ProductImporter::COLUMNS,
            ['GAZ-1001', 'گز پسته‌ای لولجی', 'loghmeh', 'pistachio', '30', '250', 'جعبه مقوایی', '250000', '240000', '230000', '120', '10', 'B-1404-01', '1405/06/30'],
            ['GAZ-1002', 'گز انگبینی عسلی', 'angabini', 'almond', '25', '500', 'قوطی فلزی', '420000', '400000', '380000', '80', '8', 'B-1404-02', '1405/12/29'],
            ['GAZ-1003', 'گز بدون قند مینیمال', 'sugar_free', 'none', '', '125', 'جعبه مقوایی', '180000', '', '', '200', '15', '', ''],
        ];
        if ($format === 'xlsx') {
            $xlsx = $this->buildXlsx($sampleRows);
            if ($xlsx === null) {
                Session::flash('error', 'ساخت قالب XLSX ممکن نشد (افزونهٔ zip موجود نیست)؛ از قالب CSV استفاده کنید.');
                redirect('/products/import');
            }
            Response::download('crm-gaz-products-template.xlsx', $xlsx, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
        // CSV with UTF-8 BOM so Excel opens Persian correctly
        $csv = "\xEF\xBB\xBF";
        foreach ($sampleRows as $row) {
            $csv .= implode(',', array_map([self::class, 'csvCell'], $row)) . "\r\n";
        }
        Response::download('crm-gaz-products-template.csv', $csv, 'text/csv; charset=utf-8');
    }

    private static function csvCell(string $value): string
    {
        if (strpbrk($value, ",\"\n") !== false) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

    /** POST /products/import/preview — parse + validate; NO database writes. */
    public function preview(): void
    {
        Auth::requirePerm('products.manage');
        $file = $_FILES['import_file'] ?? null;
        $updateExisting = Request::input('update_existing') ? true : false;
        if (!is_array($file)) {
            Session::flash('error', 'فایلی انتخاب نشده است.');
            redirect('/products/import');
        }
        $parsed = ProductImporter::parseUpload($file);
        if (!$parsed['ok']) {
            Session::flash('error', $parsed['error'] ?? 'فایل خوانده نشد.');
            redirect('/products/import');
        }
        $validated = ProductImporter::validateRows($parsed['rows'] ?? [], $updateExisting);
        $stats = ProductImporter::stats($validated);
        $_SESSION[self::SESSION_KEY] = [
            'update_existing' => $updateExisting,
            'validated' => $validated,
            'stats' => $stats,
            'created_at' => time(),
        ];
        View::render('products/import', [
            'typeLabels' => ProductImporter::TYPE_LABELS,
            'nutLabels' => ProductImporter::NUT_LABELS,
            'preview' => [
                'stats' => $stats,
                'rows' => array_slice($validated, 0, 100),
                'totalRows' => count($validated),
                'updateExisting' => $updateExisting,
            ],
        ]);
    }

    /** POST /products/import/commit — apply the previewed rows in one transaction. */
    public function commit(): void
    {
        Auth::requirePerm('products.manage');
        $payload = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($payload) || !isset($payload['validated'], $payload['created_at']) || time() - (int)$payload['created_at'] > 1800) {
            Session::flash('error', 'پیش‌نمایشی برای ثبت موجود نیست؛ دوباره فایل را بارگذاری کنید.');
            redirect('/products/import');
        }
        $applied = ['new' => 0, 'update' => 0, 'skipped' => 0];
        Database::tx(static function () use ($payload, &$applied) {
            foreach ($payload['validated'] as $row) {
                if ($row['status'] === 'error') {
                    $applied['skipped']++;
                    continue;
                }
                $d = $row['data'];
                $now = Clock::nowUtcString();
                if ($row['status'] === 'update' && $d['existing_id'] !== null) {
                    Database::execute(
                        'UPDATE products SET name = ?, product_type = ?, nut_type = ?, nut_percent = ?, weight_g = ?,
                            packaging = ?, base_price = ?, price_online = ?, price_wholesale = ?,
                            low_stock_threshold = ?, batch_no = ?, expiry_date = ?, is_active = 1, updated_at = ?
                         WHERE id = ?',
                        [
                            $d['name'], $d['product_type'], $d['nut_type'], $d['nut_percent'], $d['weight_g'],
                            $d['packaging'], $d['base_price'], $d['price_online'], $d['price_wholesale'],
                            $d['low_stock_threshold'], $d['batch_no'], $d['expiry_date'], $now, (int)$d['existing_id'],
                        ]
                    );
                    $applied['update']++;
                    continue;
                }
                $sku = $d['sku'] !== '' ? $d['sku'] : 'TMP-' . bin2hex(random_bytes(4));
                $id = Database::insert(
                    'INSERT INTO products (sku, name, product_type, nut_type, nut_percent, weight_g, packaging,
                        base_price, price_online, price_wholesale, stock, low_stock_threshold, batch_no, expiry_date, is_active,
                        created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
                    [
                        $sku, $d['name'], $d['product_type'], $d['nut_type'], $d['nut_percent'], $d['weight_g'], $d['packaging'],
                        $d['base_price'], $d['price_online'], $d['price_wholesale'], $d['stock'], $d['low_stock_threshold'],
                        $d['batch_no'], $d['expiry_date'], $now, $now,
                    ]
                );
                if ($d['sku'] === '') {
                    Database::execute('UPDATE products SET sku = ? WHERE id = ?', ['GAZ-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $id]);
                }
                if ($d['stock'] > 0) {
                    Database::execute(
                        'INSERT INTO stock_movements (product_id, qty, type, note, created_by, created_at) VALUES (?, ?, \'adjustment\', ?, ?, ?)',
                        [$id, $d['stock'], 'موجودی اولیه از ایمپورت اکسل/CSV', \App\Core\Auth::id(), $now]
                    );
                }
                $applied['new']++;
            }
        });
        unset($_SESSION[self::SESSION_KEY]);
        Audit::log('products.import', 'products', null, [
            'new' => $applied['new'],
            'updated' => $applied['update'],
            'skipped_errors' => $applied['skipped'],
        ]);
        Session::flash('success', sprintf('ایمپورت انجام شد: %s محصول جدید، %s به‌روزرسانی، %s ردیف خطادار نادیده گرفته شد.', fa_digits($applied['new']), fa_digits($applied['update']), fa_digits($applied['skipped'])));
        redirect('/products');
    }

    /** POST /products/import/errors-csv — download the failed rows of the preview as CSV. */
    public function errorsCsv(): void
    {
        Auth::requirePerm('products.manage');
        $payload = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($payload)) {
            Session::flash('error', 'پیش‌نمایشی برای دانلود موجود نیست.');
            redirect('/products/import');
        }
        $csv = "\xEF\xBB\xBF";
        $csv .= "row,status,errors,name,sku\r\n";
        foreach ($payload['validated'] as $row) {
            if ($row['status'] !== 'error') {
                continue;
            }
            $csv .= implode(',', array_map([self::class, 'csvCell'], array_map('strval', $row['csv']))) . "\r\n";
        }
        Response::download('crm-gaz-import-errors.csv', $csv, 'text/csv; charset=utf-8');
    }

    /** Minimal valid XLSX writer (template). */
    private function buildXlsx(array $rows): ?string
    {
        if (!class_exists(\ZipArchive::class)) {
            return null;
        }
        $escape = static fn(string $v): string => htmlspecialchars($v, ENT_XML1, 'UTF-8');
        $cols = 'ABCDEFGHIJKLMN';
        $sheetRows = '';
        foreach ($rows as $ri => $row) {
            $sheetRows .= '<row r="' . ($ri + 1) . '">';
            foreach (array_values($row) as $ci => $cell) {
                $ref = $cols[$ci] . ($ri + 1);
                $sheetRows .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $escape((string)$cell) . '</t></is></c>';
            }
            $sheetRows .= '</row>';
        }
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="محصولات" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRows . '</sheetData></worksheet>';
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx-');
        if ($tmp === false) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $data = file_get_contents($tmp);
        @unlink($tmp);
        return $data === false ? null : $data;
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Policies\AuthorizationService;
use App\Repositories\CustomerRepository;
use App\Repositories\CustomerTagRepository;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Shuchkin\SimpleXLSXGen;

/**
 * RBAC-scoped customer export service supporting XLSX, CSV (UTF-8 BOM), and RTL Persian PDF (FR-12).
 */
final class CustomerExportService
{
    /** @var array<string, string> */
    public const COLUMNS = [
        'id' => 'شناسه',
        'full_name' => 'نام و نام خانوادگی',
        'company_name' => 'نام شرکت / سازمان',
        'customer_type' => 'نوع مشتری',
        'channel' => 'کانال جذب',
        'phone' => 'تلفن همراه / اصلی',
        'secondary_phone' => 'تلفن دوم',
        'national_id' => 'کد / شناسه ملی',
        'email' => 'ایمیل',
        'province' => 'استان',
        'city' => 'شهر',
        'postal_code' => 'کد پستی',
        'address' => 'نشانی',
        'loyalty_tier' => 'سطح وفاداری',
        'tags' => 'برچسب‌ها',
        'purchased_products' => 'محصولات خریداری‌شده',
        'assignee_name' => 'کارشناس فروش',
        'created_at' => 'تاریخ ثبت',
    ];

    public const DEFAULT_COLUMNS = ['full_name', 'company_name', 'customer_type', 'channel', 'phone', 'city', 'loyalty_tier', 'purchased_products', 'assignee_name', 'created_at'];

    public function __construct(
        private readonly string $rootPath,
        private readonly string $codeRoot,
        private readonly Database $db,
        private readonly CustomerRepository $customers,
        private readonly CustomerTagRepository $tags,
        private readonly SettingService $settings,
        private readonly AuthorizationService $authz,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $filters
     * @param int[] $selectedIds
     * @param string[] $columns
     * @return array{bytes:string, content_type:string, filename:string, count:int}
     */
    public function export(array $actor, string $format, array $filters, array $selectedIds, array $columns, ?Request $request = null): array
    {
        $this->authz->authorize($actor, 'customers.export');
        $fmt = strtolower(trim($format));
        if (!in_array($fmt, ['xlsx', 'csv', 'pdf'], true)) {
            throw new ValidationException(['format' => ['فرمت خروجی باید xlsx، csv یا pdf باشد.']]);
        }

        $cols = array_values(array_filter($columns, static fn(string $c): bool => isset(self::COLUMNS[$c])));
        if ($cols === []) {
            $cols = self::DEFAULT_COLUMNS;
        }

        $scope = $this->authz->customerScope($actor);
        $rows = $this->customers->listForExport($filters, $scope, $selectedIds, $fmt === 'pdf' ? 1000 : 5000);
        $ids = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $tagMap = in_array('tags', $cols, true) ? $this->tags->forCustomers($ids) : [];
        $prodMap = in_array('purchased_products', $cols, true) ? $this->purchasedProductsForCustomers($ids) : [];

        $matrix = [];
        $headers = array_map(static fn(string $k): string => self::COLUMNS[$k], $cols);
        $matrix[] = $headers;

        foreach ($rows as $r) {
            $cid = (int) $r['id'];
            $line = [];
            foreach ($cols as $col) {
                $val = match ($col) {
                    'id' => (string) $cid,
                    'customer_type' => CustomerService::typeLabel((string) $r['customer_type']),
                    'channel' => CustomerService::channelLabel((string) $r['channel']),
                    'loyalty_tier' => (string) ($r['loyalty_tier_name'] ?? '—'),
                    'tags' => implode('، ', array_map(static fn(array $t): string => (string) $t['name_fa'], $tagMap[$cid] ?? [])),
                    'purchased_products' => $prodMap[$cid] ?? '—',
                    'created_at' => !empty($r['created_at']) ? Jalali::format((string) $r['created_at'], 'Y/m/d') : '',
                    default => (string) ($r[$col] ?? ''),
                };
                $line[] = $val;
            }
            $matrix[] = $line;
        }

        $stamp = str_replace('/', '-', Jalali::format(gmdate('Y-m-d H:i:s'), 'Y-m-d'));
        $stamp = Digits::toLatin($stamp);

        if ($fmt === 'xlsx') {
            require_once $this->codeRoot . '/vendor/autoload.php';
            $safe = array_map(fn(array $r): array => array_map(fn(string $c): string => $this->guardFormula($c), $r), $matrix);
            $bytes = (string) SimpleXLSXGen::fromArray($safe)->rightToLeft(true);
            $result = [
                'bytes' => $bytes,
                'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'filename' => "customers-{$stamp}.xlsx",
                'count' => count($rows),
            ];
        } elseif ($fmt === 'csv') {
            $fp = fopen('php://temp', 'r+b');
            fwrite($fp, "\xEF\xBB\xBF");
            foreach ($matrix as $r) {
                fputcsv($fp, array_map(fn(string $c): string => $this->guardFormula($c), $r));
            }
            rewind($fp);
            $bytes = (string) stream_get_contents($fp);
            fclose($fp);
            $result = [
                'bytes' => $bytes,
                'content_type' => 'text/csv; charset=UTF-8',
                'filename' => "customers-{$stamp}.csv",
                'count' => count($rows),
            ];
        } else {
            $result = [
                'bytes' => $this->renderPdf($headers, array_slice($matrix, 1)),
                'content_type' => 'application/pdf',
                'filename' => "customers-{$stamp}.pdf",
                'count' => count($rows),
            ];
        }

        $this->audit->log($actor, 'customer.exported', 'customer', null, null, [
            'format' => $fmt,
            'count' => count($rows),
            'selected_only' => $selectedIds !== [],
        ], $request);

        return $result;
    }

    /**
     * Batch-fetch purchased product summaries per customer from finalized invoices (no N+1).
     *
     * @param int[] $customerIds
     * @return array<int, string>
     */
    private function purchasedProductsForCustomers(array $customerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds), static fn(int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            "SELECT i.customer_id, ii.product_name_snapshot AS name, COALESCE(SUM(ii.quantity), 0) AS qty
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.customer_id IN ({$ph})
               AND i.deleted_at IS NULL
               AND i.doc_type = 'invoice'
               AND i.status = 'finalized'
             GROUP BY i.customer_id, ii.product_name_snapshot
             ORDER BY qty DESC",
            $ids
        );
        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int) $r['customer_id']][] = (string) $r['name'] . ' (×' . (int) $r['qty'] . ')';
        }
        $out = [];
        foreach ($grouped as $cid => $parts) {
            $out[$cid] = implode('، ', array_slice($parts, 0, 15));
        }
        return $out;
    }

    /**
     * Prevent spreadsheet formula injection (CSV/XLSX).
     */
    private function guardFormula(string $cell): string
    {
        if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $cell;
        }
        return $cell;
    }

    /**
     * @param string[] $headers
     * @param array<int, string[]> $rows
     */
    private function renderPdf(array $headers, array $rows): string
    {
        require_once $this->codeRoot . '/vendor/autoload.php';
        $tmpDir = $this->rootPath . '/storage/cache/mpdf';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0755, true);
        }
        $fontDir = $this->codeRoot . '/assets/fonts/vazirmatn';
        $defaultConfig = (new ConfigVariables())->getDefaults();
        $defaultFontConfig = (new FontVariables())->getDefaults();
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => count($headers) > 6 ? 'A4-L' : 'A4',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'tempDir' => $tmpDir,
            'fontDir' => array_merge($defaultConfig['fontDir'], [$fontDir]),
            'fontdata' => $defaultFontConfig['fontdata'] + [
                'vazirmatn' => [
                    'R' => 'Vazirmatn-Regular.ttf',
                    'B' => 'Vazirmatn-Bold.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => 'vazirmatn',
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
        ]);
        $mpdf->SetDirectionality('rtl');

        $branding = $this->settings->branding();
        $brand = htmlspecialchars((string) ($branding['brand_name'] ?? 'سیستم CRM'), ENT_QUOTES, 'UTF-8');
        $date = htmlspecialchars(Jalali::format(gmdate('Y-m-d H:i:s'), 'Y/m/d H:i'), ENT_QUOTES, 'UTF-8');
        $cnt = Digits::toPersian(count($rows));

        $html = '<style>body{font-family:vazirmatn,sans-serif;font-size:9pt;color:#0f172a;direction:rtl;}'
            . 'h1{font-size:13pt;margin:0 0 4px 0;} .meta{font-size:8pt;color:#475569;margin-bottom:10px;}'
            . 'table{width:100%;border-collapse:collapse;} th{background:#f1f5f9;border:1px solid #cbd5e1;padding:5px;font-size:8pt;text-align:right;}'
            . 'td{border:1px solid #e2e8f0;padding:4px 5px;font-size:8pt;text-align:right;}</style>';
        $html .= "<h1>گزارش فهرست مشتریان — {$brand}</h1><div class=\"meta\">تاریخ تهیه: {$date} | تعداد رکورد: {$cnt}</div>";
        $html .= '<table><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . htmlspecialchars($h, ENT_QUOTES, 'UTF-8') . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        if ($rows === []) {
            $html .= '<tr><td colspan="' . count($headers) . '" style="text-align:center;">موردی یافت نشد.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($r as $c) {
                    $html .= '<td>' . htmlspecialchars(Digits::toPersian($c), ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table>';
        $mpdf->WriteHTML($html);
        return (string) $mpdf->Output('', 'S');
    }
}

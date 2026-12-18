<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Jalali;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Repositories\AnalyticsRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use Shuchkin\SimpleXLSXGen;

final class AnalyticsController
{
    public function __construct(
        private readonly string $codeRoot,
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly AnalyticsRepository $analytics,
        private readonly UserRepository $users,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'invoices.view_all');
        $filters = [
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'salesperson_id' => $canViewAll ? trim((string) $request->query('salesperson_id', '')) : '',
        ];
        $summary = $this->analytics->summary($filters, $this->authz->invoiceScope($actor));

        return Response::html($this->view->render('reports/index', [
            'title' => 'گزارش‌ها و تحلیل فروش',
            'filters' => $filters,
            'summary' => $summary,
            'canViewAll' => $canViewAll,
            'staffList' => $canViewAll ? $this->users->listActive() : [],
            'channels' => CustomerService::CHANNELS,
        ]));
    }

    public function apiSummary(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'invoices.view_all');
        $this->session->release();
        $filters = [
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'salesperson_id' => $canViewAll ? trim((string) $request->query('salesperson_id', '')) : '',
        ];
        return Response::apiSuccess($this->analytics->summary($filters, $this->authz->invoiceScope($actor)));
    }

    public function exportSales(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'invoices.view_all');
        $format = $request->query('format', 'xlsx') === 'csv' ? 'csv' : 'xlsx';
        $filters = [
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'salesperson_id' => $canViewAll ? trim((string) $request->query('salesperson_id', '')) : '',
        ];
        $this->session->release();
        $rows = $this->analytics->salesRowsForExport($filters, $this->authz->invoiceScope($actor));

        $matrix = [['شماره فاکتور', 'مشتری', 'کانال', 'فروشنده', 'جمع جزء', 'تخفیف', 'مالیات', 'هزینه ارسال', 'مبلغ کل', 'پرداخت‌شده', 'وضعیت پرداخت', 'تاریخ صدور']];
        foreach ($rows as $r) {
            $matrix[] = [
                (string) $r['invoice_number'],
                (string) $r['customer_name_snapshot'],
                CustomerService::channelLabel((string) $r['channel']),
                (string) $r['salesperson_name_snapshot'],
                (string) $r['subtotal'],
                (string) $r['discount_amount'],
                (string) $r['tax_amount'],
                (string) $r['shipping_fee'],
                (string) $r['grand_total'],
                (string) $r['paid_amount'],
                InvoiceService::PAYMENT_STATUSES[$r['payment_status']] ?? (string) $r['payment_status'],
                !empty($r['issued_at']) ? Jalali::format((string) $r['issued_at'], 'Y/m/d H:i') : '',
            ];
        }

        $guard = static fn(string $c): string => ($c !== '' && in_array($c[0], ['=', '+', '-', '@'], true)) ? "'" . $c : $c;
        $safe = array_map(static fn(array $r): array => array_map($guard, $r), $matrix);
        $stamp = Digits::toLatin(str_replace('/', '-', Jalali::format(gmdate('Y-m-d H:i:s'), 'Y-m-d')));

        if ($format === 'csv') {
            $fp = fopen('php://temp', 'r+b');
            fwrite($fp, "\xEF\xBB\xBF");
            foreach ($safe as $r) {
                fputcsv($fp, $r);
            }
            rewind($fp);
            $bytes = (string) stream_get_contents($fp);
            fclose($fp);
            return Response::binary($bytes, 'text/csv; charset=UTF-8', 'attachment', "sales-report-{$stamp}.csv");
        }

        require_once $this->codeRoot . '/vendor/autoload.php';
        $bytes = (string) SimpleXLSXGen::fromArray($safe)->rightToLeft(true);
        return Response::binary($bytes, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'attachment', "sales-report-{$stamp}.xlsx");
    }
}

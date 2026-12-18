<?php
declare(strict_types=1);

namespace App\Modules\Reports;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Scope;
use App\Core\View;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PersianText;
use App\Core\Response;

/**
 * Standard sales reports (FR-09 basic; AI reports land in Phase 2).
 * Row-level isolation: sales_rep sees only their own invoices; managers see all.
 */
final class ReportsController
{
    public const CHANNEL_LABELS = ['in_person' => 'فروشگاه حضوری', 'online' => 'فروش اینترنتی', 'b2b' => 'سازمانی / عمده'];

    public function index(): void
    {
        $user = Auth::requirePerm('reports.view');
        $isRep = ($user['role'] ?? '') === 'sales_rep';

        $from = trim(PersianText::toEn((string)Request::query('from', '')));
        $to = trim(PersianText::toEn((string)Request::query('to', '')));
        [$fromUtc, $toUtc] = $this->rangeToUtc($from, $to, 30);

        [$scopeSql, $scopeParams] = Scope::invoice('i');
        $scope = $isRep ? "AND ({$scopeSql})" : '';

        $where = "i.status = 'active' AND i.created_at >= ? AND i.created_at < ? {$scope}";
        $params = array_merge([$fromUtc, $toUtc], $scopeParams);

        // Headline KPIs
        $totals = Database::row("SELECT COALESCE(SUM(i.grand_total),0) AS sales, COUNT(*) AS cnt, COALESCE(AVG(i.grand_total),0) AS avg_basket FROM invoices i WHERE {$where}", $params);
        $paidRow = Database::row("SELECT COALESCE(SUM(i.grand_total),0) AS unpaid FROM invoices i WHERE {$where} AND i.payment_status IN ('partial','unpaid')", $params);

        // Daily trend (Jalali day-of-month labels)
        $trendRows = Database::all(
            "SELECT DATE(CONVERT_TZ(i.created_at, '+00:00', '+03:30')) AS day, SUM(i.grand_total) AS total
             FROM invoices i WHERE {$where} GROUP BY day ORDER BY day",
            $params
        );
        $trendLabels = [];
        $trendValues = [];
        foreach ($trendRows as $row) {
            $g = new \DateTimeImmutable($row['day'] . ' 00:00:00', new \DateTimeZone('Asia/Tehran'));
            $j = Jalali::fromGregorianDate($g);
            $trendLabels[] = sprintf('%d/%d', $j['jd'], $j['jm']);
            $trendValues[] = (int)$row['total'];
        }

        // Channel split
        $channelRows = Database::all("SELECT i.channel, COALESCE(SUM(i.grand_total),0) AS total, COUNT(*) AS cnt FROM invoices i WHERE {$where} GROUP BY i.channel", $params);
        $channels = ['in_person' => 0, 'online' => 0, 'b2b' => 0];
        $channelCounts = ['in_person' => 0, 'online' => 0, 'b2b' => 0];
        foreach ($channelRows as $row) {
            $channels[$row['channel']] = (int)$row['total'];
            $channelCounts[$row['channel']] = (int)$row['cnt'];
        }

        // Top products by revenue (items joined to own invoices scope)
        $topProducts = Database::all(
            "SELECT COALESCE(p.name, ii.name_snapshot) AS name, ii.product_id, SUM(ii.qty) AS qty, SUM(ii.line_total) AS revenue
             FROM invoice_items ii
             JOIN invoices i ON i.id = ii.invoice_id
             LEFT JOIN products p ON p.id = ii.product_id
             WHERE {$where}
             GROUP BY COALESCE(p.name, ii.name_snapshot), ii.product_id
             ORDER BY revenue DESC LIMIT 10",
            $params
        );

        // Per-salesperson leaderboard (management only)
        $leaderboard = [];
        if (!$isRep) {
            $leaderboard = Database::all(
                "SELECT u.full_name, COUNT(*) AS cnt, COALESCE(SUM(i.grand_total),0) AS sales
                 FROM invoices i JOIN users u ON u.id = i.salesperson_id
                 WHERE {$where} GROUP BY u.id, u.full_name ORDER BY sales DESC LIMIT 15",
                $params
            );
        }

        View::render('reports/index', [
            'isRep' => $isRep,
            'from' => $from,
            'to' => $to,
            'fromLabel' => $from !== '' ? $from : $this->defaultFromJalali(),
            'toLabel' => $to !== '' ? $to : $this->todayJalali(),
            'totalSales' => (int)($totals['sales'] ?? 0),
            'invoiceCount' => (int)($totals['cnt'] ?? 0),
            'avgBasket' => (int)($totals['avg_basket'] ?? 0),
            'unpaidTotal' => (int)($paidRow['unpaid'] ?? 0),
            'trendLabels' => $trendLabels,
            'trendValues' => $trendValues,
            'channels' => $channels,
            'channelCounts' => $channelCounts,
            'channelLabels' => self::CHANNEL_LABELS,
            'topProducts' => $topProducts,
            'leaderboard' => $leaderboard,
        ]);
    }

    /** CSV export of the filtered invoice list (respects the same scope). */
    public function export(): void
    {
        $user = Auth::requirePerm('reports.view');
        $isRep = ($user['role'] ?? '') === 'sales_rep';

        $from = trim(PersianText::toEn((string)Request::query('from', '')));
        $to = trim(PersianText::toEn((string)Request::query('to', '')));
        [$fromUtc, $toUtc] = $this->rangeToUtc($from, $to, 30);

        [$scopeSql, $scopeParams] = Scope::invoice('i');
        $scope = $isRep ? "AND ({$scopeSql})" : '';
        $where = "i.status = 'active' AND i.created_at >= ? AND i.created_at < ? {$scope}";
        $rows = Database::all(
            "SELECT i.number, i.created_at, i.channel, c.full_name AS customer_name, u.full_name AS salesperson_name,
                    i.subtotal, i.discount_amount, i.shipping_cost, i.tax_amount, i.grand_total, i.payment_status, i.delivery_status
             FROM invoices i
             JOIN customers c ON c.id = i.customer_id
             JOIN users u ON u.id = i.salesperson_id
             WHERE {$where}
             ORDER BY i.id DESC LIMIT 5000",
            array_merge([$fromUtc, $toUtc], $scopeParams)
        );
        Audit::log('report.export', 'report', null, ['rows' => count($rows), 'from' => $from, 'to' => $to]);

        $csv = "\xEF\xBB\xBF" . "شماره,تاریخ,کانال,مشتری,فروشنده,جمع اقلام,تخفیف,ارسال,مالیات,مبلغ کل,پرداخت,تحویل\n";
        $paymentLabels = ['paid' => 'پرداخت‌شده', 'partial' => 'بخشی', 'unpaid' => 'پرداخت‌نشده'];
        $deliveryLabels = ['pending' => 'آماده‌سازی', 'shipped' => 'ارسال شد', 'delivered' => 'تحویل شد', 'returned' => 'مرجوعی'];
        foreach ($rows as $r) {
            $csv .= $this->csvLine([
                $r['number'],
                Jalali::format($r['created_at'], 'datetime'),
                self::CHANNEL_LABELS[$r['channel']] ?? $r['channel'],
                $r['customer_name'],
                $r['salesperson_name'],
                (string)(int)$r['subtotal'],
                (string)(int)$r['discount_amount'],
                (string)(int)$r['shipping_cost'],
                (string)(int)$r['tax_amount'],
                (string)(int)$r['grand_total'],
                $paymentLabels[$r['payment_status']] ?? $r['payment_status'],
                $deliveryLabels[$r['delivery_status']] ?? $r['delivery_status'],
            ]);
        }
        Response::download('sales-report-' . date('Ymd-His') . '.csv', $csv, 'text/csv; charset=utf-8');
    }

    /** @return array{0:string,1:string} [fromUtcInclusive, toUtcExclusive) */
    private function rangeToUtc(string $fromJalali, string $toJalali, int $defaultDaysBack): array
    {
        $todayTehran = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran'));
        $parse = static function (string $s): ?array {
            if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $s, $m)) {
                return null;
            }
            if (!Jalali::isValid((int)$m[1], (int)$m[2], (int)$m[3])) {
                return null;
            }
            return Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
        };

        $from = $parse($fromJalali);
        $to = $parse($toJalali);
        if ($to === null) {
            $to = ['gy' => (int)$todayTehran->format('Y'), 'gm' => (int)$todayTehran->format('n'), 'gd' => (int)$todayTehran->format('j')];
        }
        if ($from === null) {
            // Default: rolling window before $to
            $toDate = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $to['gy'], $to['gm'], $to['gd']), new \DateTimeZone('Asia/Tehran'));
            $fromDate = $toDate->modify("-{$defaultDaysBack} days");
            $from = ['gy' => (int)$fromDate->format('Y'), 'gm' => (int)$fromDate->format('n'), 'gd' => (int)$fromDate->format('j')];
        }

        $fromUtc = (new \DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $from['gy'], $from['gm'], $from['gd']), new \DateTimeZone('Asia/Tehran')))
            ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $toExclusive = (new \DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $to['gy'], $to['gm'], $to['gd']), new \DateTimeZone('Asia/Tehran')))
            ->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return [$fromUtc, $toExclusive];
    }

    private function defaultFromJalali(): string
    {
        $d = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran')))->modify('-30 days');
        $j = Jalali::fromGregorianDate($d);
        return sprintf('%04d/%02d/%02d', $j['jy'], $j['jm'], $j['jd']);
    }

    private function todayJalali(): string
    {
        $j = Jalali::fromGregorianDate(new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran')));
        return sprintf('%04d/%02d/%02d', $j['jy'], $j['jm'], $j['jd']);
    }

    private function csvLine(array $fields): string
    {
        $out = [];
        foreach ($fields as $f) {
            $f = str_replace(["\r", "\n"], ' ', (string)$f);
            $out[] = (str_contains($f, ',') || str_contains($f, '"')) ? '"' . str_replace('"', '""', $f) . '"' : $f;
        }
        return implode(',', $out) . "\n";
    }
}

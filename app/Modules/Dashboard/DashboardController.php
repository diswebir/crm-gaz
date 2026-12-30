<?php
declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Scope;
use App\Core\View;
use App\Support\Jalali;

final class DashboardController
{
    public function index(): void
    {
        $user = Auth::requireLogin();
        $isRep = ($user['role'] ?? '') === 'sales_rep';

        [$monthStartUtc, $monthEndUtc] = $this->jalaliMonthUtcRange();
        [$dayStartUtc, $dayEndUtc] = $this->todayTehranUtcRange();

        [$invScope, $invParams] = Scope::invoice();
        $scopeSql = $isRep ? ('AND ' . $invScope) : '';
        $scopeParams = $isRep ? $invParams : [];

        $baseMonth = "status = 'active' AND created_at >= ? AND created_at < ? {$scopeSql}";
        $baseToday = "status = 'active' AND created_at >= ? AND created_at < ? {$scopeSql}";

        $salesToday = (int)Database::val("SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE {$baseToday}",
            array_merge([$dayStartUtc, $dayEndUtc], $scopeParams));
        $salesMonth = (int)Database::val("SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE {$baseMonth}",
            array_merge([$monthStartUtc, $monthEndUtc], $scopeParams));
        $invoiceCountMonth = (int)Database::val("SELECT COUNT(*) FROM invoices WHERE {$baseMonth}",
            array_merge([$monthStartUtc, $monthEndUtc], $scopeParams));
        $receivable = (int)Database::val(
            "SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE status='active' AND payment_status IN ('partial','unpaid') {$scopeSql}",
            $scopeParams
        );

        // New customers this month (+ scoped for rep)
        [$custScope, $custParams] = Scope::customer();
        $customerNewMonth = (int)Database::val(
            "SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ? AND {$custScope}",
            array_merge([$monthStartUtc, $monthEndUtc], $custParams)
        );
        $customerTotal = (int)Database::val(
            "SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND {$custScope}",
            $custParams
        );

        // Low stock (admin-facing)
        $lowStock = (int)Database::val('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND is_active = 1 AND stock <= low_stock_threshold');

        // Sales by channel this month
        $channelRows = Database::all(
            "SELECT channel, COALESCE(SUM(grand_total),0) AS total FROM invoices WHERE {$baseMonth} GROUP BY channel",
            array_merge([$monthStartUtc, $monthEndUtc], $scopeParams)
        );
        $channelTotals = ['in_person' => 0, 'online' => 0, 'b2b' => 0];
        foreach ($channelRows as $row) {
            $channelTotals[$row['channel']] = (int)$row['total'];
        }

        // Last 14 days daily chart (only relevant channels visible via scope)
        $chartLabels = [];
        $chartValues = [];
        $nowTehran = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran'));
        for ($i = 13; $i >= 0; $i--) {
            $day = $nowTehran->modify("-{$i} days");
            $j = Jalali::fromGregorianDate($day);
            $dayStart = $day->format('Y-m-d 00:00:00');
            $dayEnd = $day->modify('+1 day')->format('Y-m-d 00:00:00');
            // Convert tehran day boundary to UTC for storage comparison
            $dayStartUtc = (new \DateTimeImmutable($dayStart, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $dayEndUtc = (new \DateTimeImmutable($dayEnd, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $sum = (int)Database::val(
                "SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE status='active' AND created_at >= ? AND created_at < ? {$scopeSql}",
                array_merge([$dayStartUtc, $dayEndUtc], $scopeParams)
            );
            $chartLabels[] = (string)$j['jd'];
            $chartValues[] = $sum;
        }

        // Latest invoices
        $latest = Database::all(
            "SELECT i.id, i.number, i.grand_total, i.created_at, i.payment_status, c.full_name AS customer_name
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE 1=1 {$scopeSql}
             ORDER BY i.id DESC LIMIT 5",
            $scopeParams
        );

        // Rep-only widgets: pending follow-ups and stagnant customers
        $followUps = [];
        $stagnantCount = 0;
        if ($isRep) {
            $followUps = Database::all(
                'SELECT ci.id, ci.body, ci.due_at, c.full_name AS customer_name, c.id AS customer_id
                 FROM customer_interactions ci JOIN customers c ON c.id = ci.customer_id
                 WHERE ci.type = \'follow_up\' AND ci.done_at IS NULL AND c.assigned_to = ? AND c.deleted_at IS NULL
                 ORDER BY (ci.due_at IS NULL), ci.due_at ASC, ci.id ASC
                 LIMIT 6',
                [(int)Auth::id()]
            );
            $stagnantCount = (int)Database::val(
                'SELECT COUNT(*) FROM customers c
                 WHERE c.assigned_to = ? AND c.deleted_at IS NULL
                   AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.status = \'active\' AND i.created_at >= ?)',
                [(int)Auth::id(), (new \DateTimeImmutable('-90 days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')]
            );
        }

        View::render('dashboard/index', [
            'isRep' => $isRep,
            'salesToday' => $salesToday,
            'salesMonth' => $salesMonth,
            'invoiceCountMonth' => $invoiceCountMonth,
            'receivable' => $receivable,
            'customerNewMonth' => $customerNewMonth,
            'customerTotal' => $customerTotal,
            'lowStock' => $lowStock,
            'channelTotals' => $channelTotals,
            'chartLabels' => $chartLabels,
            'chartValues' => $chartValues,
            'latest' => $latest,
            'followUps' => $followUps,
            'stagnantCount' => $stagnantCount,
        ]);
    }

    /** @return array{0:string,1:string} [startUtc, endUtc) for current Jalali month */
    private function jalaliMonthUtcRange(): array
    {
        $nowTehran = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran'));
        $j = Jalali::fromGregorianDate($nowTehran);
        $startG = Jalali::jalaliToGregorian($j['jy'], $j['jm'], 1);
        $next = $j['jm'] === 12 ? ['jy' => $j['jy'] + 1, 'jm' => 1, 'jd' => 1] : ['jy' => $j['jy'], 'jm' => $j['jm'] + 1, 'jd' => 1];
        $endG = Jalali::jalaliToGregorian($next['jy'], $next['jm'], $next['jd']);
        $startUtc = (new \DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $startG['gy'], $startG['gm'], $startG['gd']), new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $endUtc = (new \DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $endG['gy'], $endG['gm'], $endG['gd']), new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return [$startUtc, $endUtc];
    }

    /** @return array{0:string,1:string} [startUtc, endUtc) for today in Tehran */
    private function todayTehranUtcRange(): array
    {
        $nowTehran = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran'));
        $start = $nowTehran->setTime(0, 0, 0);
        $end = $start->modify('+1 day');
        return [
            $start->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $end->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ];
    }
}

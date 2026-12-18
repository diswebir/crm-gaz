<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Jalali;

/**
 * Role-scoped KPI aggregation repository for MVP Admin and Sales dashboards (FR-11).
 * All revenue figures strictly count non-deleted finalized invoices.
 */
final class DashboardRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> */
    public function adminSummary(?string $utcNow = null): array
    {
        $day = Jalali::dayBoundsUtc($utcNow);
        $month = Jalali::monthBoundsUtc($utcNow);

        $todaySales = $this->salesSum($day['start'], $day['end'], null);
        $monthSales = $this->salesSum($month['start'], $month['end'], null);
        $totalCustomers = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL');
        $monthNewCustomers = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ?',
            [$month['start'], $month['end']]
        );
        $openProformas = (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND doc_type = 'proforma' AND status = 'draft'"
        );
        $unpaidTotal = (int) $this->db->fetchColumn(
            "SELECT COALESCE(SUM(CASE WHEN grand_total > paid_amount THEN grand_total - paid_amount ELSE 0 END), 0)
             FROM invoices WHERE deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized' AND payment_status IN ('unpaid', 'partial')"
        );
        $lowStockCount = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND is_active = 1 AND stock_qty <= low_stock_threshold'
        );

        $channelBreakdown = $this->db->fetchAll(
            "SELECT channel, COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total
             FROM invoices
             WHERE deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized' AND issued_at >= ? AND issued_at < ?
             GROUP BY channel",
            [$month['start'], $month['end']]
        );

        $recentInvoices = $this->db->fetchAll(
            'SELECT id, invoice_number, doc_type, status, payment_status, customer_name_snapshot, salesperson_name_snapshot, grand_total, currency_code, issued_at
             FROM invoices
             WHERE deleted_at IS NULL
             ORDER BY issued_at DESC, id DESC
             LIMIT 8'
        );

        $lowStockProducts = $this->db->fetchAll(
            'SELECT id, sku, name, stock_qty, low_stock_threshold, unit
             FROM products
             WHERE deleted_at IS NULL AND is_active = 1 AND stock_qty <= low_stock_threshold
             ORDER BY stock_qty ASC, id ASC
             LIMIT 8'
        );

        $topReps = $this->db->fetchAll(
            "SELECT salesperson_id, salesperson_name_snapshot, COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total
             FROM invoices
             WHERE deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized' AND issued_at >= ? AND issued_at < ?
             GROUP BY salesperson_id, salesperson_name_snapshot
             ORDER BY total DESC
             LIMIT 5",
            [$month['start'], $month['end']]
        );

        return [
            'today_sales' => $todaySales['total'],
            'today_count' => $todaySales['count'],
            'month_sales' => $monthSales['total'],
            'month_count' => $monthSales['count'],
            'total_customers' => $totalCustomers,
            'month_new_customers' => $monthNewCustomers,
            'open_proformas' => $openProformas,
            'unpaid_total' => $unpaidTotal,
            'low_stock_count' => $lowStockCount,
            'channel_breakdown' => $channelBreakdown,
            'recent_invoices' => $recentInvoices,
            'low_stock_products' => $lowStockProducts,
            'top_reps' => $topReps,
        ];
    }

    /** @return array<string, mixed> */
    public function salesRepSummary(int $userId, ?string $utcNow = null): array
    {
        $day = Jalali::dayBoundsUtc($utcNow);
        $month = Jalali::monthBoundsUtc($utcNow);

        $todaySales = $this->salesSum($day['start'], $day['end'], $userId);
        $monthSales = $this->salesSum($month['start'], $month['end'], $userId);
        $myCustomers = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND assigned_to = ?',
            [$userId]
        );
        $myOpenProformas = (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND salesperson_id = ? AND doc_type = 'proforma' AND status = 'draft'",
            [$userId]
        );
        $myUnpaid = (int) $this->db->fetchColumn(
            "SELECT COALESCE(SUM(CASE WHEN grand_total > paid_amount THEN grand_total - paid_amount ELSE 0 END), 0)
             FROM invoices WHERE deleted_at IS NULL AND salesperson_id = ? AND doc_type = 'invoice' AND status = 'finalized' AND payment_status IN ('unpaid', 'partial')",
            [$userId]
        );

        $recentInvoices = $this->db->fetchAll(
            'SELECT id, invoice_number, doc_type, status, payment_status, customer_name_snapshot, grand_total, currency_code, issued_at
             FROM invoices
             WHERE deleted_at IS NULL AND salesperson_id = ?
             ORDER BY issued_at DESC, id DESC
             LIMIT 8',
            [$userId]
        );

        $recentCustomers = $this->db->fetchAll(
            'SELECT id, customer_type, full_name, company_name, phone, channel, created_at
             FROM customers
             WHERE deleted_at IS NULL AND assigned_to = ?
             ORDER BY id DESC
             LIMIT 6',
            [$userId]
        );

        return [
            'today_sales' => $todaySales['total'],
            'today_count' => $todaySales['count'],
            'month_sales' => $monthSales['total'],
            'month_count' => $monthSales['count'],
            'my_customers' => $myCustomers,
            'my_open_proformas' => $myOpenProformas,
            'my_unpaid' => $myUnpaid,
            'recent_invoices' => $recentInvoices,
            'recent_customers' => $recentCustomers,
        ];
    }

    /** @return array{total:int, count:int} */
    private function salesSum(string $startUtc, string $endUtc, ?int $salespersonScope): array
    {
        $sql = "SELECT COALESCE(SUM(grand_total), 0) AS total, COUNT(*) AS cnt
                FROM invoices
                WHERE deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized'
                  AND issued_at >= ? AND issued_at < ?";
        $params = [$startUtc, $endUtc];
        if ($salespersonScope !== null) {
            $sql .= ' AND salesperson_id = ?';
            $params[] = $salespersonScope;
        }
        $row = $this->db->fetchOne($sql, $params) ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'count' => (int) ($row['cnt'] ?? 0),
        ];
    }
}

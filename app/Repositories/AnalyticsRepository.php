<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Jalali;

/**
 * RBAC-scoped aggregate analytics repository using Jalali Asia/Tehran date boundaries (FR-09).
 */
final class AnalyticsRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters, ?int $salespersonScope): array
    {
        $scope = $salespersonScope;
        if ($scope === null && !empty($filters['salesperson_id']) && ctype_digit((string) $filters['salesperson_id'])) {
            $scope = (int) $filters['salesperson_id'];
        }

        $where = ["i.deleted_at IS NULL", "i.doc_type = 'invoice'", "i.status = 'finalized'"];
        $params = [];
        if ($scope !== null) {
            $where[] = 'i.salesperson_id = ?';
            $params[] = $scope;
        }

        $fromGreg = $this->parseJalali((string) ($filters['from'] ?? ''));
        if ($fromGreg !== null) {
            $where[] = 'i.issued_at >= ?';
            $params[] = Jalali::dayBoundsUtc($fromGreg . ' 12:00:00')['start'];
        }
        $toGreg = $this->parseJalali((string) ($filters['to'] ?? ''));
        if ($toGreg !== null) {
            $where[] = 'i.issued_at < ?';
            $params[] = Jalali::dayBoundsUtc($toGreg . ' 12:00:00')['end'];
        }
        $whereSql = implode(' AND ', $where);

        $kpi = $this->db->fetchOne(
            "SELECT COUNT(*) AS invoice_count,
                    COALESCE(SUM(i.grand_total), 0) AS total_revenue,
                    COALESCE(SUM(i.paid_amount), 0) AS total_collected,
                    COALESCE(SUM(i.tax_amount), 0) AS total_tax,
                    COALESCE(SUM(i.discount_amount), 0) AS total_discount,
                    COUNT(DISTINCT i.customer_id) AS active_customers
             FROM invoices i WHERE {$whereSql}",
            $params
        ) ?: [];

        $rev = (int) ($kpi['total_revenue'] ?? 0);
        $cnt = (int) ($kpi['invoice_count'] ?? 0);
        $collected = (int) ($kpi['total_collected'] ?? 0);

        // Channel breakdown
        $channelsRaw = $this->db->fetchAll(
            "SELECT i.channel, COUNT(*) AS cnt, COALESCE(SUM(i.grand_total), 0) AS total
             FROM invoices i WHERE {$whereSql} GROUP BY i.channel",
            $params
        );
        $channels = [];
        foreach ($channelsRaw as $r) {
            $channels[(string) $r['channel']] = ['count' => (int) $r['cnt'], 'total' => (int) $r['total']];
        }

        // Top 10 products
        $topProducts = $this->db->fetchAll(
            "SELECT ii.product_name_snapshot AS name, ii.product_sku_snapshot AS sku,
                    COALESCE(SUM(ii.quantity), 0) AS qty,
                    COALESCE(SUM(ii.line_total), 0) AS total
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE {$whereSql}
             GROUP BY ii.product_name_snapshot, ii.product_sku_snapshot
             ORDER BY total DESC LIMIT 10",
            $params
        );

        // Payment status breakdown
        $payRaw = $this->db->fetchAll(
            "SELECT i.payment_status, COUNT(*) AS cnt, COALESCE(SUM(i.grand_total), 0) AS total
             FROM invoices i WHERE {$whereSql} GROUP BY i.payment_status",
            $params
        );

        // Monthly revenue series (last 6 Jalali months)
        $monthly = $this->monthlySeries($scope, 6);

        // Salesperson breakdown (only for global viewers)
        $byStaff = [];
        if ($salespersonScope === null) {
            $byStaff = $this->db->fetchAll(
                "SELECT i.salesperson_name_snapshot AS name, COUNT(*) AS cnt,
                        COALESCE(SUM(i.grand_total), 0) AS total,
                        COALESCE(SUM(i.paid_amount), 0) AS collected
                 FROM invoices i WHERE {$whereSql}
                 GROUP BY i.salesperson_id, i.salesperson_name_snapshot
                 ORDER BY total DESC LIMIT 20",
                $params
            );
        }

        return [
            'kpi' => [
                'invoice_count' => $cnt,
                'total_revenue' => $rev,
                'total_collected' => $collected,
                'total_receivable' => max(0, $rev - $collected),
                'total_tax' => (int) ($kpi['total_tax'] ?? 0),
                'total_discount' => (int) ($kpi['total_discount'] ?? 0),
                'avg_order_value' => $cnt > 0 ? (int) round($rev / $cnt) : 0,
                'active_customers' => (int) ($kpi['active_customers'] ?? 0),
            ],
            'channels' => $channels,
            'top_products' => $topProducts,
            'payment_statuses' => $payRaw,
            'monthly' => $monthly,
            'by_staff' => $byStaff,
        ];
    }

    /** @return array<int, array{label:string, count:int, total:int}> */
    private function monthlySeries(?int $scope, int $months = 6): array
    {
        $parts = explode('-', Jalali::format(gmdate('Y-m-d H:i:s'), 'Y-n', 'Asia/Tehran', false));
        $jy = (int) ($parts[0] ?? 1405);
        $jm = (int) ($parts[1] ?? 1);
        $monthNames = [1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان', 9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'];

        $points = [];
        for ($offset = $months - 1; $offset >= 0; $offset--) {
            $m = $jm - $offset;
            $y = $jy;
            while ($m <= 0) {
                $m += 12;
                $y--;
            }
            $startG = Jalali::fromJalali(sprintf('%04d/%02d/01', $y, $m));
            if ($startG === null) {
                continue;
            }
            $bounds = Jalali::monthBoundsUtc($startG . ' 12:00:00');
            $sql = "SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total
                    FROM invoices
                    WHERE deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized'
                      AND issued_at >= ? AND issued_at < ?";
            $params = [$bounds['start'], $bounds['end']];
            if ($scope !== null) {
                $sql .= ' AND salesperson_id = ?';
                $params[] = $scope;
            }
            $row = $this->db->fetchOne($sql, $params) ?: [];
            $points[] = [
                'label' => ($monthNames[$m] ?? (string) $m) . ' ' . Digits::toPersian($y),
                'count' => (int) ($row['cnt'] ?? 0),
                'total' => (int) ($row['total'] ?? 0),
            ];
        }
        return $points;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function salesRowsForExport(array $filters, ?int $salespersonScope, int $limit = 5000): array
    {
        $scope = $salespersonScope;
        if ($scope === null && !empty($filters['salesperson_id']) && ctype_digit((string) $filters['salesperson_id'])) {
            $scope = (int) $filters['salesperson_id'];
        }
        $where = ["i.deleted_at IS NULL", "i.doc_type = 'invoice'", "i.status = 'finalized'"];
        $params = [];
        if ($scope !== null) {
            $where[] = 'i.salesperson_id = ?';
            $params[] = $scope;
        }
        $fromGreg = $this->parseJalali((string) ($filters['from'] ?? ''));
        if ($fromGreg !== null) {
            $where[] = 'i.issued_at >= ?';
            $params[] = Jalali::dayBoundsUtc($fromGreg . ' 12:00:00')['start'];
        }
        $toGreg = $this->parseJalali((string) ($filters['to'] ?? ''));
        if ($toGreg !== null) {
            $where[] = 'i.issued_at < ?';
            $params[] = Jalali::dayBoundsUtc($toGreg . ' 12:00:00')['end'];
        }
        return $this->db->fetchAll(
            'SELECT i.invoice_number, i.customer_name_snapshot, i.channel, i.salesperson_name_snapshot,
                    i.subtotal, i.discount_amount, i.tax_amount, i.shipping_fee, i.grand_total, i.paid_amount, i.payment_status, i.issued_at
             FROM invoices i WHERE ' . implode(' AND ', $where) . ' ORDER BY i.issued_at DESC LIMIT ' . max(1, min(10000, $limit)),
            $params
        );
    }

    private function parseJalali(string $raw): ?string
    {
        $v = str_replace('-', '/', Digits::toLatin(trim($raw)));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^(13|14)\d{2}\/\d{1,2}\/\d{1,2}$/', $v)) {
            return Jalali::fromJalali($v);
        }
        return null;
    }
}

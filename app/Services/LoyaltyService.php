<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Repositories\LoyaltyTierRepository;

/**
 * Customer loyalty tier calculation and salesperson gamification leaderboard (FR-06, FR-10).
 */
final class LoyaltyService
{
    public function __construct(
        private readonly Database $db,
        private readonly LoyaltyTierRepository $tiers,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Recompute and assign the highest matching active loyalty tier for a customer
     * based on finalized non-deleted invoices.
     */
    public function recalculateForCustomer(int $customerId): ?int
    {
        if ($customerId <= 0) {
            return null;
        }
        $agg = $this->db->fetchOne(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total
             FROM invoices
             WHERE customer_id = ? AND deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized'",
            [$customerId]
        );
        $orders = (int) ($agg['cnt'] ?? 0);
        $spend = (int) ($agg['total'] ?? 0);

        $tiers = $this->tiers->listActive();
        $matchedId = null;
        $bestPriority = PHP_INT_MIN;
        foreach ($tiers as $t) {
            $minSpend = (int) $t['min_spend'];
            $minOrders = (int) $t['min_orders'];
            $prio = (int) $t['priority'];
            if ($spend >= $minSpend && $orders >= $minOrders && $prio >= $bestPriority) {
                $bestPriority = $prio;
                $matchedId = (int) $t['id'];
            }
        }

        $this->db->execute('UPDATE customers SET loyalty_tier_id = ? WHERE id = ?', [$matchedId, $customerId]);
        return $matchedId;
    }

    /** @param array<string, mixed> $actor */
    public function recalculateAll(array $actor, ?Request $request = null): int
    {
        $rows = $this->db->fetchAll('SELECT id FROM customers WHERE deleted_at IS NULL');
        $count = 0;
        foreach ($rows as $r) {
            $this->recalculateForCustomer((int) $r['id']);
            $count++;
        }
        $this->audit->log($actor, 'loyalty.recalculated', 'loyalty_tier', null, null, ['customers' => $count], $request);
        return $count;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function saveTier(array $actor, array $data, ?int $id = null, ?Request $request = null): array
    {
        $nameFa = trim((string) ($data['name_fa'] ?? ''));
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $color = trim((string) ($data['color_hex'] ?? '#059669'));
        $minSpend = max(0, (int) Digits::toLatin(trim((string) ($data['min_spend'] ?? '0'))));
        $minOrders = max(0, (int) Digits::toLatin(trim((string) ($data['min_orders'] ?? '0'))));
        $discount = (float) Digits::toLatin(trim((string) ($data['discount_percent'] ?? '0')));
        $priority = (int) Digits::toLatin(trim((string) ($data['priority'] ?? '10')));
        $isActive = in_array((string) ($data['is_active'] ?? '1'), ['1', 'true', 'on'], true) ? 1 : 0;

        $errors = [];
        if ($nameFa === '') {
            $errors['name_fa'][] = 'عنوان فارسی سطح الزامی است.';
        }
        if ($slug === '' || !preg_match('/^[a-z0-9_-]{2,60}$/', $slug)) {
            $errors['slug'][] = 'شناسه انگلیسی (slug) باید ۲ تا ۶۰ کاراکتر (حروف کوچک، عدد، خط تیره) باشد.';
        } elseif ($this->tiers->findBySlug($slug, $id) !== null) {
            $errors['slug'][] = 'این شناسه قبلاً ثبت شده است.';
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#059669';
        }
        if ($discount < 0 || $discount > 100) {
            $errors['discount_percent'][] = 'درصد تخفیف باید بین ۰ تا ۱۰۰ باشد.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $payload = [
            'slug' => $slug,
            'name_fa' => $nameFa,
            'color_hex' => $color,
            'min_spend' => $minSpend,
            'min_orders' => $minOrders,
            'discount_percent' => $discount,
            'priority' => $priority,
            'is_active' => $isActive,
        ];

        if ($id === null) {
            $newId = $this->tiers->create($payload);
            $row = $this->tiers->findById($newId);
            $this->audit->log($actor, 'loyalty.tier_created', 'loyalty_tier', $newId, null, $payload, $request);
            return $row ?? $payload;
        }

        $existing = $this->tiers->findById($id);
        if ($existing === null) {
            throw new NotFoundException('سطح وفاداری یافت نشد.');
        }
        $this->tiers->update($id, $payload);
        $this->audit->log($actor, 'loyalty.tier_updated', 'loyalty_tier', $id, $existing, $payload, $request);
        return $this->tiers->findById($id) ?? $payload;
    }

    /** @param array<string, mixed> $actor */
    public function deleteTier(array $actor, int $id, ?Request $request = null): void
    {
        $existing = $this->tiers->findById($id);
        if ($existing === null) {
            throw new NotFoundException('سطح وفاداری یافت نشد.');
        }
        $this->tiers->delete($id);
        $this->audit->log($actor, 'loyalty.tier_deleted', 'loyalty_tier', $id, $existing, null, $request);
    }

    /**
     * Compute progress toward the next higher loyalty tier for customer 360° profile (FR-06).
     *
     * @return array{current:?array<string, mixed>, next:?array<string, mixed>, spend:int, orders:int, percent:int}
     */
    public function progressForCustomer(int $customerId): array
    {
        $agg = $this->db->fetchOne(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total
             FROM invoices WHERE customer_id = ? AND deleted_at IS NULL AND doc_type = 'invoice' AND status = 'finalized'",
            [$customerId]
        );
        $orders = (int) ($agg['cnt'] ?? 0);
        $spend = (int) ($agg['total'] ?? 0);
        $tiers = $this->tiers->listActive();
        $current = null;
        $next = null;
        foreach ($tiers as $t) {
            if ($spend >= (int) $t['min_spend'] && $orders >= (int) $t['min_orders']) {
                $current = $t;
            } elseif ($next === null) {
                $next = $t;
            }
        }
        $percent = 100;
        if ($next !== null) {
            $baseSpend = (int) ($current['min_spend'] ?? 0);
            $targetSpend = max(1, (int) $next['min_spend']);
            $pSpend = $targetSpend > $baseSpend
                ? (int) round((max(0, $spend - $baseSpend) / ($targetSpend - $baseSpend)) * 100)
                : 100;
            $percent = max(0, min(99, $pSpend));
        }
        return ['current' => $current, 'next' => $next, 'spend' => $spend, 'orders' => $orders, 'percent' => $percent];
    }

    /** @return array<int, array<string, mixed>> */
    public function memberDistribution(): array
    {
        return $this->db->fetchAll(
            'SELECT lt.id, lt.name_fa, lt.color_hex, lt.min_spend, lt.min_orders, lt.discount_percent,
                    COUNT(c.id) AS member_count
             FROM loyalty_tiers lt
             LEFT JOIN customers c ON c.loyalty_tier_id = lt.id AND c.deleted_at IS NULL
             GROUP BY lt.id
             ORDER BY lt.priority ASC, lt.id ASC'
        );
    }

    /**
     * Salesperson aggregate leaderboard (zero exposure of individual customer/invoice records).
     *
     * @return array<int, array<string, mixed>>
     */
    public function leaderboard(string $period = 'month', int $limit = 15): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $dateClause = '';
        $params = [];
        if ($period === 'today') {
            $b = Jalali::dayBoundsUtc($now);
            $dateClause = ' AND i.issued_at >= ? AND i.issued_at < ?';
            $params = [$b['start'], $b['end']];
        } elseif ($period === 'month') {
            $b = Jalali::monthBoundsUtc($now);
            $dateClause = ' AND i.issued_at >= ? AND i.issued_at < ?';
            $params = [$b['start'], $b['end']];
        } elseif ($period === 'year') {
            $jy = Jalali::currentYear();
            $startGreg = Jalali::fromJalali($jy . '/01/01');
            $endGreg = Jalali::fromJalali(($jy + 1) . '/01/01');
            if ($startGreg !== null && $endGreg !== null) {
                $dateClause = ' AND i.issued_at >= ? AND i.issued_at < ?';
                $params = [Jalali::dayBoundsUtc($startGreg . ' 12:00:00')['start'], Jalali::dayBoundsUtc($endGreg . ' 12:00:00')['start']];
            }
        }

        $rows = $this->db->fetchAll(
            "SELECT u.id AS user_id, u.full_name, r.name_fa AS role_name_fa,
                    COUNT(i.id) AS invoice_count,
                    COALESCE(SUM(i.grand_total), 0) AS total_sales,
                    COUNT(DISTINCT i.customer_id) AS unique_customers
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             LEFT JOIN invoices i ON i.salesperson_id = u.id
                AND i.deleted_at IS NULL
                AND i.doc_type = 'invoice'
                AND i.status = 'finalized'
                {$dateClause}
             WHERE u.deleted_at IS NULL AND u.is_active = 1
             GROUP BY u.id
             ORDER BY total_sales DESC, invoice_count DESC, u.id ASC
             LIMIT " . max(1, min(50, $limit)),
            $params
        );

        $rank = 1;
        foreach ($rows as &$row) {
            $row['rank'] = $rank++;
            $row['invoice_count'] = (int) $row['invoice_count'];
            $row['total_sales'] = (int) $row['total_sales'];
            $row['unique_customers'] = (int) $row['unique_customers'];
            $row['points'] = (int) floor($row['total_sales'] / 100000) + ($row['invoice_count'] * 10);
        }
        unset($row);
        return $rows;
    }
}

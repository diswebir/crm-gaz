<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * FR-06 — configurable loyalty tiers (Bronze → VIP).
 * Tier is COMPUTED from aggregate purchase figures (LTV, order count), never denormalized.
 * A customer qualifies for a tier when EITHER threshold is met (spend OR orders);
 * the highest qualifying tier wins.
 */
final class Loyalty
{
    /** Built-in defaults, mirrored from migration 0007 seed (used pre-migration). */
    private const DEFAULT_TIERS = [
        ['id' => 0, 'name_fa' => 'برنزی',   'min_spend' => 0,           'min_orders' => 0,  'discount_pct' => null, 'color' => 'amber',     'sort_order' => 1],
        ['id' => 0, 'name_fa' => 'نقره‌ای', 'min_spend' => 300000000,   'min_orders' => 3,  'discount_pct' => 2.00,  'color' => 'slate',     'sort_order' => 2],
        ['id' => 0, 'name_fa' => 'طلایی',   'min_spend' => 800000000,   'min_orders' => 8,  'discount_pct' => 4.00,  'color' => 'saffron',   'sort_order' => 3],
        ['id' => 0, 'name_fa' => 'VIP',     'min_spend' => 2000000000,  'min_orders' => 15, 'discount_pct' => 7.00,  'color' => 'pistachio', 'sort_order' => 4],
    ];

    /** @return array<int,array<string,mixed>> */
    public static function tiers(): array
    {
        try {
            $rows = Database::all('SELECT * FROM loyalty_tiers ORDER BY sort_order ASC, id ASC');
            if ($rows !== []) {
                return $rows;
            }
        } catch (\Throwable) {
            // 0012/0007 not migrated yet (setup) — fall back to defaults.
        }
        return array_map(static fn(array $t): array => $t + ['created_at' => null], self::DEFAULT_TIERS);
    }

    public static function tierById(int $id): ?array
    {
        foreach (self::tiers() as $tier) {
            if ((int)$tier['id'] === $id) {
                return $tier;
            }
        }
        return null;
    }

    /** Highest qualifying tier (OR semantics on the two thresholds). */
    public static function tierFor(int $ltv, int $orderCount): ?array
    {
        return self::pickTier(self::tiers(), $ltv, $orderCount);
    }

    /** @param array<int,array<string,mixed>> $tiers */
    public static function pick(array $tiers, int $ltv, int $orderCount): ?array
    {
        return self::pickTier($tiers, $ltv, $orderCount);
    }

    /** @param array<int,array<string,mixed>> $tiers */
    private static function pickTier(array $tiers, int $ltv, int $orderCount): ?array
    {
        $best = null;
        foreach ($tiers as $tier) {
            if ($ltv >= (int)$tier['min_spend'] || $orderCount >= (int)$tier['min_orders']) {
                if ($best === null || (int)$tier['sort_order'] >= (int)$best['sort_order']) {
                    $best = $tier;
                }
            }
        }
        return $best;
    }

    /** Next tier above the given one, or null at the top. */
    public static function nextTier(?array $current): ?array
    {
        $currentSort = $current === null ? -1 : (int)$current['sort_order'];
        foreach (self::tiers() as $tier) {
            if ((int)$tier['sort_order'] > $currentSort) {
                return $tier;
            }
        }
        return null;
    }

    /** @return array{current:?array,next:?array,pct:int,remain_amount:int,remain_orders:int} */
    public static function progress(int $ltv, int $orders): array
    {
        $current = self::tierFor($ltv, $orders);
        $next = self::nextTier($current);
        if ($next === null) {
            return ['current' => $current, 'next' => null, 'pct' => 100, 'remain_amount' => 0, 'remain_orders' => 0];
        }
        $targetSpend = (int)$next['min_spend'];
        $targetOrders = (int)$next['min_orders'];
        $remainAmount = max(0, $targetSpend - $ltv);
        $remainOrders = max(0, $targetOrders - $orders);
        // Progress blend: spend component (primary driver), clamped 0..100.
        $pct = $targetSpend > 0 ? (int)floor(min(1.0, $ltv / $targetSpend) * 100) : 100;
        return ['current' => $current, 'next' => $next, 'pct' => $pct, 'remain_amount' => $remainAmount, 'remain_orders' => $remainOrders];
    }

    /** @return array<int,array<string,mixed>> tier rows for a set of customers in ONE query. */
    public static function aggregates(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }
        $ids = array_map('intval', $customerIds);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::all(
            "SELECT customer_id, COALESCE(SUM(grand_total),0) AS ltv, COUNT(*) AS orders_count, MAX(created_at) AS last_purchase
             FROM invoices WHERE status = 'active' AND customer_id IN ({$marks}) GROUP BY customer_id",
            $ids
        );
        $tiers = self::tiers();
        $map = [];
        foreach ($rows as $row) {
            $ltv = (int)$row['ltv'];
            $orders = (int)$row['orders_count'];
            $map[(int)$row['customer_id']] = [
                'ltv' => $ltv,
                'orders' => $orders,
                'last_purchase' => $row['last_purchase'],
                'tier' => self::pickTier($tiers, $ltv, $orders),
            ];
        }
        return $map;
    }
}

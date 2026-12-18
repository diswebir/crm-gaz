<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Repositories\InventoryMovementRepository;

/**
 * Concurrency-safe, deadlock-free inventory ledger service (FR-01).
 * Locks rows deterministically in product_id ASC order and executes guarded updates.
 */
final class InventoryService
{
    public function __construct(
        private readonly Database $db,
        private readonly InventoryMovementRepository $movements,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Atomically deduct stock for one or more line items.
     *
     * @param array<int, array{product_id:int|string, quantity:int|string}> $items
     */
    public function deductItems(
        array $items,
        string $reason,
        string $refType,
        int $refId,
        ?int $actorId,
        ?string $note = null
    ): void {
        $merged = $this->mergeAndSortItems($items);
        if ($merged === []) {
            return;
        }

        $this->db->writeTransaction(function () use ($merged, $reason, $refType, $refId, $actorId, $note): void {
            $now = gmdate('Y-m-d H:i:s');
            $lock = $this->db->forUpdateClause();

            foreach ($merged as $productId => $qty) {
                $row = $this->db->fetchOne(
                    "SELECT id, name, stock_qty, deleted_at FROM products WHERE id = ?{$lock}",
                    [$productId]
                );

                if ($row === null || $row['deleted_at'] !== null) {
                    throw new NotFoundException('محصول انتخاب‌شده یافت نشد یا حذف شده است.');
                }

                $before = (int) $row['stock_qty'];
                if ($before < $qty) {
                    throw new ConflictException(
                        'موجودی محصول «' . $row['name'] . '» کافی نیست. موجودی فعلی: '
                        . Digits::toPersian($before) . '، تعداد درخواستی: ' . Digits::toPersian($qty) . '.'
                    );
                }

                $affected = $this->db->execute(
                    'UPDATE products SET stock_qty = stock_qty - ?, updated_at = ?
                     WHERE id = ? AND stock_qty >= ? AND deleted_at IS NULL',
                    [$qty, $now, $productId, $qty]
                );

                if ($affected !== 1) {
                    throw new ConflictException(
                        'به‌دلیل ثبت همزمان سفارش دیگر، موجودی محصول «' . $row['name'] . '» کافی نیست.'
                    );
                }

                $this->movements->insert([
                    'product_id' => $productId,
                    'change_qty' => -$qty,
                    'qty_before' => $before,
                    'qty_after' => $before - $qty,
                    'reason' => $reason,
                    'reference_type' => $refType,
                    'reference_id' => $refId,
                    'note' => $note,
                    'created_by' => $actorId,
                ]);
            }
        });
    }

    /**
     * Atomically restore stock (e.g. on invoice cancellation).
     * Intentionally allows soft-deleted products so the ledger remains balanced.
     *
     * @param array<int, array{product_id:int|string, quantity:int|string}> $items
     */
    public function restoreItems(
        array $items,
        string $reason,
        string $refType,
        int $refId,
        ?int $actorId,
        ?string $note = null
    ): void {
        $merged = $this->mergeAndSortItems($items);
        if ($merged === []) {
            return;
        }

        $this->db->writeTransaction(function () use ($merged, $reason, $refType, $refId, $actorId, $note): void {
            $now = gmdate('Y-m-d H:i:s');
            $lock = $this->db->forUpdateClause();

            foreach ($merged as $productId => $qty) {
                $row = $this->db->fetchOne(
                    "SELECT id, stock_qty FROM products WHERE id = ?{$lock}",
                    [$productId]
                );
                if ($row === null) {
                    throw new NotFoundException('محصول مرتبط برای برگشت موجودی یافت نشد.');
                }

                $before = (int) $row['stock_qty'];
                $after = $before + $qty;

                $this->db->execute(
                    'UPDATE products SET stock_qty = stock_qty + ?, updated_at = ? WHERE id = ?',
                    [$qty, $now, $productId]
                );

                $this->movements->insert([
                    'product_id' => $productId,
                    'change_qty' => $qty,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reason' => $reason,
                    'reference_type' => $refType,
                    'reference_id' => $refId,
                    'note' => $note,
                    'created_by' => $actorId,
                ]);
            }
        });
    }

    /**
     * Manual stock adjustment (restock, damage, or signed correction).
     *
     * @param array<string, mixed> $actor
     * @return array{qty_before:int, qty_after:int, change_qty:int}
     */
    public function adjustStock(
        array $actor,
        int $productId,
        int $delta,
        string $reason,
        ?string $note = null,
        ?Request $request = null
    ): array {
        if (!in_array($reason, ['restock', 'damage', 'adjustment'], true)) {
            throw new ValidationException(['reason' => ['دلیل تغییر موجودی معتبر نیست.']]);
        }
        if ($delta === 0) {
            throw new ValidationException(['quantity' => ['تعداد تغییر موجودی نمی‌تواند صفر باشد.']]);
        }
        if ($reason === 'restock' && $delta < 0) {
            throw new ValidationException(['quantity' => ['مقدار شارژ انبار باید مثبت باشد.']]);
        }
        if ($reason === 'damage' && $delta > 0) {
            throw new ValidationException(['quantity' => ['مقدار ضایعات باید منفی باشد.']]);
        }

        $cleanNote = trim((string) $note);
        if (mb_strlen($cleanNote) > 255) {
            throw new ValidationException(['note' => ['توضیح نباید بیشتر از ۲۵۵ کاراکتر باشد.']]);
        }

        $result = $this->db->writeTransaction(function () use ($actor, $productId, $delta, $reason, $cleanNote): array {
            $now = gmdate('Y-m-d H:i:s');
            $lock = $this->db->forUpdateClause();
            $row = $this->db->fetchOne(
                "SELECT id, name, stock_qty, deleted_at FROM products WHERE id = ?{$lock}",
                [$productId]
            );
            if ($row === null || $row['deleted_at'] !== null) {
                throw new NotFoundException('محصول مورد نظر یافت نشد.');
            }

            $before = (int) $row['stock_qty'];
            $after = $before + $delta;
            if ($after < 0) {
                throw new ConflictException(
                    'موجودی محصول «' . $row['name'] . '» نمی‌تواند منفی شود. موجودی فعلی: '
                    . Digits::toPersian($before) . '.'
                );
            }

            if ($delta < 0) {
                $affected = $this->db->execute(
                    'UPDATE products SET stock_qty = stock_qty + ?, updated_at = ?
                     WHERE id = ? AND stock_qty >= ? AND deleted_at IS NULL',
                    [$delta, $now, $productId, abs($delta)]
                );
                if ($affected !== 1) {
                    throw new ConflictException('موجودی محصول برای این کاهش کافی نیست.');
                }
            } else {
                $this->db->execute(
                    'UPDATE products SET stock_qty = stock_qty + ?, updated_at = ?
                     WHERE id = ? AND deleted_at IS NULL',
                    [$delta, $now, $productId]
                );
            }

            $this->movements->insert([
                'product_id' => $productId,
                'change_qty' => $delta,
                'qty_before' => $before,
                'qty_after' => $after,
                'reason' => $reason,
                'reference_type' => 'manual',
                'reference_id' => null,
                'note' => $cleanNote !== '' ? $cleanNote : null,
                'created_by' => isset($actor['id']) ? (int) $actor['id'] : null,
            ]);

            return ['qty_before' => $before, 'qty_after' => $after, 'change_qty' => $delta, 'name' => (string) $row['name']];
        });

        $this->audit->log($actor, 'product.stock_adjusted', 'product', $productId, [
            'stock_qty' => $result['qty_before'],
        ], [
            'stock_qty' => $result['qty_after'],
            'change_qty' => $delta,
            'reason' => $reason,
            'note' => $cleanNote !== '' ? $cleanNote : null,
        ], $request);

        return [
            'qty_before' => $result['qty_before'],
            'qty_after' => $result['qty_after'],
            'change_qty' => $delta,
        ];
    }

    /**
     * @param array<int, array{product_id:int|string, quantity:int|string}> $items
     * @return array<int, int> Sorted ascending by product_id
     */
    private function mergeAndSortItems(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $pid = (int) ($item['product_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                throw new ValidationException(['items' => ['شناسه محصول و تعداد باید مقادیر صحیح مثبت باشند.']]);
            }
            $merged[$pid] = ($merged[$pid] ?? 0) + $qty;
        }
        ksort($merged, SORT_NUMERIC);
        return $merged;
    }
}

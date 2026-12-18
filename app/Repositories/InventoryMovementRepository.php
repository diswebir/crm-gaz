<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class InventoryMovementRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $this->db->execute(
            'INSERT INTO inventory_movements (product_id, change_qty, qty_before, qty_after, reason, reference_type, reference_id, note, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $data['product_id'],
                (int) $data['change_qty'],
                (int) $data['qty_before'],
                (int) $data['qty_after'],
                (string) $data['reason'],
                $data['reference_type'] ?? null,
                $data['reference_id'] ?? null,
                $data['note'] ?? null,
                $data['created_by'] ?? null,
                gmdate('Y-m-d H:i:s'),
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int} */
    public function paginateByProduct(int $productId, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $total = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM inventory_movements WHERE product_id = ?',
            [$productId]
        );
        $offset = ($page - 1) * $perPage;

        $items = $this->db->fetchAll(
            "SELECT m.*, u.full_name AS actor_name
             FROM inventory_movements m
             LEFT JOIN users u ON u.id = m.created_by
             WHERE m.product_id = ?
             ORDER BY m.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            [$productId]
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            'initial' => 'موجودی اولیه',
            'restock' => 'شارژ انبار',
            'invoice_deduct' => 'کسر بابت فاکتور',
            'invoice_cancel' => 'برگشت از ابطال فاکتور',
            'damage' => 'ضایعات / خرابی',
            'adjustment' => 'اصلاح دستی انبار',
            'import' => 'ورود گروهی',
            default => $reason,
        };
    }
}

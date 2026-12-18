<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class ProductBatchRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        $where = $includeDeleted ? 'id = ?' : 'id = ? AND deleted_at IS NULL';
        return $this->db->fetchOne("SELECT * FROM product_batches WHERE {$where} LIMIT 1", [$id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function forProduct(int $productId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM product_batches WHERE product_id = ? AND deleted_at IS NULL ORDER BY expiry_date ASC, id DESC',
            [$productId]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listExpiring(int $withinDays = 30): array
    {
        $withinDays = max(0, min(365, $withinDays));
        $cutoff = gmdate('Y-m-d', strtotime("+{$withinDays} days"));
        return $this->db->fetchAll(
            'SELECT b.*, p.name AS product_name, p.sku AS product_sku, p.unit AS product_unit
             FROM product_batches b
             INNER JOIN products p ON p.id = b.product_id AND p.deleted_at IS NULL
             WHERE b.deleted_at IS NULL AND b.remaining_qty > 0 AND b.expiry_date <= ?
             ORDER BY b.expiry_date ASC, b.id ASC',
            [$cutoff]
        );
    }

    public function countExpiring(int $withinDays = 30): int
    {
        $cutoff = gmdate('Y-m-d', strtotime("+{$withinDays} days"));
        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM product_batches b
             INNER JOIN products p ON p.id = b.product_id AND p.deleted_at IS NULL
             WHERE b.deleted_at IS NULL AND b.remaining_qty > 0 AND b.expiry_date <= ?',
            [$cutoff]
        );
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO product_batches (product_id, batch_code, produced_date, expiry_date, initial_qty, remaining_qty, notes, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $data['product_id'],
                $data['batch_code'],
                $data['produced_date'] ?? null,
                $data['expiry_date'],
                (int) $data['initial_qty'],
                (int) $data['remaining_qty'],
                $data['notes'] ?? null,
                $data['created_by'] ?? null,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function updateRemaining(int $id, int $remainingQty): void
    {
        $this->db->execute(
            'UPDATE product_batches SET remaining_qty = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [max(0, $remainingQty), gmdate('Y-m-d H:i:s'), $id]
        );
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE product_batches SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }
}

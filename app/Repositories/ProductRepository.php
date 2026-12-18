<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Digits;

final class ProductRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        $where = $includeDeleted ? 'id = ?' : 'id = ? AND deleted_at IS NULL';
        return $this->db->fetchOne("SELECT * FROM products WHERE {$where} LIMIT 1", [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySku(string $sku, ?int $excludeId = null): ?array
    {
        $norm = strtolower(trim($sku));
        if ($norm === '') {
            return null;
        }
        $sql = 'SELECT * FROM products WHERE LOWER(sku) = ? AND deleted_at IS NULL';
        $params = [$norm];
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }
        return $this->db->fetchOne($sql . ' LIMIT 1', $params);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function paginate(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = ['deleted_at IS NULL'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $qNorm = Digits::normalizePersianText(Digits::toLatin($q));
            $like = '%' . $qNorm . '%';
            $likeRaw = '%' . $q . '%';
            $where[] = '(name LIKE ? OR sku LIKE ? OR name LIKE ? OR sku LIKE ? OR nut_type LIKE ?)';
            array_push($params, $like, $like, $likeRaw, $likeRaw, $like);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'is_active = 0';
        }

        if (!empty($filters['low_stock']) && (string) $filters['low_stock'] === '1') {
            $where[] = 'stock_qty <= low_stock_threshold';
        }

        $gazType = trim((string) ($filters['gaz_type'] ?? ''));
        if ($gazType !== '') {
            $where[] = 'gaz_type = ?';
            $params[] = $gazType;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM products WHERE {$whereSql}", $params);
        $offset = ($page - 1) * $perPage;

        $items = $this->db->fetchAll(
            "SELECT * FROM products WHERE {$whereSql} ORDER BY is_active DESC, id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO products (sku, name, description, unit, price_retail, price_online, price_wholesale, stock_qty, low_stock_threshold, gaz_type, nut_type, nut_percentage, weight_grams, packaging_type, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['sku'],
                $data['name'],
                $data['description'] ?? null,
                $data['unit'] ?? 'بسته',
                (int) $data['price_retail'],
                (int) $data['price_online'],
                (int) $data['price_wholesale'],
                (int) $data['stock_qty'],
                (int) $data['low_stock_threshold'],
                $data['gaz_type'] ?? null,
                $data['nut_type'] ?? null,
                $data['nut_percentage'] ?? null,
                $data['weight_grams'] ?? null,
                $data['packaging_type'] ?? null,
                isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $allowed = [
            'sku', 'name', 'description', 'unit', 'price_retail', 'price_online',
            'price_wholesale', 'low_stock_threshold', 'gaz_type', 'nut_type',
            'nut_percentage', 'weight_grams', 'packaging_type', 'is_active',
        ];
        $fields = [];
        $params = [];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "{$col} = ?";
                $params[] = $data[$col];
            }
        }
        if ($fields === []) {
            return;
        }
        $fields[] = 'updated_at = ?';
        $params[] = gmdate('Y-m-d H:i:s');
        $params[] = $id;

        $this->db->execute('UPDATE products SET ' . implode(', ', $fields) . ' WHERE id = ? AND deleted_at IS NULL', $params);
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE products SET deleted_at = ?, is_active = 0, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }

    public function countLowStock(): int
    {
        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND is_active = 1 AND stock_qty <= low_stock_threshold'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function lowStockList(int $limit = 10): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->fetchAll(
            "SELECT * FROM products
             WHERE deleted_at IS NULL AND is_active = 1 AND stock_qty <= low_stock_threshold
             ORDER BY stock_qty ASC, id ASC
             LIMIT {$limit}"
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function searchActiveForPicker(string $q, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $trimmed = trim($q);
        if ($trimmed === '') {
            return $this->db->fetchAll(
                "SELECT id, sku, name, unit, price_retail, price_online, price_wholesale, stock_qty, low_stock_threshold
                 FROM products
                 WHERE deleted_at IS NULL AND is_active = 1
                 ORDER BY name ASC
                 LIMIT {$limit}"
            );
        }

        $qNorm = Digits::normalizePersianText(Digits::toLatin($trimmed));
        $like = '%' . $qNorm . '%';
        $likeRaw = '%' . $trimmed . '%';
        return $this->db->fetchAll(
            "SELECT id, sku, name, unit, price_retail, price_online, price_wholesale, stock_qty, low_stock_threshold
             FROM products
             WHERE deleted_at IS NULL AND is_active = 1
               AND (name LIKE ? OR sku LIKE ? OR name LIKE ? OR sku LIKE ?)
             ORDER BY name ASC
             LIMIT {$limit}",
            [$like, $like, $likeRaw, $likeRaw]
        );
    }
}

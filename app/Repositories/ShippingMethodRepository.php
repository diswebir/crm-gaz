<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class ShippingMethodRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM shipping_methods WHERE deleted_at IS NULL ORDER BY sort_order ASC, id ASC'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listActive(): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM shipping_methods WHERE deleted_at IS NULL AND is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        $where = $includeDeleted ? 'id = ?' : 'id = ? AND deleted_at IS NULL';
        return $this->db->fetchOne("SELECT * FROM shipping_methods WHERE {$where} LIMIT 1", [$id]);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO shipping_methods (name, code, default_fee, is_active, sort_order, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $data['name'],
                $data['code'] ?? null,
                (int) ($data['default_fee'] ?? 0),
                isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
                (int) ($data['sort_order'] ?? 0),
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $allowed = ['name', 'code', 'default_fee', 'is_active', 'sort_order'];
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

        $this->db->execute('UPDATE shipping_methods SET ' . implode(', ', $fields) . ' WHERE id = ? AND deleted_at IS NULL', $params);
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE shipping_methods SET deleted_at = ?, is_active = 0, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }
}

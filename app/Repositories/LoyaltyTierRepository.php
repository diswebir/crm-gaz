<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class LoyaltyTierRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function listAll(): array
    {
        return $this->db->fetchAll('SELECT * FROM loyalty_tiers ORDER BY priority ASC, id ASC');
    }

    /** @return array<int, array<string, mixed>> */
    public function listActive(): array
    {
        return $this->db->fetchAll('SELECT * FROM loyalty_tiers WHERE is_active = 1 ORDER BY priority ASC, id ASC');
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM loyalty_tiers WHERE id = ? LIMIT 1', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug, ?int $excludeId = null): ?array
    {
        $sql = 'SELECT * FROM loyalty_tiers WHERE slug = ?';
        $params = [$slug];
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }
        return $this->db->fetchOne($sql . ' LIMIT 1', $params);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO loyalty_tiers (slug, name_fa, color_hex, min_spend, min_orders, discount_percent, priority, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['slug'],
                $data['name_fa'],
                $data['color_hex'] ?? '#64748b',
                (int) ($data['min_spend'] ?? 0),
                (int) ($data['min_orders'] ?? 0),
                number_format((float) ($data['discount_percent'] ?? 0), 2, '.', ''),
                (int) ($data['priority'] ?? 0),
                (int) ($data['is_active'] ?? 1),
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE loyalty_tiers SET slug = ?, name_fa = ?, color_hex = ?, min_spend = ?, min_orders = ?, discount_percent = ?, priority = ?, is_active = ?, updated_at = ? WHERE id = ?',
            [
                $data['slug'],
                $data['name_fa'],
                $data['color_hex'] ?? '#64748b',
                (int) ($data['min_spend'] ?? 0),
                (int) ($data['min_orders'] ?? 0),
                number_format((float) ($data['discount_percent'] ?? 0), 2, '.', ''),
                (int) ($data['priority'] ?? 0),
                (int) ($data['is_active'] ?? 1),
                gmdate('Y-m-d H:i:s'),
                $id,
            ]
        );
    }

    public function delete(int $id): void
    {
        $this->db->execute('UPDATE customers SET loyalty_tier_id = NULL WHERE loyalty_tier_id = ?', [$id]);
        $this->db->execute('DELETE FROM loyalty_tiers WHERE id = ?', [$id]);
    }
}

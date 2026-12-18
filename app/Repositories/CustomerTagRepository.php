<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class CustomerTagRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function listAll(): array
    {
        return $this->db->fetchAll('SELECT * FROM customer_tags ORDER BY id ASC');
    }

    /** @return array<int, array<string, mixed>> */
    public function forCustomer(int $customerId): array
    {
        return $this->db->fetchAll(
            'SELECT t.* FROM customer_tags t
             INNER JOIN customer_tag_links l ON l.tag_id = t.id
             WHERE l.customer_id = ?
             ORDER BY t.id ASC',
            [$customerId]
        );
    }

    /**
     * @param int[] $customerIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function forCustomers(array $customerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds), static fn(int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            "SELECT l.customer_id, t.id, t.slug, t.name_fa, t.color_hex
             FROM customer_tag_links l
             INNER JOIN customer_tags t ON t.id = l.tag_id
             WHERE l.customer_id IN ({$ph})
             ORDER BY t.id ASC",
            $ids
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['customer_id']][] = $r;
        }
        return $map;
    }

    /** @param int[] $tagIds */
    public function syncForCustomer(int $customerId, array $tagIds): void
    {
        $clean = array_values(array_unique(array_filter(array_map('intval', $tagIds), static fn(int $i): bool => $i > 0)));
        $this->db->transaction(function () use ($customerId, $clean): void {
            $this->db->execute('DELETE FROM customer_tag_links WHERE customer_id = ?', [$customerId]);
            if ($clean === []) {
                return;
            }
            $ignore = $this->db->insertIgnoreKeyword();
            $now = gmdate('Y-m-d H:i:s');
            foreach ($clean as $tid) {
                $exists = $this->db->fetchColumn('SELECT id FROM customer_tags WHERE id = ? LIMIT 1', [$tid]);
                if ($exists !== false) {
                    $this->db->execute(
                        "{$ignore} INTO customer_tag_links (customer_id, tag_id, created_at) VALUES (?, ?, ?)",
                        [$customerId, $tid, $now]
                    );
                }
            }
        });
    }

    public function create(string $slug, string $nameFa, string $colorHex = '#059669'): int
    {
        $this->db->execute(
            'INSERT INTO customer_tags (slug, name_fa, color_hex, created_at) VALUES (?, ?, ?, ?)',
            [$slug, $nameFa, $colorHex, gmdate('Y-m-d H:i:s')]
        );
        return $this->db->lastInsertId();
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM customer_tags WHERE id = ?', [$id]);
    }
}

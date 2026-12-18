<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class CustomerNoteRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function listByCustomer(int $customerId, int $limit = 50, int $offset = 0): array
    {
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        return $this->db->fetchAll(
            "SELECT * FROM customer_notes
             WHERE customer_id = ? AND deleted_at IS NULL
             ORDER BY id DESC
             LIMIT {$limit} OFFSET {$offset}",
            [$customerId]
        );
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        $where = $includeDeleted ? 'id = ?' : 'id = ? AND deleted_at IS NULL';
        return $this->db->fetchOne("SELECT * FROM customer_notes WHERE {$where} LIMIT 1", [$id]);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO customer_notes (customer_id, author_user_id, author_name_snapshot, body, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                (int) $data['customer_id'],
                $data['author_user_id'] ?? null,
                (string) $data['author_name_snapshot'],
                (string) $data['body'],
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE customer_notes SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }
}

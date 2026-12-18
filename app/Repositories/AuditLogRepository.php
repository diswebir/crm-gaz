<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Append-only audit log repository (ENH-05).
 * Intentionally exposes NO update() or delete() methods.
 */
final class AuditLogRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $entry */
    public function insert(array $entry): int
    {
        $this->db->execute(
            'INSERT INTO audit_logs (actor_user_id, actor_name_snapshot, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $entry['actor_user_id'] ?? null,
                $entry['actor_name_snapshot'] ?? null,
                (string) $entry['action'],
                (string) $entry['entity_type'],
                $entry['entity_id'] ?? null,
                $entry['old_values'] ?? null,
                $entry['new_values'] ?? null,
                $entry['ip_address'] ?? null,
                $entry['user_agent'] ?? null,
                gmdate('Y-m-d H:i:s'),
            ]
        );
        return $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function list(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['action'])) {
            $where[] = 'action = ?';
            $params[] = (string) $filters['action'];
        }
        if (!empty($filters['entity_type'])) {
            $where[] = 'entity_type = ?';
            $params[] = (string) $filters['entity_type'];
        }
        if (!empty($filters['entity_id'])) {
            $where[] = 'entity_id = ?';
            $params[] = (int) $filters['entity_id'];
        }
        if (!empty($filters['actor_user_id'])) {
            $where[] = 'actor_user_id = ?';
            $params[] = (int) $filters['actor_user_id'];
        }

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);

        return $this->db->fetchAll(
            'SELECT * FROM audit_logs WHERE ' . implode(' AND ', $where) . " ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}",
            $params
        );
    }
}

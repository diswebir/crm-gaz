<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class FollowupRepository
{
    public const TYPES = [
        'call' => 'تماس تلفنی',
        'meeting' => 'جلسه حضوری',
        'message' => 'پیام / پیام‌رسان',
        'other' => 'سایر',
    ];

    public const STATUSES = [
        'pending' => 'در انتظار',
        'done' => 'انجام‌شده',
        'cancelled' => 'لغوشده',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, ?int $assignedToScope = null): ?array
    {
        $sql = 'SELECT f.*, c.full_name AS customer_name, c.phone AS customer_phone, c.assigned_to AS customer_assigned_to, u.full_name AS assignee_name
                FROM customer_followups f
                INNER JOIN customers c ON c.id = f.customer_id AND c.deleted_at IS NULL
                LEFT JOIN users u ON u.id = f.assigned_to
                WHERE f.id = ? AND f.deleted_at IS NULL';
        $params = [$id];
        if ($assignedToScope !== null) {
            $sql .= ' AND (f.assigned_to = ? AND c.assigned_to = ?)';
            $params[] = $assignedToScope;
            $params[] = $assignedToScope;
        }
        return $this->db->fetchOne($sql . ' LIMIT 1', $params);
    }

    /** @return array<int, array<string, mixed>> */
    public function forCustomer(int $customerId, int $limit = 30): array
    {
        return $this->db->fetchAll(
            'SELECT f.*, u.full_name AS assignee_name
             FROM customer_followups f
             LEFT JOIN users u ON u.id = f.assigned_to
             WHERE f.customer_id = ? AND f.deleted_at IS NULL
             ORDER BY CASE f.status WHEN \'pending\' THEN 0 ELSE 1 END ASC, f.due_at ASC
             LIMIT ' . max(1, min(100, $limit)),
            [$customerId]
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function list(array $filters, ?int $assignedToScope, int $limit = 100): array
    {
        $where = ['f.deleted_at IS NULL', 'c.deleted_at IS NULL'];
        $params = [];
        if ($assignedToScope !== null) {
            $where[] = 'f.assigned_to = ?';
            $where[] = 'c.assigned_to = ?';
            $params[] = $assignedToScope;
            $params[] = $assignedToScope;
        }
        $status = trim((string) ($filters['status'] ?? 'pending'));
        if ($status === 'overdue') {
            $where[] = "f.status = 'pending' AND f.due_at < ?";
            $params[] = gmdate('Y-m-d H:i:s');
        } elseif (in_array($status, ['pending', 'done', 'cancelled'], true)) {
            $where[] = 'f.status = ?';
            $params[] = $status;
        }

        $sql = 'SELECT f.*, c.full_name AS customer_name, c.company_name AS customer_company, c.phone AS customer_phone, u.full_name AS assignee_name
                FROM customer_followups f
                INNER JOIN customers c ON c.id = f.customer_id
                LEFT JOIN users u ON u.id = f.assigned_to
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY f.due_at ASC, f.id DESC
                LIMIT ' . max(1, min(300, $limit));
        return $this->db->fetchAll($sql, $params);
    }

    public function countPendingDue(int $userId, bool $allUsers = false): int
    {
        $endOfToday = gmdate('Y-m-d 23:59:59', strtotime('+1 day'));
        if ($allUsers) {
            return (int) $this->db->fetchColumn(
                "SELECT COUNT(*) FROM customer_followups f INNER JOIN customers c ON c.id = f.customer_id AND c.deleted_at IS NULL
                 WHERE f.deleted_at IS NULL AND f.status = 'pending' AND f.due_at <= ?",
                [$endOfToday]
            );
        }
        return (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM customer_followups f INNER JOIN customers c ON c.id = f.customer_id AND c.deleted_at IS NULL
             WHERE f.deleted_at IS NULL AND f.status = 'pending' AND f.assigned_to = ? AND c.assigned_to = ? AND f.due_at <= ?",
            [$userId, $userId, $endOfToday]
        );
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO customer_followups (customer_id, assigned_to, created_by, followup_type, title, notes, due_at, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?)',
            [
                (int) $data['customer_id'],
                (int) $data['assigned_to'],
                $data['created_by'] ?? null,
                $data['followup_type'],
                $data['title'],
                $data['notes'] ?: null,
                $data['due_at'],
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function markDone(int $id, ?string $outcome = null): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "UPDATE customer_followups SET status = 'done', outcome = ?, completed_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL",
            [$outcome ?: null, $now, $now, $id]
        );
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE customer_followups SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL', [$now, $now, $id]);
    }
}

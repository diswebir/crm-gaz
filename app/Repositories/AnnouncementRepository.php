<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class AnnouncementRepository
{
    public const PRIORITIES = [
        'normal' => 'عادی',
        'important' => 'مهم',
        'urgent' => 'فوری',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function listForUser(int $userId, int $roleId, int $limit = 50): array
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->fetchAll(
            "SELECT a.*, ar.read_at
             FROM announcements a
             LEFT JOIN announcement_reads ar ON ar.announcement_id = a.id AND ar.user_id = ?
             WHERE a.deleted_at IS NULL
               AND (a.expires_at IS NULL OR a.expires_at >= ?)
               AND (a.target_type = 'all'
                    OR (a.target_type = 'role' AND a.target_role_id = ?)
                    OR (a.target_type = 'user' AND a.target_user_id = ?))
             ORDER BY CASE a.priority WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END ASC, a.id DESC
             LIMIT " . max(1, min(100, $limit)),
            [$userId, $now, $roleId, $userId]
        );
    }

    public function countUnread(int $userId, int $roleId): int
    {
        $now = gmdate('Y-m-d H:i:s');
        return (int) $this->db->fetchColumn(
            "SELECT COUNT(*)
             FROM announcements a
             LEFT JOIN announcement_reads ar ON ar.announcement_id = a.id AND ar.user_id = ?
             WHERE a.deleted_at IS NULL
               AND ar.read_at IS NULL
               AND (a.expires_at IS NULL OR a.expires_at >= ?)
               AND (a.target_type = 'all'
                    OR (a.target_type = 'role' AND a.target_role_id = ?)
                    OR (a.target_type = 'user' AND a.target_user_id = ?))",
            [$userId, $now, $roleId, $userId]
        );
    }

    /**
     * Record a read receipt only when the announcement is actually visible to
     * the user (P3-T02 hardening); foreign/nonexistent ids return false so the
     * controller can answer 404 instead of leaking existence or hitting an FK 500.
     */
    public function markRead(int $announcementId, int $userId): bool
    {
        $roleId = $this->db->fetchColumn('SELECT role_id FROM users WHERE id = ? AND deleted_at IS NULL', [$userId]);
        if ($roleId === false) {
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        $visible = $this->db->fetchColumn(
            "SELECT id FROM announcements
             WHERE id = ? AND deleted_at IS NULL
               AND (expires_at IS NULL OR expires_at >= ?)
               AND (target_type = 'all'
                    OR (target_type = 'role' AND target_role_id = ?)
                    OR (target_type = 'user' AND target_user_id = ?))",
            [$announcementId, $now, (int) $roleId, $userId]
        );
        if ($visible === false) {
            return false;
        }
        $ignore = $this->db->insertIgnoreKeyword();
        $this->db->execute(
            "{$ignore} INTO announcement_reads (announcement_id, user_id, read_at) VALUES (?, ?, ?)",
            [$announcementId, $userId, gmdate('Y-m-d H:i:s')]
        );
        return true;
    }

    /** @return array<int, array<string, mixed>> */
    public function listAllForAdmin(int $limit = 100): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, r.name_fa AS target_role_name, u.full_name AS target_user_name,
                    (SELECT COUNT(*) FROM announcement_reads ar WHERE ar.announcement_id = a.id) AS read_count
             FROM announcements a
             LEFT JOIN roles r ON r.id = a.target_role_id
             LEFT JOIN users u ON u.id = a.target_user_id
             WHERE a.deleted_at IS NULL
             ORDER BY a.id DESC LIMIT ' . max(1, min(200, $limit))
        );
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO announcements (title, body, priority, target_type, target_role_id, target_user_id, created_by, author_name_snapshot, expires_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['title'],
                $data['body'],
                $data['priority'],
                $data['target_type'],
                $data['target_role_id'] ?? null,
                $data['target_user_id'] ?? null,
                $data['created_by'] ?? null,
                $data['author_name_snapshot'],
                $data['expires_at'] ?? null,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE announcements SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL', [$now, $now, $id]);
    }
}

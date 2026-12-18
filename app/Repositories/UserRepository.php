<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class UserRepository
{
    private const BASE_SELECT = 'SELECT u.*, r.slug AS role_slug, r.name_fa AS role_name_fa, r.hierarchy_level
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        $where = $includeDeleted ? 'u.id = ?' : 'u.id = ? AND u.deleted_at IS NULL';
        return $this->db->fetchOne(self::BASE_SELECT . " WHERE {$where} LIMIT 1", [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByUsernameOrEmail(string $identity): ?array
    {
        $norm = strtolower(trim($identity));
        if ($norm === '') {
            return null;
        }
        return $this->db->fetchOne(
            self::BASE_SELECT . ' WHERE (LOWER(u.username) = ? OR LOWER(u.email) = ?) AND u.deleted_at IS NULL LIMIT 1',
            [$norm, $norm]
        );
    }

    public function usernameExists(string $username, ?int $excludeId = null): bool
    {
        $sql = 'SELECT 1 FROM users WHERE LOWER(username) = ? AND deleted_at IS NULL';
        $params = [strtolower(trim($username))];
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }
        return $this->db->fetchColumn($sql . ' LIMIT 1', $params) !== false;
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        $norm = strtolower(trim($email));
        if ($norm === '') {
            return false;
        }
        $sql = 'SELECT 1 FROM users WHERE LOWER(email) = ? AND deleted_at IS NULL';
        $params = [$norm];
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }
        return $this->db->fetchColumn($sql . ' LIMIT 1', $params) !== false;
    }

    public function countActiveByRoleSlug(string $slug): int
    {
        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id
             WHERE r.slug = ? AND u.is_active = 1 AND u.deleted_at IS NULL',
            [$slug]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listActive(?int $excludeId = null): array
    {
        $sql = self::BASE_SELECT . ' WHERE u.is_active = 1 AND u.deleted_at IS NULL';
        $params = [];
        if ($excludeId !== null) {
            $sql .= ' AND u.id != ?';
            $params[] = $excludeId;
        }
        $sql .= ' ORDER BY r.hierarchy_level DESC, u.full_name ASC';
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function paginateWithStats(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = ['u.deleted_at IS NULL'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $roleSlug = trim((string) ($filters['role'] ?? ''));
        if ($roleSlug !== '') {
            $where[] = 'r.slug = ?';
            $params[] = $roleSlug;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'u.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'u.is_active = 0';
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE {$whereSql}",
            $params
        );

        $offset = ($page - 1) * $perPage;
        $items = $this->db->fetchAll(
            "SELECT u.*, r.slug AS role_slug, r.name_fa AS role_name_fa, r.hierarchy_level,
                    (SELECT COUNT(*) FROM customers c WHERE c.assigned_to = u.id AND c.deleted_at IS NULL) AS customer_count,
                    (SELECT COUNT(*) FROM invoices i WHERE i.salesperson_id = u.id AND i.doc_type = 'invoice' AND i.status = 'finalized' AND i.deleted_at IS NULL) AS invoice_count
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE {$whereSql}
             ORDER BY r.hierarchy_level DESC, u.id ASC
             LIMIT {$perPage} OFFSET {$offset}",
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
            'INSERT INTO users (role_id, full_name, username, email, phone, password_hash, is_active, theme_mode, theme_palette, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $data['role_id'],
                $data['full_name'],
                strtolower((string) $data['username']),
                $data['email'] ?? null,
                $data['phone'] ?? null,
                $data['password_hash'],
                isset($data['is_active']) ? ((int) (bool) $data['is_active']) : 1,
                $data['theme_mode'] ?? 'system',
                $data['theme_palette'] ?? null,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $fields = [];
        $params = [];
        $allowed = ['role_id', 'full_name', 'username', 'email', 'phone', 'password_hash', 'is_active', 'theme_mode', 'theme_palette'];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "{$col} = ?";
                $params[] = $col === 'username' ? strtolower((string) $data[$col]) : $data[$col];
            }
        }
        if ($fields === []) {
            return;
        }
        $fields[] = 'updated_at = ?';
        $params[] = gmdate('Y-m-d H:i:s');
        $params[] = $id;

        $this->db->execute('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ? AND deleted_at IS NULL', $params);
    }

    public function updateLastLogin(int $id): void
    {
        $this->db->execute('UPDATE users SET last_login_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $id]);
    }

    public function updateTheme(int $id, string $mode, ?string $palette = null, bool $updatePalette = false): void
    {
        $now = gmdate('Y-m-d H:i:s');
        if ($updatePalette) {
            $this->db->execute(
                'UPDATE users SET theme_mode = ?, theme_palette = ?, updated_at = ? WHERE id = ?',
                [$mode, $palette, $now, $id]
            );
            return;
        }
        $this->db->execute(
            'UPDATE users SET theme_mode = ?, updated_at = ? WHERE id = ?',
            [$mode, $now, $id]
        );
    }

    public function updatePassword(int $id, string $passwordHash): void
    {
        $this->db->execute(
            'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
            [$passwordHash, gmdate('Y-m-d H:i:s'), $id]
        );
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->execute(
            'UPDATE users SET is_active = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$active ? 1 : 0, gmdate('Y-m-d H:i:s'), $id]
        );
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE users SET deleted_at = ?, is_active = 0, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }
}

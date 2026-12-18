<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class RoleRepository
{
    /** @var array<int, string[]> */
    private array $permCache = [];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT * FROM roles ORDER BY hierarchy_level DESC, id ASC');
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM roles WHERE id = ? LIMIT 1', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->fetchOne('SELECT * FROM roles WHERE slug = ? LIMIT 1', [$slug]);
    }

    /** @return string[] */
    public function permissionsForRole(int $roleId): array
    {
        if (isset($this->permCache[$roleId])) {
            return $this->permCache[$roleId];
        }

        $rows = $this->db->fetchAll(
            'SELECT p.slug
             FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?
             ORDER BY p.slug ASC',
            [$roleId]
        );
        $this->permCache[$roleId] = array_map(static fn(array $r): string => (string) $r['slug'], $rows);
        return $this->permCache[$roleId];
    }

    public function flushCache(): void
    {
        $this->permCache = [];
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Granular permission checks, cached per request. super_admin is allowed everything.
 */
final class Rbac
{
    /** @var array<int, array<string,true>> */
    private static array $cache = [];

    public static function can(string $permission): bool
    {
        $user = Auth::user();
        if ($user === null) {
            return false;
        }
        if (($user['role'] ?? '') === 'super_admin') {
            return true;
        }
        $userId = (int)$user['id'];
        if (!array_key_exists($userId, self::$cache)) {
            $keys = Database::all(
                'SELECT `p`.`key` FROM role_permissions rp
                 JOIN permissions p ON p.id = rp.permission_id
                 WHERE rp.role_id = ?',
                [(int)$user['role_id']]
            );
            self::$cache[$userId] = array_fill_keys(array_column($keys, 'key'), true);
        }
        return isset(self::$cache[$userId][$permission]);
    }

    /** @return array<int,string> */
    public static function permissionsFor(int $roleId): array
    {
        return array_column(
            Database::all('SELECT `p`.`key` FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', [$roleId]),
            'key'
        );
    }
}

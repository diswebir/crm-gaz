<?php

declare(strict_types=1);

namespace App\Policies;

use App\Core\Exceptions\AuthorizationException;

/**
 * Centralized RBAC and row-level isolation helper.
 */
final class AuthorizationService
{
    /** @param array<string, mixed> $user */
    public function can(array $user, string $permission): bool
    {
        $perms = (array) ($user['permissions'] ?? []);
        return in_array($permission, $perms, true);
    }

    /**
     * @param array<string, mixed> $user
     * @param string[] $permissions
     */
    public function canAny(array $user, array $permissions): bool
    {
        foreach ($permissions as $perm) {
            if ($this->can($user, $perm)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $user
     * @param string|string[] $slugs
     */
    public function hasRole(array $user, string|array $slugs): bool
    {
        $list = is_array($slugs) ? $slugs : [$slugs];
        return in_array((string) ($user['role_slug'] ?? ''), $list, true);
    }

    /** @param array<string, mixed> $user */
    public function isAdminOrManager(array $user): bool
    {
        return $this->hasRole($user, ['super_admin', 'sales_manager']);
    }

    /**
     * Returns null when actor can inspect all customers, or actor's user ID for strict row scoping.
     *
     * @param array<string, mixed> $user
     */
    public function customerScope(array $user): ?int
    {
        return $this->can($user, 'customers.view_all') ? null : (int) $user['id'];
    }

    /**
     * Returns null when actor can inspect all invoices, or actor's user ID for strict row scoping.
     *
     * @param array<string, mixed> $user
     */
    public function invoiceScope(array $user): ?int
    {
        return $this->can($user, 'invoices.view_all') ? null : (int) $user['id'];
    }

    /** @param array<string, mixed> $user */
    public function authorize(array $user, string $permission, string $message = 'شما مجوز انجام این عملیات را ندارید.'): void
    {
        if (!$this->can($user, $permission)) {
            throw new AuthorizationException($message);
        }
    }

    /**
     * @param array<string, mixed> $user
     * @param string[] $permissions
     */
    public function authorizeAny(array $user, array $permissions, string $message = 'شما مجوز انجام این عملیات را ندارید.'): void
    {
        if (!$this->canAny($user, $permissions)) {
            throw new AuthorizationException($message);
        }
    }
}

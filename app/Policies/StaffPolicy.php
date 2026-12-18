<?php

declare(strict_types=1);

namespace App\Policies;

final class StaffPolicy
{
    public function __construct(private readonly AuthorizationService $authz)
    {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $targetRole
     */
    public function canAssignRole(array $actor, array $targetRole): bool
    {
        if (!$this->authz->can($actor, 'staff.manage')) {
            return false;
        }
        if ($this->authz->hasRole($actor, 'super_admin')) {
            return true;
        }
        // Non-super-admins (e.g. sales_manager) can only assign strictly lower hierarchy roles
        return (int) $targetRole['hierarchy_level'] < (int) ($actor['hierarchy_level'] ?? 0);
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $targetUser
     */
    public function canManageTarget(array $actor, array $targetUser): bool
    {
        if (!$this->authz->can($actor, 'staff.manage')) {
            return false;
        }
        if ($this->authz->hasRole($actor, 'super_admin')) {
            return true;
        }
        return (int) ($targetUser['hierarchy_level'] ?? 0) < (int) ($actor['hierarchy_level'] ?? 0);
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $targetUser
     */
    public function canToggleActive(array $actor, array $targetUser): bool
    {
        if ((int) $actor['id'] === (int) $targetUser['id']) {
            return false;
        }
        return $this->canManageTarget($actor, $targetUser);
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $targetUser
     */
    public function canDelete(array $actor, array $targetUser): bool
    {
        if (!$this->authz->can($actor, 'staff.delete')) {
            return false;
        }
        if ((int) $actor['id'] === (int) $targetUser['id']) {
            return false;
        }
        return $this->authz->hasRole($actor, 'super_admin');
    }
}

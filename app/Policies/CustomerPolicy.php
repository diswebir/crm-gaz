<?php

declare(strict_types=1);

namespace App\Policies;

final class CustomerPolicy
{
    public function __construct(private readonly AuthorizationService $authz)
    {
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $customer
     */
    public function canView(array $user, array $customer): bool
    {
        if ($this->authz->can($user, 'customers.view_all')) {
            return true;
        }
        return $this->authz->can($user, 'customers.view_own')
            && (int) $customer['assigned_to'] === (int) $user['id'];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $customer
     */
    public function canEdit(array $user, array $customer): bool
    {
        if ($this->authz->can($user, 'customers.edit_all')) {
            return true;
        }
        return $this->authz->can($user, 'customers.edit_own')
            && (int) $customer['assigned_to'] === (int) $user['id'];
    }

    /** @param array<string, mixed> $user */
    public function canDelete(array $user): bool
    {
        return $this->authz->can($user, 'customers.delete');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $customer
     */
    public function canCreateInvoiceFor(array $user, array $customer): bool
    {
        if (!$this->authz->can($user, 'invoices.create')) {
            return false;
        }
        if ($this->authz->can($user, 'customers.view_all')) {
            return true;
        }
        return (int) $customer['assigned_to'] === (int) $user['id'];
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

final class InvoicePolicy
{
    public function __construct(private readonly AuthorizationService $authz)
    {
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $invoice
     * @param array<string, mixed>|null $customer Optional owning customer for post-transfer 360° profile access
     */
    public function canView(array $user, array $invoice, ?array $customer = null): bool
    {
        if ($this->authz->can($user, 'invoices.view_all')) {
            return true;
        }
        if (!$this->authz->can($user, 'invoices.view_own')) {
            return false;
        }
        if ((int) $invoice['salesperson_id'] === (int) $user['id']) {
            return true;
        }
        if ($customer !== null && (int) $customer['id'] === (int) $invoice['customer_id']) {
            return (int) $customer['assigned_to'] === (int) $user['id'];
        }
        return false;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $invoice
     */
    public function canEdit(array $user, array $invoice): bool
    {
        if ($this->authz->can($user, 'invoices.edit_all')) {
            return true;
        }
        return $this->authz->can($user, 'invoices.edit_own')
            && (int) $invoice['salesperson_id'] === (int) $user['id'];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $invoice
     */
    public function canCancel(array $user, array $invoice): bool
    {
        if ($this->authz->can($user, 'invoices.cancel_all')) {
            return true;
        }
        return $this->authz->can($user, 'invoices.cancel_own')
            && (int) $invoice['salesperson_id'] === (int) $user['id'];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $invoice
     * @param array<string, mixed>|null $customer
     */
    public function canPrint(array $user, array $invoice, ?array $customer = null): bool
    {
        return $this->canView($user, $invoice, $customer);
    }
}

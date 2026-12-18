<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Policies\AuthorizationService;
use App\Repositories\CustomerRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\ProductRepository;

/**
 * RBAC-scoped global search across customers, invoices, products, checks, and staff (FR-04).
 */
final class SearchService
{
    public function __construct(
        private readonly Database $db,
        private readonly CustomerRepository $customers,
        private readonly InvoiceRepository $invoices,
        private readonly ProductRepository $products,
        private readonly AuthorizationService $authz
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{
     *   query:string,
     *   customers:array<int, array<string, mixed>>,
     *   invoices:array<int, array<string, mixed>>,
     *   products:array<int, array<string, mixed>>,
     *   checks:array<int, array<string, mixed>>,
     *   staff:array<int, array<string, mixed>>
     * }
     */
    public function search(array $actor, string $query, int $limit = 8): array
    {
        $q = trim($query);
        if ($q === '') {
            return ['query' => '', 'customers' => [], 'invoices' => [], 'products' => [], 'checks' => [], 'staff' => []];
        }

        $customers = [];
        if ($this->authz->canAny($actor, ['customers.view_all', 'customers.view_own'])) {
            $customers = $this->customers->search($q, $this->authz->customerScope($actor), $limit);
        }

        $invoices = [];
        if ($this->authz->canAny($actor, ['invoices.view_all', 'invoices.view_own'])) {
            $invoices = $this->invoices->search($q, $this->authz->invoiceScope($actor), $limit);
        }

        $products = [];
        if ($this->authz->can($actor, 'products.view')) {
            $products = $this->products->searchActiveForPicker($q, $limit);
        }

        $checks = [];
        if ($this->authz->canAny($actor, ['invoices.view_all', 'invoices.view_own'])) {
            $scope = $this->authz->invoiceScope($actor);
            $qLatin = Digits::toLatin($q);
            $qText = Digits::normalizePersianText($q);
            $sql = 'SELECT ch.id, ch.invoice_id, ch.check_number, ch.sayadi_id, ch.bank_name, ch.amount, ch.status, i.invoice_number
                    FROM checks ch
                    INNER JOIN invoices i ON i.id = ch.invoice_id AND i.deleted_at IS NULL
                    WHERE ch.deleted_at IS NULL AND (ch.sayadi_id LIKE ? OR ch.check_number LIKE ? OR ch.drawer_name LIKE ?)';
            $params = ['%' . $qLatin . '%', '%' . $qLatin . '%', '%' . $qText . '%'];
            if ($scope !== null) {
                $sql .= ' AND i.salesperson_id = ?';
                $params[] = $scope;
            }
            $checks = $this->db->fetchAll($sql . ' ORDER BY ch.id DESC LIMIT ' . max(1, min(20, $limit)), $params);
        }

        $staff = [];
        if ($this->authz->can($actor, 'staff.view')) {
            $qText = Digits::normalizePersianText($q);
            $qLatin = Digits::toLatin($q);
            $staff = $this->db->fetchAll(
                'SELECT u.id, u.full_name, u.username, r.name_fa AS role_name_fa
                 FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE u.deleted_at IS NULL AND (u.full_name LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)
                 ORDER BY u.id DESC LIMIT ' . max(1, min(15, $limit)),
                ['%' . $qText . '%', '%' . $qLatin . '%', '%' . $qLatin . '%']
            );
        }

        return [
            'query' => $q,
            'customers' => $customers,
            'invoices' => $invoices,
            'products' => $products,
            'checks' => $checks,
            'staff' => $staff,
        ];
    }
}

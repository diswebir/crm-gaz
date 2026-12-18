<?php

declare(strict_types=1);

namespace App\Services;

use App\Policies\AuthorizationService;
use App\Repositories\CustomerRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\ProductRepository;

/**
 * RBAC-scoped quick search across customers, invoices, and products.
 */
final class SearchService
{
    public function __construct(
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
     *   products:array<int, array<string, mixed>>
     * }
     */
    public function search(array $actor, string $query, int $limit = 8): array
    {
        $q = trim($query);
        if ($q === '') {
            return ['query' => '', 'customers' => [], 'invoices' => [], 'products' => []];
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

        return [
            'query' => $q,
            'customers' => $customers,
            'invoices' => $invoices,
            'products' => $products,
        ];
    }
}

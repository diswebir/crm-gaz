<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Jalali;
use App\Core\Request;
use App\Core\Validator;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Repositories\CustomerNoteRepository;
use App\Repositories\CustomerRepository;

/**
 * Customer 360° profile aggregator and note interactions service (FR-03, ENH-08).
 */
final class CustomerProfileService
{
    public function __construct(
        private readonly Database $db,
        private readonly CustomerRepository $customers,
        private readonly CustomerNoteRepository $notes,
        private readonly AuthorizationService $authz,
        private readonly CustomerPolicy $policy,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Load the complete 360° profile for a customer within the actor's RBAC scope.
     *
     * @param array<string, mixed> $actor
     * @return array{
     *   customer:array<string, mixed>,
     *   stats:array{total_spend:int, order_count:int, avg_order_value:int, unpaid_balance:int, last_purchase_at:?string, membership_duration:string},
     *   invoices:array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int},
     *   notes:array<int, array<string, mixed>>
     * }
     */
    public function getProfile(array $actor, int $customerId, int $invoicePage = 1, int $invoicesPerPage = 15): array
    {
        $customer = $this->customers->findById($customerId, $this->authz->customerScope($actor));
        if ($customer === null) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }

        $agg = $this->db->fetchOne(
            "SELECT
                COALESCE(SUM(CASE WHEN doc_type = 'invoice' AND status = 'finalized' THEN grand_total ELSE 0 END), 0) AS total_spend,
                COALESCE(SUM(CASE WHEN doc_type = 'invoice' AND status = 'finalized' THEN 1 ELSE 0 END), 0) AS order_count,
                COALESCE(SUM(CASE
                    WHEN doc_type = 'invoice' AND status = 'finalized' AND payment_status != 'paid'
                    THEN (CASE WHEN grand_total > paid_amount THEN grand_total - paid_amount ELSE 0 END)
                    ELSE 0
                END), 0) AS unpaid_balance,
                MAX(CASE WHEN doc_type = 'invoice' AND status = 'finalized' THEN issued_at ELSE NULL END) AS last_purchase_at
             FROM invoices
             WHERE customer_id = ? AND deleted_at IS NULL",
            [$customerId]
        ) ?? [];

        $totalSpend = (int) ($agg['total_spend'] ?? 0);
        $orderCount = (int) ($agg['order_count'] ?? 0);
        $unpaidBalance = (int) ($agg['unpaid_balance'] ?? 0);
        $avgOrder = $orderCount > 0 ? (int) round($totalSpend / $orderCount) : 0;

        $stats = [
            'total_spend' => $totalSpend,
            'order_count' => $orderCount,
            'avg_order_value' => $avgOrder,
            'unpaid_balance' => $unpaidBalance,
            'last_purchase_at' => $agg['last_purchase_at'] ?? null,
            'membership_duration' => Jalali::membershipDuration((string) $customer['created_at']),
        ];

        $invoicePage = max(1, $invoicePage);
        $invoicesPerPage = max(1, min(50, $invoicesPerPage));
        $invTotal = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND deleted_at IS NULL',
            [$customerId]
        );
        $offset = ($invoicePage - 1) * $invoicesPerPage;
        $invoiceRows = $this->db->fetchAll(
            "SELECT id, invoice_number, doc_type, status, payment_status, paid_amount, grand_total, currency_code, channel, salesperson_id, salesperson_name_snapshot, issued_at
             FROM invoices
             WHERE customer_id = ? AND deleted_at IS NULL
             ORDER BY issued_at DESC, id DESC
             LIMIT {$invoicesPerPage} OFFSET {$offset}",
            [$customerId]
        );

        return [
            'customer' => $customer,
            'stats' => $stats,
            'invoices' => [
                'items' => $invoiceRows,
                'total' => $invTotal,
                'page' => $invoicePage,
                'per_page' => $invoicesPerPage,
                'last_page' => max(1, (int) ceil($invTotal / $invoicesPerPage)),
            ],
            'notes' => $this->notes->listByCustomer($customerId, 50, 0),
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function addNote(array $actor, int $customerId, string $body, ?Request $request = null): array
    {
        $customer = $this->customers->findById($customerId, $this->authz->customerScope($actor));
        if ($customer === null) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }
        if (!$this->policy->canView($actor, $customer)) {
            throw new AuthorizationException('شما مجوز ثبت یادداشت برای این مشتری را ندارید.');
        }

        $cleanBody = trim($body);
        Validator::assert(
            ['body' => $cleanBody],
            ['body' => 'required|min:1|max:5000'],
            ['body' => 'متن یادداشت']
        );

        $noteId = $this->notes->create([
            'customer_id' => $customerId,
            'author_user_id' => (int) $actor['id'],
            'author_name_snapshot' => (string) $actor['full_name'],
            'body' => $cleanBody,
        ]);

        $this->audit->log($actor, 'customer_note.created', 'customer_note', $noteId, null, [
            'customer_id' => $customerId,
            'length' => mb_strlen($cleanBody),
        ], $request);

        return $this->notes->findById($noteId) ?? [];
    }

    /** @param array<string, mixed> $actor */
    public function deleteNote(array $actor, int $customerId, int $noteId, ?Request $request = null): void
    {
        $customer = $this->customers->findById($customerId, $this->authz->customerScope($actor));
        if ($customer === null) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }

        $note = $this->notes->findById($noteId, false);
        if ($note === null || (int) $note['customer_id'] !== $customerId) {
            throw new NotFoundException('یادداشت مورد نظر یافت نشد.');
        }

        $isAuthor = $note['author_user_id'] !== null && (int) $note['author_user_id'] === (int) $actor['id'];
        if (!$isAuthor && !$this->authz->isAdminOrManager($actor)) {
            throw new AuthorizationException('تنها نویسنده یادداشت یا مدیر می‌تواند آن را حذف کند.');
        }

        $this->notes->softDelete($noteId);
        $this->audit->log($actor, 'customer_note.deleted', 'customer_note', $noteId, [
            'customer_id' => $customerId,
            'author_name_snapshot' => $note['author_name_snapshot'],
        ], ['soft_deleted' => true], $request);
    }
}

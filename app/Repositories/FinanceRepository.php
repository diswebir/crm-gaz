<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class FinanceRepository
{
    public const INSTALLMENT_STATUSES = [
        'pending' => 'در انتظار سررسید',
        'paid' => 'پرداخت‌شده',
        'overdue' => 'معوق',
        'cancelled' => 'لغوشده',
    ];

    public const CHECK_STATUSES = [
        'pending' => 'در جریان / نزد صندوق',
        'cleared' => 'پاس‌شده (وصول)',
        'bounced' => 'برگشتی',
        'returned' => 'عودت داده‌شده',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findPlanForInvoice(int $invoiceId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM installment_plans WHERE invoice_id = ? LIMIT 1', [$invoiceId]);
    }

    /** @return array<int, array<string, mixed>> */
    public function listInstallmentsForInvoice(int $invoiceId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM installments WHERE invoice_id = ? AND deleted_at IS NULL ORDER BY sequence_no ASC, id ASC',
            [$invoiceId]
        );
    }

    /** @return array<string, mixed>|null */
    public function findInstallment(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT ins.*, i.salesperson_id, i.invoice_number, i.grand_total, i.paid_amount
             FROM installments ins
             INNER JOIN invoices i ON i.id = ins.invoice_id AND i.deleted_at IS NULL
             WHERE ins.id = ? AND ins.deleted_at IS NULL LIMIT 1',
            [$id]
        );
    }

    /**
     * @param array<int, array{sequence_no:int, amount:int, due_date:string}> $rows
     */
    public function createPlanWithInstallments(int $invoiceId, int $downPayment, ?string $notes, ?int $createdBy, array $rows): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO installment_plans (invoice_id, down_payment, installment_count, notes, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$invoiceId, $downPayment, count($rows), $notes ?: null, $createdBy, $now, $now]
        );
        $planId = $this->db->lastInsertId();
        foreach ($rows as $r) {
            $this->db->execute(
                "INSERT INTO installments (plan_id, invoice_id, sequence_no, amount, due_date, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)",
                [$planId, $invoiceId, $r['sequence_no'], $r['amount'], $r['due_date'], $now, $now]
            );
        }
        return $planId;
    }

    public function markInstallmentPaid(int $id, ?string $notes = null): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "UPDATE installments SET status = 'paid', paid_at = ?, notes = COALESCE(?, notes), updated_at = ? WHERE id = ? AND deleted_at IS NULL",
            [$now, $notes ?: null, $now, $id]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listChecksForInvoice(int $invoiceId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM checks WHERE invoice_id = ? AND deleted_at IS NULL ORDER BY due_date ASC, id ASC',
            [$invoiceId]
        );
    }

    /** @return array<string, mixed>|null */
    public function findCheck(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT ch.*, i.salesperson_id, i.invoice_number, i.grand_total
             FROM checks ch
             INNER JOIN invoices i ON i.id = ch.invoice_id AND i.deleted_at IS NULL
             WHERE ch.id = ? AND ch.deleted_at IS NULL LIMIT 1',
            [$id]
        );
    }

    /** @param array<string, mixed> $data */
    public function createCheck(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO checks (invoice_id, customer_id, check_number, sayadi_id, bank_name, branch_name, drawer_name, amount, due_date, status, image_filename, notes, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?)",
            [
                (int) $data['invoice_id'],
                (int) $data['customer_id'],
                $data['check_number'],
                $data['sayadi_id'],
                $data['bank_name'],
                $data['branch_name'] ?: null,
                $data['drawer_name'],
                (int) $data['amount'],
                $data['due_date'],
                $data['image_filename'] ?: null,
                $data['notes'] ?: null,
                $data['created_by'] ?? null,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function updateCheckStatus(int $id, string $status): void
    {
        $this->db->execute(
            'UPDATE checks SET status = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$status, gmdate('Y-m-d H:i:s'), $id]
        );
    }

    public function softDeleteCheck(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE checks SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL', [$now, $now, $id]);
    }

    /**
     * @return array{installments:array<int, array<string, mixed>>, checks:array<int, array<string, mixed>>, summary:array<string, int>}
     */
    public function listReceivables(?int $salespersonScope, string $filter = 'upcoming'): array
    {
        $today = gmdate('Y-m-d');
        $iWhere = ['ins.deleted_at IS NULL', 'i.deleted_at IS NULL', "i.status != 'cancelled'"];
        $iParams = [];
        $cWhere = ['ch.deleted_at IS NULL', 'i.deleted_at IS NULL', "i.status != 'cancelled'"];
        $cParams = [];

        if ($salespersonScope !== null) {
            $iWhere[] = 'i.salesperson_id = ?';
            $iParams[] = $salespersonScope;
            $cWhere[] = 'i.salesperson_id = ?';
            $cParams[] = $salespersonScope;
        }

        if ($filter === 'overdue') {
            $iWhere[] = "ins.status = 'pending' AND ins.due_date < ?";
            $iParams[] = $today;
            $cWhere[] = "(ch.status = 'bounced' OR (ch.status = 'pending' AND ch.due_date < ?))";
            $cParams[] = $today;
        } elseif ($filter === 'upcoming') {
            $iWhere[] = "ins.status = 'pending'";
            $cWhere[] = "ch.status = 'pending'";
        }

        $installments = $this->db->fetchAll(
            'SELECT ins.*, i.invoice_number, i.customer_name_snapshot
             FROM installments ins
             INNER JOIN invoices i ON i.id = ins.invoice_id
             WHERE ' . implode(' AND ', $iWhere) . '
             ORDER BY ins.due_date ASC LIMIT 200',
            $iParams
        );
        $checks = $this->db->fetchAll(
            'SELECT ch.*, i.invoice_number, i.customer_name_snapshot
             FROM checks ch
             INNER JOIN invoices i ON i.id = ch.invoice_id
             WHERE ' . implode(' AND ', $cWhere) . '
             ORDER BY ch.due_date ASC LIMIT 200',
            $cParams
        );

        $scopeSql = $salespersonScope !== null ? ' AND i.salesperson_id = ?' : '';
        $scopeArgs = $salespersonScope !== null ? [$salespersonScope] : [];
        $pendingInst = (int) $this->db->fetchColumn(
            "SELECT COALESCE(SUM(ins.amount), 0) FROM installments ins INNER JOIN invoices i ON i.id = ins.invoice_id AND i.deleted_at IS NULL AND i.status != 'cancelled' WHERE ins.deleted_at IS NULL AND ins.status = 'pending'{$scopeSql}",
            $scopeArgs
        );
        $pendingChecks = (int) $this->db->fetchColumn(
            "SELECT COALESCE(SUM(ch.amount), 0) FROM checks ch INNER JOIN invoices i ON i.id = ch.invoice_id AND i.deleted_at IS NULL AND i.status != 'cancelled' WHERE ch.deleted_at IS NULL AND ch.status = 'pending'{$scopeSql}",
            $scopeArgs
        );
        $bouncedChecks = (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM checks ch INNER JOIN invoices i ON i.id = ch.invoice_id AND i.deleted_at IS NULL WHERE ch.deleted_at IS NULL AND ch.status = 'bounced'{$scopeSql}",
            $scopeArgs
        );

        return [
            'installments' => $installments,
            'checks' => $checks,
            'summary' => [
                'pending_installments' => $pendingInst,
                'pending_checks' => $pendingChecks,
                'bounced_checks_count' => $bouncedChecks,
            ],
        ];
    }
}

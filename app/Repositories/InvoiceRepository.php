<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Jalali;

final class InvoiceRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, ?int $salespersonScope, bool $includeDeleted = false): ?array
    {
        $sql = 'SELECT i.* FROM invoices i WHERE i.id = ?';
        $params = [$id];
        if (!$includeDeleted) {
            $sql .= ' AND i.deleted_at IS NULL';
        }
        if ($salespersonScope !== null) {
            $sql .= ' AND i.salesperson_id = ?';
            $params[] = $salespersonScope;
        }
        return $this->db->fetchOne($sql . ' LIMIT 1', $params);
    }

    /** @return array<string, mixed>|null */
    public function findByIdLocked(int $id): ?array
    {
        $lock = $this->db->forUpdateClause();
        return $this->db->fetchOne("SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL{$lock}", [$id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function findItems(int $invoiceId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC, id ASC',
            [$invoiceId]
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function paginate(array $filters, ?int $salespersonScope, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = ['i.deleted_at IS NULL'];
        $params = [];

        if ($salespersonScope !== null) {
            $where[] = 'i.salesperson_id = ?';
            $params[] = $salespersonScope;
        } elseif (!empty($filters['salesperson_id']) && ctype_digit((string) $filters['salesperson_id'])) {
            $where[] = 'i.salesperson_id = ?';
            $params[] = (int) $filters['salesperson_id'];
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $qText = Digits::normalizePersianText($q);
            $qLatin = Digits::toLatin($q);
            $likeText = '%' . $qText . '%';
            $likeLatin = '%' . $qLatin . '%';
            $where[] = '(i.invoice_number LIKE ? OR i.customer_name_snapshot LIKE ? OR i.customer_phone_snapshot LIKE ? OR i.tracking_code LIKE ?)';
            array_push($params, $likeLatin, $likeText, $likeLatin, $likeLatin);
        }

        $docType = trim((string) ($filters['doc_type'] ?? ''));
        if (in_array($docType, ['invoice', 'proforma'], true)) {
            $where[] = 'i.doc_type = ?';
            $params[] = $docType;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['draft', 'finalized', 'cancelled'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }

        $payStatus = trim((string) ($filters['payment_status'] ?? ''));
        if (in_array($payStatus, ['unpaid', 'partial', 'paid'], true)) {
            $where[] = 'i.payment_status = ?';
            $params[] = $payStatus;
        }

        $channel = trim((string) ($filters['channel'] ?? ''));
        if (in_array($channel, ['in_person', 'online', 'b2b'], true)) {
            $where[] = 'i.channel = ?';
            $params[] = $channel;
        }

        $fromJalali = trim((string) ($filters['from'] ?? ''));
        if ($fromJalali !== '') {
            $fromGreg = Jalali::fromJalali($fromJalali);
            if ($fromGreg !== null) {
                $bounds = Jalali::dayBoundsUtc($fromGreg . ' 12:00:00');
                $where[] = 'i.issued_at >= ?';
                $params[] = $bounds['start'];
            }
        }

        $toJalali = trim((string) ($filters['to'] ?? ''));
        if ($toJalali !== '') {
            $toGreg = Jalali::fromJalali($toJalali);
            if ($toGreg !== null) {
                $bounds = Jalali::dayBoundsUtc($toGreg . ' 12:00:00');
                $where[] = 'i.issued_at < ?';
                $params[] = $bounds['end'];
            }
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM invoices i WHERE {$whereSql}", $params);
        $offset = ($page - 1) * $perPage;

        $items = $this->db->fetchAll(
            "SELECT i.* FROM invoices i WHERE {$whereSql} ORDER BY i.issued_at DESC, i.id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function search(string $q, ?int $salespersonScope, int $limit = 8): array
    {
        $limit = max(1, min(30, $limit));
        $where = ['i.deleted_at IS NULL'];
        $params = [];

        if ($salespersonScope !== null) {
            $where[] = 'i.salesperson_id = ?';
            $params[] = $salespersonScope;
        }

        $trimmed = trim($q);
        if ($trimmed !== '') {
            $qText = Digits::normalizePersianText($trimmed);
            $qLatin = Digits::toLatin($trimmed);
            $where[] = '(i.invoice_number LIKE ? OR i.customer_name_snapshot LIKE ? OR i.tracking_code LIKE ?)';
            array_push($params, '%' . $qLatin . '%', '%' . $qText . '%', '%' . $qLatin . '%');
        }

        $whereSql = implode(' AND ', $where);
        return $this->db->fetchAll(
            "SELECT i.id, i.invoice_number, i.doc_type, i.status, i.customer_name_snapshot, i.grand_total, i.currency_code, i.issued_at
             FROM invoices i
             WHERE {$whereSql}
             ORDER BY i.id DESC
             LIMIT {$limit}",
            $params
        );
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO invoices (
                invoice_number, doc_type, status, payment_status, paid_amount,
                customer_id, customer_name_snapshot, customer_type_snapshot, customer_phone_snapshot,
                salesperson_id, salesperson_name_snapshot, created_by,
                channel, currency_code, subtotal, discount_amount, tax_percent, tax_amount,
                shipping_method_id, shipping_method_name_snapshot, shipping_fee, tracking_code, delivery_status,
                grand_total, notes, issued_at, finalized_at, created_at, updated_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['invoice_number'],
                $data['doc_type'],
                $data['status'],
                $data['payment_status'] ?? 'unpaid',
                (int) ($data['paid_amount'] ?? 0),
                (int) $data['customer_id'],
                $data['customer_name_snapshot'],
                $data['customer_type_snapshot'],
                $data['customer_phone_snapshot'],
                (int) $data['salesperson_id'],
                $data['salesperson_name_snapshot'],
                $data['created_by'] ?? null,
                $data['channel'],
                $data['currency_code'],
                (int) $data['subtotal'],
                (int) ($data['discount_amount'] ?? 0),
                number_format((float) ($data['tax_percent'] ?? 0), 2, '.', ''),
                (int) ($data['tax_amount'] ?? 0),
                $data['shipping_method_id'] ?? null,
                $data['shipping_method_name_snapshot'] ?? null,
                (int) ($data['shipping_fee'] ?? 0),
                $data['tracking_code'] ?? null,
                $data['delivery_status'] ?? 'pending',
                (int) $data['grand_total'],
                $data['notes'] ?? null,
                $data['issued_at'] ?? $now,
                $data['finalized_at'] ?? null,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $allowed = [
            'invoice_number', 'doc_type', 'status', 'payment_status', 'paid_amount',
            'channel', 'subtotal', 'discount_amount', 'tax_percent', 'tax_amount',
            'shipping_method_id', 'shipping_method_name_snapshot', 'shipping_fee',
            'tracking_code', 'delivery_status', 'grand_total', 'notes',
            'issued_at', 'finalized_at', 'cancelled_at', 'cancel_reason',
        ];
        $fields = [];
        $params = [];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "{$col} = ?";
                $params[] = $col === 'tax_percent' ? number_format((float) $data[$col], 2, '.', '') : $data[$col];
            }
        }
        if ($fields === []) {
            return;
        }
        $fields[] = 'updated_at = ?';
        $params[] = gmdate('Y-m-d H:i:s');
        $params[] = $id;

        $this->db->execute('UPDATE invoices SET ' . implode(', ', $fields) . ' WHERE id = ? AND deleted_at IS NULL', $params);
    }

    /** @param array<int, array<string, mixed>> $items */
    public function replaceItems(int $invoiceId, array $items): void
    {
        $this->db->execute('DELETE FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
        $order = 0;
        foreach ($items as $item) {
            $this->db->execute(
                'INSERT INTO invoice_items (invoice_id, product_id, product_sku_snapshot, product_name_snapshot, product_unit_snapshot, quantity, unit_price, discount_amount, line_total, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $invoiceId,
                    $item['product_id'],
                    $item['product_sku_snapshot'],
                    $item['product_name_snapshot'],
                    $item['product_unit_snapshot'],
                    (int) $item['quantity'],
                    (int) $item['unit_price'],
                    (int) ($item['discount_amount'] ?? 0),
                    (int) $item['line_total'],
                    $order++,
                ]
            );
        }
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE invoices SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Jalali;

/**
 * Customer repository enforcing mandatory SQL row-level scoping for sales_rep isolation.
 */
final class CustomerRepository
{
    private const BASE_SELECT = 'SELECT c.*, u.full_name AS assignee_name, sm.name AS shipping_method_name,
        lt.name_fa AS loyalty_tier_name, lt.color_hex AS loyalty_tier_color, lt.discount_percent AS loyalty_tier_discount
        FROM customers c
        LEFT JOIN users u ON u.id = c.assigned_to
        LEFT JOIN shipping_methods sm ON sm.id = c.default_shipping_method_id
        LEFT JOIN loyalty_tiers lt ON lt.id = c.loyalty_tier_id';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, ?int $assignedToScope): ?array
    {
        $sql = self::BASE_SELECT . ' WHERE c.id = ? AND c.deleted_at IS NULL';
        $params = [$id];
        if ($assignedToScope !== null) {
            $sql .= ' AND c.assigned_to = ?';
            $params[] = $assignedToScope;
        }
        return $this->db->fetchOne($sql . ' LIMIT 1', $params);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function paginate(array $filters, ?int $assignedToScope, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        [$whereSql, $params] = $this->buildFilterWhere($filters, $assignedToScope);

        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM customers c WHERE {$whereSql}", $params);
        $offset = ($page - 1) * $perPage;

        $items = $this->db->fetchAll(
            self::BASE_SELECT . " WHERE {$whereSql} ORDER BY c.id DESC LIMIT {$perPage} OFFSET {$offset}",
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

    /**
     * Fetch filtered (or explicitly selected) customers for export with mandatory RBAC scoping.
     *
     * @param array<string, mixed> $filters
     * @param int[] $selectedIds
     * @return array<int, array<string, mixed>>
     */
    public function listForExport(array $filters, ?int $assignedToScope, array $selectedIds = [], int $limit = 5000): array
    {
        [$whereSql, $params] = $this->buildFilterWhere($filters, $assignedToScope);
        $ids = array_values(array_unique(array_filter(array_map('intval', $selectedIds), static fn(int $i): bool => $i > 0)));
        if ($ids !== []) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $whereSql .= " AND c.id IN ({$ph})";
            array_push($params, ...$ids);
        }
        $limit = max(1, min(10000, $limit));
        return $this->db->fetchAll(
            self::BASE_SELECT . " WHERE {$whereSql} ORDER BY c.id DESC LIMIT {$limit}",
            $params
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string, 1:array<int, mixed>}
     */
    private function buildFilterWhere(array $filters, ?int $assignedToScope): array
    {
        $where = ['c.deleted_at IS NULL'];
        $params = [];

        if ($assignedToScope !== null) {
            $where[] = 'c.assigned_to = ?';
            $params[] = $assignedToScope;
        } elseif (!empty($filters['assigned_to'])) {
            $where[] = 'c.assigned_to = ?';
            $params[] = (int) $filters['assigned_to'];
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $qText = Digits::normalizePersianText($q);
            $qDigits = Digits::onlyDigits($q);
            $likeText = '%' . $qText . '%';
            if ($qDigits !== '') {
                $likeDigits = '%' . $qDigits . '%';
                $where[] = '(c.full_name LIKE ? OR c.company_name LIKE ? OR c.phone LIKE ? OR c.phone_normalized LIKE ? OR c.national_id LIKE ?)';
                array_push($params, $likeText, $likeText, $likeDigits, $likeDigits, $likeDigits);
            } else {
                $where[] = '(c.full_name LIKE ? OR c.company_name LIKE ? OR c.email LIKE ? OR c.city LIKE ?)';
                array_push($params, $likeText, $likeText, $likeText, $likeText);
            }
        }

        $channel = trim((string) ($filters['channel'] ?? ''));
        if (in_array($channel, ['in_person', 'online', 'b2b'], true)) {
            $where[] = 'c.channel = ?';
            $params[] = $channel;
        }

        $type = trim((string) ($filters['customer_type'] ?? ''));
        if (in_array($type, ['individual', 'organization'], true)) {
            $where[] = 'c.customer_type = ?';
            $params[] = $type;
        }

        $city = trim((string) ($filters['city'] ?? ''));
        if ($city !== '') {
            $where[] = 'c.city LIKE ?';
            $params[] = '%' . Digits::normalizePersianText($city) . '%';
        }

        if (!empty($filters['tag_id']) && ctype_digit((string) $filters['tag_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM customer_tag_links ctl WHERE ctl.customer_id = c.id AND ctl.tag_id = ?)';
            $params[] = (int) $filters['tag_id'];
        }

        if (!empty($filters['loyalty_tier_id'])) {
            if ((string) $filters['loyalty_tier_id'] === 'none') {
                $where[] = 'c.loyalty_tier_id IS NULL';
            } elseif (ctype_digit((string) $filters['loyalty_tier_id'])) {
                $where[] = 'c.loyalty_tier_id = ?';
                $params[] = (int) $filters['loyalty_tier_id'];
            }
        }

        $fromJalali = trim((string) ($filters['from'] ?? ''));
        if ($fromJalali !== '') {
            $fromGreg = Jalali::fromJalali(Digits::toLatin($fromJalali));
            if ($fromGreg !== null) {
                $bounds = Jalali::dayBoundsUtc($fromGreg . ' 12:00:00');
                $where[] = 'c.created_at >= ?';
                $params[] = $bounds['start'];
            }
        }

        $toJalali = trim((string) ($filters['to'] ?? ''));
        if ($toJalali !== '') {
            $toGreg = Jalali::fromJalali(Digits::toLatin($toJalali));
            if ($toGreg !== null) {
                $bounds = Jalali::dayBoundsUtc($toGreg . ' 12:00:00');
                $where[] = 'c.created_at < ?';
                $params[] = $bounds['end'];
            }
        }

        if (!empty($filters['inactive_days']) && ctype_digit((string) $filters['inactive_days'])) {
            $days = max(1, min(3650, (int) $filters['inactive_days']));
            $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
            $where[] = "NOT EXISTS (SELECT 1 FROM invoices inv WHERE inv.customer_id = c.id AND inv.deleted_at IS NULL AND inv.doc_type = 'invoice' AND inv.status = 'finalized' AND inv.issued_at >= ?)";
            $params[] = $cutoff;
        }

        return [implode(' AND ', $where), $params];
    }

    /** @return array<int, array<string, mixed>> */
    public function search(string $q, ?int $assignedToScope, int $limit = 15): array
    {
        $limit = max(1, min(50, $limit));
        $where = ['c.deleted_at IS NULL'];
        $params = [];

        if ($assignedToScope !== null) {
            $where[] = 'c.assigned_to = ?';
            $params[] = $assignedToScope;
        }

        $trimmed = trim($q);
        if ($trimmed !== '') {
            $qText = Digits::normalizePersianText($trimmed);
            $qDigits = Digits::onlyDigits($trimmed);
            $likeText = '%' . $qText . '%';
            if ($qDigits !== '') {
                $likeDigits = '%' . $qDigits . '%';
                $where[] = '(c.full_name LIKE ? OR c.company_name LIKE ? OR c.phone_normalized LIKE ? OR c.national_id LIKE ?)';
                array_push($params, $likeText, $likeText, $likeDigits, $likeDigits);
            } else {
                $where[] = '(c.full_name LIKE ? OR c.company_name LIKE ?)';
                array_push($params, $likeText, $likeText);
            }
        }

        $whereSql = implode(' AND ', $where);
        return $this->db->fetchAll(
            "SELECT c.id, c.customer_type, c.full_name, c.company_name, c.channel, c.phone, c.default_shipping_method_id, c.assigned_to
             FROM customers c
             WHERE {$whereSql}
             ORDER BY c.id DESC
             LIMIT {$limit}",
            $params
        );
    }

    /**
     * Global (unscoped) duplicate lookup across all non-deleted customers.
     * Callers MUST redact identifying details when actor lacks customers.view_all (ENH-03).
     *
     * @return array<string, mixed>|null
     */
    public function findDuplicateByPhoneOrNationalId(?string $phoneNormalized, ?string $nationalId, ?int $excludeId = null): ?array
    {
        $clauses = [];
        $params = [];

        $p = trim((string) ($phoneNormalized ?? ''));
        if ($p !== '') {
            $clauses[] = 'c.phone_normalized = ?';
            $params[] = $p;
        }
        $n = trim((string) ($nationalId ?? ''));
        if ($n !== '') {
            $clauses[] = 'c.national_id = ?';
            $params[] = $n;
        }

        if ($clauses === []) {
            return null;
        }

        $sql = 'SELECT c.id, c.full_name, c.assigned_to, c.phone_normalized, c.national_id, u.full_name AS assignee_name
                FROM customers c
                LEFT JOIN users u ON u.id = c.assigned_to
                WHERE c.deleted_at IS NULL AND (' . implode(' OR ', $clauses) . ')';
        if ($excludeId !== null && $excludeId > 0) {
            $sql .= ' AND c.id != ?';
            $params[] = $excludeId;
        }

        return $this->db->fetchOne($sql . ' LIMIT 1', $params);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO customers (customer_type, full_name, company_name, channel, phone, phone_normalized, secondary_phone, national_id, email, birth_date, province, city, address, postal_code, default_shipping_method_id, assigned_to, created_by, notes_summary, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['customer_type'],
                $data['full_name'],
                $data['company_name'] ?? null,
                $data['channel'],
                $data['phone'],
                $data['phone_normalized'],
                $data['secondary_phone'] ?? null,
                $data['national_id'] ?? null,
                $data['email'] ?? null,
                $data['birth_date'] ?? null,
                $data['province'] ?? null,
                $data['city'] ?? null,
                $data['address'] ?? null,
                $data['postal_code'] ?? null,
                $data['default_shipping_method_id'] ?? null,
                (int) $data['assigned_to'],
                $data['created_by'] ?? null,
                $data['notes_summary'] ?? null,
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
            'customer_type', 'full_name', 'company_name', 'channel', 'phone', 'phone_normalized',
            'secondary_phone', 'national_id', 'email', 'birth_date', 'province', 'city',
            'address', 'postal_code', 'default_shipping_method_id', 'assigned_to', 'notes_summary',
        ];
        $fields = [];
        $params = [];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "{$col} = ?";
                $params[] = $data[$col];
            }
        }
        if ($fields === []) {
            return;
        }
        $fields[] = 'updated_at = ?';
        $params[] = gmdate('Y-m-d H:i:s');
        $params[] = $id;

        $this->db->execute('UPDATE customers SET ' . implode(', ', $fields) . ' WHERE id = ? AND deleted_at IS NULL', $params);
    }

    public function softDelete(int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE customers SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $id]
        );
    }

    public function countByAssignee(int $userId): int
    {
        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM customers WHERE assigned_to = ? AND deleted_at IS NULL',
            [$userId]
        );
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Search;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Rbac;
use App\Core\Response;
use App\Core\Scope;
use App\Core\View;
use App\Support\PersianText;

final class SearchController
{
    /** GET /search/suggest?q=... → JSON results, strictly RBAC-scoped. */
    public function suggest(): void
    {
        Auth::requireLogin();
        $q = trim(PersianText::toEn((string)($_GET['q'] ?? '')));
        if (mb_strlen($q) < 2) {
            Response::json(['results' => []]);
        }
        $like = '%' . $q . '%';
        $results = [];

        // Customers (scoped)
        [$custScope, $custParams] = Scope::customer();
        foreach (Database::all(
            "SELECT id, full_name, phone, city FROM customers WHERE deleted_at IS NULL AND ({$custScope}) AND (full_name LIKE ? OR phone LIKE ?) ORDER BY id DESC LIMIT 4",
            array_merge($custParams, [$like, $like])
        ) as $row) {
            $results[] = ['type' => 'customer', 'label' => $row['full_name'], 'sub' => PersianText::toFa($row['phone']) . ($row['city'] ? ' · ' . $row['city'] : ''), 'url' => '/customers/' . $row['id']];
        }

        // Scope fragments for organizational customers and checks (same visibility rules as customers)
        [$orgScopeSql, $orgScopeParams] = Scope::customer('c');
        [$chkScopeSql, $chkScopeParams] = Scope::customer('c');

        // Products
        if (Rbac::can('products.view')) {
            foreach (Database::all(
                'SELECT id, name, sku, stock FROM products WHERE deleted_at IS NULL AND is_active = 1 AND (name LIKE ? OR sku LIKE ? OR barcode LIKE ?) ORDER BY id DESC LIMIT 4',
                [$like, $like, $like]
            ) as $row) {
                $results[] = ['type' => 'product', 'label' => $row['name'], 'sub' => 'SKU: ' . $row['sku'] . ' · موجودی: ' . PersianText::toFa((string)$row['stock']), 'url' => '/products/' . $row['id'] . '/edit'];
            }
        }

        // Invoices (scoped)
        [$invScope, $invParams] = Scope::invoice('i');
        foreach (Database::all(
            "SELECT i.id, i.number, i.grand_total, c.full_name AS customer_name
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE ({$invScope}) AND (i.number LIKE ? OR c.full_name LIKE ?) ORDER BY i.id DESC LIMIT 4",
            array_merge($invParams, [$like, $like])
        ) as $row) {
            $results[] = ['type' => 'invoice', 'label' => 'فاکتور ' . $row['number'], 'sub' => $row['customer_name'], 'url' => '/sales/invoices/' . $row['id']];
        }

        // Organizational customers (B2B) — match org identifiers too
        foreach (Database::all(
            "SELECT c.id, c.full_name, c.economic_code, c.national_id FROM customers c
             WHERE c.deleted_at IS NULL AND c.type = 'organization' AND ({$orgScopeSql})
               AND (full_name LIKE ? OR national_id LIKE ? OR economic_code LIKE ? OR registration_no LIKE ?)
             ORDER BY id DESC LIMIT 4",
            array_merge($orgScopeParams, [$like, $like, $like, $like])
        ) as $row) {
            $sub = 'کد اقتصادی: ' . ($row['economic_code'] ?: '—') . ' · شناسه ملی: ' . ($row['national_id'] ?: '—');
            $results[] = ['type' => 'organization', 'label' => $row['full_name'], 'sub' => $sub, 'url' => '/customers/' . $row['id']];
        }

        // Checks (Sayadi) — scoped through the owning customer
        try {
            foreach (Database::all(
                "SELECT ch.id, ch.sayadi_id, ch.serial, ch.bank, ch.amount, ch.due_date, c.full_name AS customer_name
                 FROM checks ch JOIN customers c ON c.id = ch.customer_id
                 WHERE ({$chkScopeSql}) AND (ch.sayadi_id LIKE ? OR ch.serial LIKE ? OR ch.issuer LIKE ?)
                 ORDER BY ch.due_date ASC LIMIT 4",
                array_merge($chkScopeParams, [$like, $like, $like])
            ) as $row) {
                $results[] = [
                    'type' => 'check',
                    'label' => 'چک صیادی ' . ($row['sayadi_id'] ?: $row['serial']),
                    'sub' => ($row['bank'] ?: 'بانک') . ' · سررسید ' . \App\Support\Jalali::format($row['due_date'], 'date') . ' · ' . \App\Support\Money::format((int)$row['amount']),
                    'url' => '/finance/checks?q=' . urlencode((string)($row['sayadi_id'] ?: $row['serial'])),
                ];
            }
        } catch (\Throwable) {
            // checks table not migrated yet (fresh install) — skip silently
        }

        // Staff (managers only)
        if (Rbac::can('staff.view')) {
            foreach (Database::all(
                "SELECT u.id, u.full_name, u.username, r.label_fa AS role_label
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.is_active = 1 AND (u.full_name LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)
                 ORDER BY u.id DESC LIMIT 4",
                [$like, $like, $like]
            ) as $row) {
                $results[] = ['type' => 'staff', 'label' => $row['full_name'], 'sub' => $row['role_label'] . ' · @' . $row['username'], 'url' => '/staff/' . $row['id'] . '/edit'];
            }
        }

        Response::json(['results' => array_slice($results, 0, 12)]);
    }

    /** Ctrl+K modal page (also usable without JS via form GET). */
    public function page(): void
    {
        Auth::requireLogin();
        View::render('search/page', []);
    }
}

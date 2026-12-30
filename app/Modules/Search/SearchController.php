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

        Response::json(['results' => array_slice($results, 0, 8)]);
    }

    /** Ctrl+K modal page (also usable without JS via form GET). */
    public function page(): void
    {
        Auth::requireLogin();
        View::render('search/page', []);
    }
}

<?php
// CLI render smoke test: render every view with realistic fixtures.
// Any notice/warning is converted to an exception so typos fail loudly.
declare(strict_types=1);

require dirname(__DIR__) . '/app/Core/autoload.php';

use App\Core\View;

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$customerRow = ['id' => 7, 'type' => 'organization', 'full_name' => 'شرکت گز سکه', 'national_id' => '00123456789', 'economic_code' => '411123456789', 'registration_no' => '123456', 'org_email' => 'info@gazsekeh.ir', 'credit_limit' => 500000000, 'contact_persons' => json_encode([['name' => 'علی رضایی', 'role' => 'مدیر خرید', 'phone' => '09123334455']], JSON_UNESCAPED_UNICODE), 'phone' => '09121234567', 'phone2' => null, 'city' => 'اصفهان', 'address' => 'خیابان نظر، پلاک ۱۲', 'channel' => 'b2b', 'birth_date' => null, 'assigned_to' => 2, 'shipping_pref' => 'تیپاکس', 'notes' => 'سفارش عمده ماهانه', 'created_at' => '2026-11-01 08:30:00'];
$productRow = ['id' => 3, 'sku' => 'GAZ-0003', 'barcode' => '6260000000001', 'name' => 'گز لقمه پسته‌ای ۳۰ گرمی', 'product_type' => 'loghmeh', 'nut_type' => 'pistachio', 'nut_percent' => 42, 'weight_g' => 500, 'packaging' => 'جعبه ۲۵ عددی', 'base_price' => 1850000, 'price_online' => 1750000, 'price_wholesale' => 1500000, 'stock' => 240, 'low_stock_threshold' => 10, 'batch_no' => 'B-1404-07', 'expiry_date' => '2027-06-21', 'image' => null, 'is_active' => 1, 'created_at' => '2026-11-01 08:30:00'];
$movementRow = ['id' => 11, 'product_id' => 3, 'qty' => 50, 'type' => 'purchase', 'reference_type' => null, 'reference_id' => null, 'note' => 'خرید بچ جدید', 'user_name' => 'مدیر', 'created_at' => '2026-11-02 09:00:00'];
$invoiceRow = ['id' => 5, 'number' => 'INV-1404-0007', 'customer_id' => 7, 'salesperson_id' => 2, 'channel' => 'b2b', 'subtotal' => 37000000, 'discount_type' => 'percent', 'discount_value' => 10.00, 'discount_amount' => 3700000, 'shipping_cost' => 350000, 'tax_rate' => 10.00, 'tax_amount' => 3360000, 'grand_total' => 37000000 - 3700000 + 350000 + 3360000, 'paid_amount' => 20000000, 'payment_status' => 'partial', 'shipping_method_id' => 4, 'tracking_code' => '5000498123456', 'delivery_status' => 'shipped', 'delivered_at' => null, 'note' => 'بسته‌بندی ویژه', 'status' => 'active', 'cancelled_at' => null, 'created_at' => '2026-11-20 10:15:00', 'updated_at' => '2026-11-20 10:15:00'];
$itemRow = ['id' => 21, 'invoice_id' => 5, 'product_id' => 3, 'name_snapshot' => $productRow['name'], 'price_tier' => 'wholesale', 'qty' => 20, 'unit_price' => 1500000, 'line_discount' => 0, 'line_total' => 30000000];
$latestRow = ['id' => 5, 'number' => 'INV-1404-0007', 'grand_total' => $invoiceRow['grand_total'], 'created_at' => $invoiceRow['created_at'], 'payment_status' => 'partial', 'customer_name' => $customerRow['full_name']];
$staffRow = ['id' => 2, 'full_name' => 'سارا محمدی', 'username' => 'sara', 'phone' => '09121112233', 'is_active' => 1, 'last_login_at' => '2026-11-25 07:00:00', 'role' => 'sales_rep', 'role_label' => 'فروشنده / ویزیتور', 'customer_count' => 34];
$auditRow = ['id' => 99, 'user_id' => 1, 'action' => 'invoice.create', 'entity_type' => 'invoice', 'entity_id' => '5', 'meta' => '{"number":"INV-1404-0007"}', 'ip' => '127.0.0.1', 'created_at' => '2026-11-25 09:00:00', 'user_name' => 'مدیر ارشد', 'username' => 'admin'];
$interactionRow = ['id' => 31, 'customer_id' => 7, 'user_id' => 2, 'type' => 'follow_up', 'body' => 'ارسال پیش‌فاکتور نمونه', 'due_at' => '2026-12-20 07:30:00', 'done_at' => null, 'created_at' => '2026-11-22 10:00:00', 'user_name' => 'سارا محمدی'];
$shippingRow = ['id' => 4, 'name' => 'تیپاکس', 'fee' => 350000, 'sort_order' => 4, 'is_active' => 1, 'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00'];

$typeLabels = ['loghmeh' => 'گز لقمه', 'ardi' => 'گز آردی', 'angabini' => 'گز انگبینی', 'sugar_free' => 'بدون قند', 'gift' => 'هدیه / بسته‌بندی'];
$nutLabels = ['pistachio' => 'پسته‌ای', 'almond' => 'بادامی', 'mixed' => 'مخلوط', 'none' => 'بدون مغز'];
$channelLabels = ['in_person' => 'فروشگاه حضوری', 'online' => 'فروش اینترنتی', 'b2b' => 'سازمانی / عمده'];
$paymentLabels = ['paid' => 'پرداخت‌شده', 'partial' => 'بخشی', 'unpaid' => 'پرداخت‌نشده'];
$deliveryLabels = ['pending' => 'آماده‌سازی', 'shipped' => 'ارسال شد', 'delivered' => 'تحویل شد', 'returned' => 'مرجوعی'];
$interactionLabels = ['call' => 'تماس', 'meeting' => 'ملاقات', 'note' => 'یادداشت', 'follow_up' => 'پیگیری'];
$auditActions = \App\Support\AuditActions::MAP;

$cases = [
    // view => [data, layout]
    'auth/login' => [['csrf' => 'test-token'], 'layouts/auth'],
    'auth/change-password' => [[], 'layouts/app'],
    'setup/welcome' => [['checks' => [['label' => 'PHP 8.1+', 'detail' => '8.4.0', 'ok' => true, 'blocker' => true], ['label' => 'pdo_mysql', 'detail' => 'فعال', 'ok' => true, 'blocker' => true]], 'hasBlockers' => false, 'step' => 1], 'layouts/setup'],
    'setup/admin' => [['step' => 2], 'layouts/setup'],
    'setup/branding' => [['step' => 3], 'layouts/setup'],
    'setup/currency' => [['currency' => 'TOMAN', 'step' => 4], 'layouts/setup'],
    'setup/theme' => [['step' => 5, 'themes' => ['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'], 'selected' => 'pistachio', 'mode' => 'light'], 'layouts/setup'],
    'reports/index' => [['isRep' => false, 'from' => '', 'to' => '', 'fromLabel' => '1404/09/15', 'toLabel' => '1404/10/15', 'totalSales' => 480000000, 'invoiceCount' => 37, 'avgBasket' => 12972973, 'unpaidTotal' => 85000000, 'trendLabels' => ['15', '16', '17', '18', '19', '20', '21'], 'trendValues' => [100, 200, 150, 300, 250, 400, 350], 'channels' => ['in_person' => 300000000, 'online' => 50000000, 'b2b' => 130000000], 'channelCounts' => ['in_person' => 20, 'online' => 8, 'b2b' => 9], 'channelLabels' => $channelLabels, 'topProducts' => [['name' => $productRow['name'], 'product_id' => 3, 'qty' => 41, 'revenue' => 61500000]], 'leaderboard' => [['full_name' => 'سارا محمدی', 'cnt' => 18, 'sales' => 260000000], ['full_name' => 'علی کاظمی', 'cnt' => 19, 'sales' => 220000000]]], 'layouts/app'],
    'dashboard/index' => [['isRep' => false, 'salesToday' => 12500000, 'salesMonth' => 480000000, 'invoiceCountMonth' => 37, 'receivable' => 85000000, 'customerNewMonth' => 12, 'customerTotal' => 340, 'lowStock' => 2, 'channelTotals' => ['in_person' => 300000000, 'online' => 50000000, 'b2b' => 130000000], 'chartLabels' => ['4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17'], 'chartValues' => [100, 200, 150, 300, 250, 400, 350, 280, 500, 430, 380, 520, 460, 700], 'latest' => [$latestRow], 'followUps' => [], 'stagnantCount' => 0], 'layouts/app'],
    'products/index' => [['products' => [$productRow], 'q' => '', 'type' => '', 'page' => 1, 'pages' => 1, 'total' => 1, 'typeLabels' => $typeLabels], 'layouts/app'],
    'products/form-create' => [['product' => null, 'typeLabels' => $typeLabels, 'nutLabels' => $nutLabels, 'movements' => null], 'layouts/app', 'products/form'],
    'products/form-edit' => [['product' => $productRow, 'typeLabels' => $typeLabels, 'nutLabels' => $nutLabels, 'movements' => [$movementRow]], 'layouts/app', 'products/form'],
    'customers/index' => [['customers' => [array_merge($customerRow, ['assigned_name' => 'سارا محمدی', 'agg_ltv' => 125000000, 'agg_orders' => 9, 'agg_last_purchase' => $invoiceRow['created_at'], 'tier' => ['id' => 2, 'name_fa' => 'نقره‌ای', 'color' => 'slate']])], 'cities' => ['اصفهان', 'تهران'], 'products' => [['id' => 1, 'name' => 'گز پسته‌ای']], 'tiers' => [['id' => 1, 'name_fa' => 'برنزی', 'min_spend' => 0, 'min_orders' => 0, 'discount_pct' => null, 'color' => 'amber', 'sort_order' => 1], ['id' => 2, 'name_fa' => 'نقره‌ای', 'min_spend' => 300000000, 'min_orders' => 3, 'discount_pct' => 2.0, 'color' => 'slate', 'sort_order' => 2]], 'q' => '', 'channel' => '', 'city' => '', 'type' => '', 'tier' => '', 'minSpend' => '', 'maxSpend' => '', 'minOrders' => '', 'birthMonth' => '', 'lastFrom' => '', 'lastTo' => '', 'productId' => '', 'dateFrom' => '', 'dateTo' => '', 'page' => 1, 'pages' => 1, 'total' => 1, 'channelLabels' => $channelLabels], 'layouts/app'],
    'customers/form-create' => [['customer' => null, 'channelLabels' => $channelLabels, 'assignable' => [['id' => 2, 'full_name' => 'سارا محمدی']]], 'layouts/app', 'customers/form'],
    'customers/form-edit' => [['customer' => $customerRow, 'channelLabels' => $channelLabels, 'assignable' => [['id' => 2, 'full_name' => 'سارا محمدی']]], 'layouts/app', 'customers/form'],
    'customers/show' => [['customer' => $customerRow, 'contactPersons' => [['name' => 'علی رضایی', 'role' => 'مدیر خرید', 'phone' => '09123334455']], 'creditOutstanding' => 320000000, 'loyalty' => ['current' => ['id' => 2, 'name_fa' => 'نقره‌ای', 'color' => 'slate', 'discount_pct' => 2.0], 'next' => ['id' => 3, 'name_fa' => 'طلایی', 'color' => 'saffron', 'discount_pct' => 4.0], 'pct' => 42, 'remain_amount' => 675000000, 'remain_orders' => 1], 'invoiceCount' => 9, 'ltv' => 125000000, 'lastPurchase' => $invoiceRow['created_at'], 'invoices' => [$invoiceRow], 'interactions' => [$interactionRow], 'assigned' => ['id' => 2, 'full_name' => 'سارا محمدی'], 'birthInfo' => ['jalali' => '۱۲ خرداد ۱۳۷۵', 'slash' => '1375/03/12', 'age' => 30], 'membership' => '۱ سال و ۲ ماه', 'channelLabels' => $channelLabels, 'interactionLabels' => $interactionLabels, 'finance' => ['installments' => [['id' => 1, 'seq' => 1, 'installment_count' => 6, 'amount' => 400000000, 'due_date' => '2027-01-06', 'status' => 'pending', 'paid_at' => null]], 'checks' => [['id' => 1, 'bank' => 'ملت', 'branch' => 'مرکزی', 'sayadi_id' => '1234567890123456', 'serial' => '35211234567', 'amount' => 500000000, 'issuer' => 'شرکت گز اصفهان', 'due_date' => '2026-12-25', 'status' => 'pending', 'image' => null]]]], 'layouts/app'],
    'invoices/index' => [['invoices' => [['id' => 5, 'number' => 'INV-1404-0007', 'customer_name' => $customerRow['full_name'], 'salesperson_name' => 'سارا محمدی', 'channel' => 'b2b', 'grand_total' => 37030000, 'payment_status' => 'partial', 'delivery_status' => 'shipped', 'status' => 'active', 'created_at' => $invoiceRow['created_at']]], 'q' => '', 'channel' => '', 'payment' => '', 'dateFrom' => '', 'dateTo' => '', 'page' => 1, 'pages' => 1, 'total' => 1, 'channelLabels' => $channelLabels, 'paymentLabels' => $paymentLabels, 'deliveryLabels' => $deliveryLabels], 'layouts/app'],
    'invoices/create' => [['customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone'], 'channel' => 'b2b']], 'products' => [$productRow], 'shipping' => [['id' => 4, 'name' => 'تیپاکس', 'fee' => 350000, 'sort_order' => 4, 'is_active' => 1]], 'preselected' => 7, 'taxDefault' => '10', 'channelLabels' => $channelLabels], 'layouts/app'],
    'invoices/show' => [['invoice' => $invoiceRow, 'items' => [$itemRow], 'customer' => $customerRow, 'salesperson' => ['id' => 2, 'full_name' => 'سارا محمدی'], 'shippingMethod' => ['name' => 'تیپاکس'], 'channelLabels' => $channelLabels, 'paymentLabels' => $paymentLabels, 'deliveryLabels' => $deliveryLabels], 'layouts/app'],
    'invoices/print-a4' => [['invoice' => $invoiceRow, 'items' => [$itemRow], 'customer' => $customerRow, 'salesperson' => ['id' => 2, 'full_name' => 'سارا محمدی'], 'channelLabels' => $channelLabels, 'layout' => 'a4'], 'layouts/print'],
    'invoices/print-thermal' => [['invoice' => $invoiceRow, 'items' => [$itemRow], 'customer' => $customerRow, 'salesperson' => ['id' => 2, 'full_name' => 'سارا محمدی'], 'channelLabels' => $channelLabels, 'layout' => 'thermal'], 'layouts/print'],
    'staff/index' => [['staff' => [$staffRow]], 'layouts/app'],
    'staff/form-create' => [['staff' => null, 'roles' => ['sales_rep' => 'فروشنده / ویزیتور', 'sales_manager' => 'مدیر فروش'], 'action' => 'store'], 'layouts/app', 'staff/form'],
    'staff/form-edit' => [['staff' => array_merge($staffRow, ['role' => 'sales_rep']), 'roles' => ['sales_rep' => 'فروشنده / ویزیتور', 'sales_manager' => 'مدیر فروش', 'super_admin' => 'مدیر ارشد'], 'action' => 'update'], 'layouts/app', 'staff/form'],
    'staff/reassign' => [['staff' => $staffRow, 'customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone']]], 'targets' => [['id' => 8, 'full_name' => 'علی کاظمی']]], 'layouts/app'],
    'staff/transfer' => [['sources' => [['id' => 2, 'full_name' => 'سارا محمدی']], 'customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone'], 'channel' => 'b2b']], 'targets' => [['id' => 8, 'full_name' => 'علی کاظمی']], 'sourceId' => 2], 'layouts/app'],
    'exports/customers-print' => [['customers' => [array_merge($customerRow, ['agg_ltv' => 125000000, 'agg_orders' => 9, 'agg_last_purchase' => $invoiceRow['created_at'], 'tier' => ['id' => 2, 'name_fa' => 'نقره‌ای', 'color' => 'slate']])], 'itemsSheet' => [ ['نام مشتری', 'شماره فاکتور', 'تاریخ (جلالی)', 'نام محصول', 'تعداد', 'مبلغ کل سطر', 'مبلغ فاکتور'], [$customerRow['full_name'], 'INV-1404-0001', '1404/09/15', 'گز پسته‌ای', '2', '500000', '500000'] ], 'channelLabels' => $channelLabels, 'generatedAt' => $invoiceRow['created_at']], 'layouts/print'],
    'products/import' => [['typeLabels' => ['loghmeh' => 'لقمه‌ای', 'ardi' => 'آردی'], 'nutLabels' => ['pistachio' => 'پسته', 'none' => 'بدون مغز'], 'preview' => ['stats' => ['new' => 2, 'update' => 1, 'error' => 1, 'total' => 4], 'rows' => [['row' => 2, 'status' => 'new', 'errors' => [], 'data' => ['name' => 'گز تستی', 'sku' => 'T-1'], 'csv' => [2, 'new', '', 'گز تستی', 'T-1']], ['row' => 3, 'status' => 'error', 'errors' => ['نام محصول الزامی است.'], 'data' => ['name' => '', 'sku' => 'T-2'], 'csv' => [3, 'error', 'نام محصول الزامی است.', '', 'T-2']]], 'totalRows' => 4, 'updateExisting' => true]], 'layouts/app'],
    'settings/index' => [['loyaltyTiers' => [['id' => 1, 'name_fa' => 'برنزی', 'min_spend' => 0, 'min_orders' => 0, 'discount_pct' => null, 'color' => 'amber', 'sort_order' => 1], ['id' => 2, 'name_fa' => 'نقره‌ای', 'min_spend' => 300000000, 'min_orders' => 3, 'discount_pct' => 2.0, 'color' => 'slate', 'sort_order' => 2]], 'settings' => ['currency' => 'TOMAN', 'invoice_prefix' => 'INV', 'tax_rate_default' => '10', 'brand_name' => 'کارخانه گز سکه', 'brand_tagline' => 'گز اصل از ۱۳۴۸', 'brand_phone' => '03112345678', 'brand_site' => 'https://gaz.example.ir', 'brand_address' => 'اصفهان', 'brand_invoice_header' => 'شناسه ملی: ۱۴۰۰۰۰۰۰۰۰۰', 'brand_invoice_footer' => 'با تشکر', 'brand_receipt_thanks' => 'با تشکر', 'brand_logo_light' => '', 'brand_logo_dark' => '', 'default_theme' => 'pistachio', 'default_mode' => 'light'], 'themes' => ['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal']], 'layouts/app'],
    'audit/index' => [['rows' => [$auditRow], 'users' => [['id' => 1, 'full_name' => 'مدیر ارشد']], 'filters' => ['date_from' => '', 'date_to' => '', 'user_id' => '', 'action' => ''], 'total' => 1, 'page' => 1, 'pages' => 1, 'actions' => $auditActions], 'layouts/app'],
    'backup/index' => [[], 'layouts/app'],
    'shipping/index' => [['methods' => [$shippingRow]], 'layouts/app'],
    'search/page' => [[], 'layouts/app'],
    'finance/installments/index' => [['installments' => [['id' => 1, 'seq' => 1, 'installment_count' => 6, 'amount' => 400000000, 'due_date' => '2026-12-06', 'status' => 'overdue', 'paid_at' => null, 'customer_id' => 7, 'customer_name' => $customerRow['full_name'], 'customer_phone' => $customerRow['phone'], 'invoice_number' => 'INV-1404-0007', 'invoice_id' => 5]], 'status' => '', 'customerId' => 0, 'dueRange' => '', 'customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone'], 'type' => 'organization']], 'canManage' => true], 'layouts/app'],
    'finance/installments/create' => [['customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone'], 'type' => 'organization']], 'preselected' => 7, 'invoices' => [['id' => 5, 'number' => 'INV-1404-0007', 'grand_total' => 37030000]]], 'layouts/app'],
    'finance/checks/index' => [['checks' => [['id' => 9, 'customer_id' => 7, 'customer_name' => $customerRow['full_name'], 'customer_phone' => $customerRow['phone'], 'invoice_id' => 5, 'invoice_number' => 'INV-1404-0007', 'sayadi_id' => '1234567890123456', 'serial' => '35211234567', 'bank' => 'ملت', 'branch' => 'مرکزی', 'amount' => 500000000, 'issuer' => 'شرکت گز اصفهان', 'due_date' => '2026-12-25', 'status' => 'pending', 'image' => null, 'note' => null]], 'status' => '', 'q' => '', 'dueRange' => '', 'customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone'], 'type' => 'organization']], 'canManage' => true], 'layouts/app'],
    'announcements/index' => [['announcements' => [['id' => 1, 'author_id' => 1, 'title' => 'تغییر ساعات کاری', 'body' => 'از هفتهٔ آینده شنبه‌ها ۲ ساعت زودتر باز می‌شویم.', 'priority' => 'urgent', 'target' => 'all', 'target_role' => null, 'target_user_ids' => null, 'expires_at' => null, 'created_at' => '2026-12-10 08:00:00', 'author_name' => 'مدیر ارشد', 'read_count' => 5], ['id' => 2, 'author_id' => 2, 'title' => 'هدف فروش ماه دی', 'body' => 'هدف‌گذاری را در پرتال ثبت کنید.', 'priority' => 'important', 'target' => 'role', 'target_role' => 'sales_rep', 'target_user_ids' => null, 'expires_at' => '2026-12-31 23:59:59', 'created_at' => '2026-12-09 09:30:00', 'author_name' => 'سارا محمدی', 'read_count' => 2]], 'canManage' => true, 'currentUserId' => 1], 'layouts/app'],
    'announcements/create' => [['users' => [['id' => 1, 'full_name' => 'مدیر ارشد', 'role_label' => 'مدیر ارشد'], ['id' => 2, 'full_name' => 'سارا محمدی', 'role_label' => 'فروشنده / ویزیتور']], 'roles' => [['name' => 'sales_rep', 'label_fa' => 'فروشنده / ویزیتور'], ['name' => 'sales_manager', 'label_fa' => 'مدیر فروش']]], 'layouts/app'],
    'settings/bots' => [['settings' => ['bot_enabled' => '1', 'bot_provider' => 'bale', 'bale_base_url' => 'https://tapi.bale.ai', 'telegram_base_url' => 'https://api.telegram.org', 'bot_chat_ids' => '123456789', 'bot_notify_customer' => '1', 'bot_notify_invoice' => '0', 'bot_notify_check_due' => '1', 'cron_backup' => '0', 'cron_key' => 'abc123def456', 'bale_token' => '1234567890abcdefghij', 'telegram_token' => ''], 'baleTokenMasked' => '••••••••90abcdef', 'telegramTokenMasked' => '', 'pendingJobs' => 2], 'layouts/app'],
    'finance/checks/create' => [['customers' => [['id' => 7, 'full_name' => $customerRow['full_name'], 'phone' => $customerRow['phone'], 'type' => 'organization']], 'preselected' => 7, 'invoices' => [['id' => 5, 'number' => 'INV-1404-0007', 'grand_total' => 37030000]], 'banks' => ['ملت', 'ملی']], 'layouts/app'],
];

$failures = 0;
foreach ($cases as $name => $case) {
    $data = $case[0];
    $layout = $case[1];
    $realView = $case[2] ?? null;
    $view = $realView ?? $name;
    try {
        $content = View::partial($view, $data);
        $html = $layout !== null ? View::partial($layout, array_merge($data, ['content' => $content])) : $content;
        if (trim($html) === '') {
            throw new RuntimeException('empty render');
        }
        echo "OK   {$name}\n";
    } catch (Throwable $e) {
        $failures++;
        echo "FAIL {$name}: {$e->getMessage()} @ {$e->getFile()}:{$e->getLine()}\n";
    }
}
echo '=== render test: ' . (count($cases) - $failures) . '/' . count($cases) . " OK, failures: {$failures}\n";
exit($failures ? 1 : 0);

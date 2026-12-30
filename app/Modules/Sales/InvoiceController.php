<?php
declare(strict_types=1);

namespace App\Modules\Sales;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Scope;
use App\Core\Session;
use App\Core\View;
use App\Modules\Catalog\InsufficientStockException;
use App\Modules\Catalog\StockService;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\PersianText;
use App\Support\Settings;
use PDO;

final class InvoiceController
{
    public const CHANNEL_LABELS = ['in_person' => 'فروشگاه حضوری', 'online' => 'فروش اینترنتی', 'b2b' => 'سازمانی / عمده'];
    public const PAYMENT_LABELS = ['paid' => 'پرداخت‌شده', 'partial' => 'بخشی', 'unpaid' => 'پرداخت‌نشده'];
    public const DELIVERY_LABELS = ['pending' => 'آماده‌سازی', 'shipped' => 'ارسال شد', 'delivered' => 'تحویل شد', 'returned' => 'مرجوعی'];
    private const TIER_FIELDS = ['retail' => 'base_price', 'online' => 'price_online', 'wholesale' => 'price_wholesale'];

    public function index(): void
    {
        Auth::requireLogin();
        $dateFrom = trim(PersianText::toEn((string)Request::query('date_from', '')));
        $dateTo = trim(PersianText::toEn((string)Request::query('date_to', '')));
        $channel = (string)Request::query('channel', '');
        $payment = (string)Request::query('payment_status', '');
        $q = trim(PersianText::toEn((string)Request::query('q', '')));
        $page = max(1, (int)Request::query('page', 1));
        $per = 20;

        [$scopeSql, $params] = Scope::invoice('i');
        $where = "1=1 AND ({$scopeSql})";
        [$fromUtc, $toUtc] = $this->jalaliRangeToUtc($dateFrom, $dateTo);
        if ($fromUtc !== null) {
            $where .= ' AND i.created_at >= ?';
            $params[] = $fromUtc;
        }
        if ($toUtc !== null) {
            $where .= ' AND i.created_at < ?';
            $params[] = $toUtc;
        }
        if ($channel !== '' && isset(self::CHANNEL_LABELS[$channel])) {
            $where .= ' AND i.channel = ?';
            $params[] = $channel;
        }
        if ($payment !== '' && isset(self::PAYMENT_LABELS[$payment])) {
            $where .= ' AND i.payment_status = ?';
            $params[] = $payment;
        }
        if ($q !== '') {
            $where .= ' AND (i.number LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like]);
        }
        $total = (int)Database::val("SELECT COUNT(*) FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE {$where}", $params);
        $invoices = Database::all(
            "SELECT i.*, c.full_name AS customer_name, u.full_name AS salesperson_name
             FROM invoices i JOIN customers c ON c.id = i.customer_id JOIN users u ON u.id = i.salesperson_id
             WHERE {$where} ORDER BY i.id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per),
            $params
        );
        View::render('invoices/index', [
            'invoices' => $invoices,
            'q' => $q,
            'channel' => $channel,
            'payment' => $payment,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'page' => $page,
            'pages' => (int)max(1, ceil($total / $per)),
            'total' => $total,
            'channelLabels' => self::CHANNEL_LABELS,
            'paymentLabels' => self::PAYMENT_LABELS,
            'deliveryLabels' => self::DELIVERY_LABELS,
        ]);
    }

    public function create(): void
    {
        $user = Auth::requireLogin();
        $preselected = (int)Request::query('customer_id', 0);
        [$scopeSql, $params] = Scope::customer();
        $customers = Database::all(
            "SELECT id, full_name, phone, channel FROM customers WHERE deleted_at IS NULL AND ({$scopeSql}) ORDER BY id DESC LIMIT 500",
            $params
        );
        $products = Database::all(
            'SELECT id, name, sku, base_price, price_online, price_wholesale, stock FROM products
             WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );
        $shipping = Database::all('SELECT * FROM shipping_methods WHERE is_active = 1 ORDER BY sort_order');
        View::render('invoices/create', [
            'customers' => $customers,
            'products' => $products,
            'shipping' => $shipping,
            'preselected' => $preselected,
            'taxDefault' => (string)Settings::get('tax_rate_default', '10'),
            'channelLabels' => self::CHANNEL_LABELS,
        ]);
    }

    public function store(): void
    {
        $user = Auth::requireLogin();
        $customerId = (int)Request::input('customer_id', 0);
        $customer = $this->findScopedCustomer($customerId);

        $channel = (string)Request::input('channel', (string)$customer['channel']);
        if (!isset(self::CHANNEL_LABELS[$channel])) {
            $channel = (string)$customer['channel'];
        }

        // --- parse + validate line items
        $itemsInput = (array)($_POST['items'] ?? []);
        $items = [];
        foreach ($itemsInput as $row) {
            $productId = (int)($row['product_id'] ?? 0);
            $qty = (int)PersianText::toEn((string)($row['qty'] ?? '0'));
            $tier = (string)($row['tier'] ?? 'retail');
            $lineDiscount = Money::parse($row['line_discount'] ?? '0');
            if ($productId <= 0 || $qty <= 0) {
                continue;
            }
            if (!isset(self::TIER_FIELDS[$tier])) {
                $tier = 'retail';
            }
            $items[$productId . ':' . $tier . ':' . $lineDiscount] ??= ['qty' => 0, 'tier' => $tier, 'line_discount' => $lineDiscount];
            $items[$productId . ':' . $tier . ':' . $lineDiscount]['product_id'] = $productId;
            $items[$productId . ':' . $tier . ':' . $lineDiscount]['qty'] += $qty;
        }
        if ($items === []) {
            Session::flash('error', 'حداقل یک قلم کالا به فاکتور اضافه کنید.');
            redirect('/sales/invoices/new?customer_id=' . $customerId);
        }

        $productIds = array_unique(array_column($items, 'product_id'));
        $marks = implode(',', array_fill(0, count($productIds), '?'));
        $products = [];
        foreach (Database::all("SELECT * FROM products WHERE id IN ({$marks}) AND deleted_at IS NULL AND is_active = 1", $productIds) as $p) {
            $products[(int)$p['id']] = $p;
        }
        foreach ($items as &$item) {
            $p = $products[$item['product_id']] ?? null;
            if ($p === null) {
                Session::flash('error', 'یکی از محصولات انتخاب‌شده موجود نیست.');
                redirect('/sales/invoices/new?customer_id=' . $customerId);
            }
            $field = self::TIER_FIELDS[$item['tier']];
            $item['unit_price'] = (int)$p[$field];
            $item['name_snapshot'] = (string)$p['name'];
            $item['line_total'] = max(0, $item['qty'] * $item['unit_price'] - $item['line_discount']);
        }
        unset($item);

        // --- totals
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += $item['qty'] * $item['unit_price'];
        }
        $discountType = (string)Request::input('discount_type', '');
        $discountValue = (float)PersianText::toEn((string)Request::input('discount_value', '0'));
        if (!in_array($discountType, ['percent', 'amount', ''], true)) {
            $discountType = '';
        }
        $discountAmount = 0;
        if ($discountType === 'percent' && $discountValue > 0) {
            $discountAmount = (int)round($subtotal * min(100, $discountValue) / 100);
        } elseif ($discountType === 'amount' && $discountValue > 0) {
            $discountAmount = min($subtotal, (int)round($discountValue));
        }
        $afterDiscount = $subtotal - $discountAmount;

        $shippingMethodId = (int)Request::input('shipping_method_id', 0) ?: null;
        $shippingCost = Money::parse(Request::input('shipping_cost', '0'));
        $shippingCost = max(0, $shippingCost);

        $taxRate = (float)PersianText::toEn((string)Request::input('tax_rate', Settings::get('tax_rate_default', '10')));
        $taxRate = max(0, min(100, $taxRate));
        $taxAmount = (int)round($afterDiscount * $taxRate / 100);
        $grandTotal = $afterDiscount + $shippingCost + $taxAmount;

        $paymentStatus = (string)Request::input('payment_status', 'paid');
        if (!isset(self::PAYMENT_LABELS[$paymentStatus])) {
            $paymentStatus = 'paid';
        }
        $paidAmount = $paymentStatus === 'paid' ? $grandTotal : ($paymentStatus === 'partial' ? max(0, Money::parse(Request::input('paid_amount', '0'))) : 0);

        $note = trim((string)Request::input('note', ''));

        try {
            $invoiceId = Database::tx(static function () use ($items, $customer, $user, $channel, $subtotal, $discountType, $discountValue, $discountAmount, $shippingCost, $shippingMethodId, $taxRate, $taxAmount, $grandTotal, $paymentStatus, $paidAmount, $note) {
                $nowTehran = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran'));
                $j = Jalali::fromGregorianDate($nowTehran);
                $prefix = strtoupper((string)Settings::get('invoice_prefix', 'INV'));
                $prefix = preg_replace('/[^A-Z0-9\-]/', '', $prefix) ?: 'INV';
                // Atomic per-Jalali-year counter (ADR-007)
                Database::execute(
                    'INSERT INTO invoice_counters (year, seq) VALUES (?, 1)
                     ON DUPLICATE KEY UPDATE seq = LAST_INSERT_ID(seq + 1)',
                    [(int)$j['jy']]
                );
                $seq = (int)Database::val('SELECT LAST_INSERT_ID()');
                $number = sprintf('%s-%04d-%04d', $prefix, (int)$j['jy'], $seq);

                $invoiceId = Database::insert(
                    'INSERT INTO invoices (number, customer_id, salesperson_id, channel, subtotal, discount_type, discount_value,
                        discount_amount, shipping_cost, tax_rate, tax_amount, grand_total, paid_amount, payment_status,
                        shipping_method_id, note, status, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'active\', ?, ?)',
                    [
                        $number,
                        (int)$customer['id'],
                        (int)$user['id'],
                        $channel,
                        $subtotal,
                        $discountType !== '' ? $discountType : null,
                        $discountType !== '' ? $discountValue : null,
                        $discountAmount,
                        $shippingCost,
                        $taxRate,
                        $taxAmount,
                        $grandTotal,
                        $paidAmount,
                        $paymentStatus,
                        $shippingMethodId,
                        $note !== '' ? $note : null,
                        Clock::nowUtcString(),
                        Clock::nowUtcString(),
                    ]
                );
                foreach ($items as $item) {
                    Database::execute(
                        'INSERT INTO invoice_items (invoice_id, product_id, name_snapshot, price_tier, qty, unit_price, line_discount, line_total)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [$invoiceId, $item['product_id'], $item['name_snapshot'], $item['tier'], $item['qty'], $item['unit_price'], $item['line_discount'], $item['line_total']]
                    );
                }
                // Concurrency-safe deduction with row locking (ADR-013)
                $qtyByProduct = [];
                foreach ($items as $item) {
                    $qtyByProduct[$item['product_id']] = ($qtyByProduct[$item['product_id']] ?? 0) + (int)$item['qty'];
                }
                StockService::deductItems(Database::pdo(), $qtyByProduct, $number);
                return $invoiceId;
            });
        } catch (InsufficientStockException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/sales/invoices/new?customer_id=' . $customerId);
        } catch (\Throwable $e) {
            if (\App\Core\Config::isDev()) {
                throw $e;
            }
            Session::flash('error', 'ثبت فاکتور با خطا مواجه شد؛ هیچ موجودی کسر نشد. دوباره تلاش کنید.');
            redirect('/sales/invoices/new?customer_id=' . $customerId);
        }

        Audit::log('invoice.create', 'invoice', $invoiceId, ['number' => Database::val('SELECT number FROM invoices WHERE id = ?', [$invoiceId])]);
        if (Request::input('loyalty_discount_applied') === '1' && $discountType === 'percent' && $discountValue > 0) {
            Audit::log('loyalty.discount', 'invoice', $invoiceId, ['percent' => $discountValue, 'customer_id' => $customerId]);
        }
        if (Request::input('credit_override') === '1') {
            Audit::log('invoice.credit_override', 'invoice', $invoiceId, ['customer_id' => $customerId]);
        }
        try {
            $num = (string)Database::val('SELECT number FROM invoices WHERE id = ?', [$invoiceId]);
            \App\Support\BotNotifier::invoiceCreated(['number' => $num], (string)$customer['full_name'], (string)($user['full_name'] ?? 'سیستم'), \App\Support\Money::format($grandTotal));
        } catch (\Throwable $e) {
            Audit::log('bot.enqueue_failed', 'invoice', (int)$invoiceId, ['error' => $e->getMessage()]);
        }
        Session::flash('success', 'فاکتور با موفقیت صادر شد.');
        redirect('/sales/invoices/' . $invoiceId);
    }

    public function show(string $id): void
    {
        Auth::requireLogin();
        $invoice = $this->findScopedInvoice((int)$id);
        $items = Database::all(
            'SELECT ii.* FROM invoice_items ii WHERE ii.invoice_id = ? ORDER BY ii.id',
            [(int)$invoice['id']]
        );
        $customer = Database::row('SELECT * FROM customers WHERE id = ?', [(int)$invoice['customer_id']]);
        $salesperson = Database::row('SELECT id, full_name FROM users WHERE id = ?', [(int)$invoice['salesperson_id']]);
        $shipping = $invoice['shipping_method_id'] ? Database::row('SELECT name FROM shipping_methods WHERE id = ?', [(int)$invoice['shipping_method_id']]) : null;
        View::render('invoices/show', [
            'invoice' => $invoice,
            'items' => $items,
            'customer' => $customer,
            'salesperson' => $salesperson,
            'shippingMethod' => $shipping,
            'channelLabels' => self::CHANNEL_LABELS,
            'paymentLabels' => self::PAYMENT_LABELS,
            'deliveryLabels' => self::DELIVERY_LABELS,
        ]);
    }

    public function print(string $id): void
    {
        Auth::requireLogin();
        $invoice = $this->findScopedInvoice((int)$id);
        $items = Database::all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [(int)$invoice['id']]);
        $customer = Database::row('SELECT * FROM customers WHERE id = ?', [(int)$invoice['customer_id']]);
        $salesperson = Database::row('SELECT id, full_name FROM users WHERE id = ?', [(int)$invoice['salesperson_id']]);
        $layout = Request::query('layout', 'a4') === 'thermal' ? 'thermal' : 'a4';
        $view = $layout === 'thermal' ? 'invoices/print-thermal' : 'invoices/print-a4';
        View::render($view, [
            'invoice' => $invoice,
            'items' => $items,
            'customer' => $customer,
            'salesperson' => $salesperson,
            'layout' => $layout,
            'channelLabels' => self::CHANNEL_LABELS,
        ], 'layouts/print');
    }

    public function cancel(string $id): void
    {
        Auth::requirePerm('invoices.cancel');
        $invoice = $this->findScopedInvoice((int)$id);
        if ($invoice['status'] === 'cancelled') {
            Session::flash('error', 'این فاکتور قبلاً لغو شده است.');
            redirect('/sales/invoices/' . $invoice['id']);
        }
        try {
            Database::tx(static function () use ($invoice): void {
                Database::execute('UPDATE invoices SET status = \'cancelled\', cancelled_at = ?, updated_at = ? WHERE id = ?', [
                    Clock::nowUtcString(),
                    Clock::nowUtcString(),
                    (int)$invoice['id'],
                ]);
                StockService::restockInvoice(Database::pdo(), (int)$invoice['id'], (string)$invoice['number']);
                Audit::log('invoice.cancel', 'invoice', (int)$invoice['id'], ['number' => $invoice['number']]);
            });
        } catch (\Throwable) {
            Session::flash('error', 'لغو فاکتور با خطا مواجه شد.');
            redirect('/sales/invoices/' . $invoice['id']);
        }
        Session::flash('success', 'فاکتور لغو شد و موجودی کالاها برگشت.');
        redirect('/sales/invoices/' . $invoice['id']);
    }

    public function updatePayment(string $id): void
    {
        Auth::requirePerm('invoices.edit');
        $invoice = $this->findScopedInvoice((int)$id);
        if ($invoice['status'] === 'cancelled') {
            Session::flash('error', 'فاکتور لغوشده قابل تغییر پرداخت نیست.');
            redirect('/sales/invoices/' . $invoice['id']);
        }
        $status = (string)Request::input('payment_status', 'paid');
        if (!isset(self::PAYMENT_LABELS[$status])) {
            Session::flash('error', 'وضعیت پرداخت نامعتبر است.');
            redirect('/sales/invoices/' . $invoice['id']);
        }
        $paidAmount = $status === 'paid' ? (int)$invoice['grand_total'] : ($status === 'partial' ? max(0, Money::parse(Request::input('paid_amount', '0'))) : 0);
        Database::execute('UPDATE invoices SET payment_status = ?, paid_amount = ?, updated_at = ? WHERE id = ?', [
            $status,
            $paidAmount,
            Clock::nowUtcString(),
            (int)$invoice['id'],
        ]);
        Audit::log('invoice.payment', 'invoice', (int)$invoice['id'], ['payment_status' => $status, 'paid_amount' => $paidAmount]);
        Session::flash('success', 'وضعیت پرداخت ذخیره شد.');
        redirect('/sales/invoices/' . $invoice['id']);
    }

    public function updateDelivery(string $id): void
    {
        $user = Auth::requireLogin();
        $invoice = $this->findScopedInvoice((int)$id);
        $role = $user['role'] ?? '';
        $isManager = in_array($role, ['super_admin', 'sales_manager'], true);
        if (!$isManager && (int)$invoice['salesperson_id'] !== (int)$user['id']) {
            throw new HttpException(404, 'not_found');
        }
        $status = (string)Request::input('delivery_status', 'pending');
        if (!isset(self::DELIVERY_LABELS[$status])) {
            Session::flash('error', 'وضعیت تحویل نامعتبر است.');
            redirect('/sales/invoices/' . $invoice['id']);
        }
        $tracking = trim((string)Request::input('tracking_code', $invoice['tracking_code'] ?? ''));
        Database::execute('UPDATE invoices SET delivery_status = ?, tracking_code = ?, delivered_at = IF(? = \'delivered\', ?, delivered_at), updated_at = ? WHERE id = ?', [
            $status,
            $tracking !== '' ? $tracking : null,
            $status,
            Clock::nowUtcString(),
            Clock::nowUtcString(),
            (int)$invoice['id'],
        ]);
        Audit::log('invoice.delivery', 'invoice', (int)$invoice['id'], ['delivery_status' => $status]);
        Session::flash('success', 'وضعیت تحویل ذخیره شد.');
        redirect('/sales/invoices/' . $invoice['id']);
    }

    // ---- helpers ----------------------------------------------------------

    private function findScopedCustomer(int $id): array
    {
        [$scopeSql, $params] = Scope::customer();
        $customer = Database::row("SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL AND ({$scopeSql})", array_merge([$id], $params));
        if ($customer === null) {
            throw new HttpException(404, 'not_found');
        }
        return $customer;
    }

    private function findScopedInvoice(int $id): array
    {
        [$scopeSql, $params] = Scope::invoice('i');
        $invoice = Database::row("SELECT i.* FROM invoices i WHERE i.id = ? AND ({$scopeSql})", array_merge([$id], $params));
        if ($invoice === null) {
            throw new HttpException(404, 'not_found');
        }
        return $invoice;
    }

    /** @return array{0:?string,1:?string} */
    private function jalaliRangeToUtc(string $fromJalali, string $toJalali): array
    {
        $parse = static function (string $s): ?string {
            if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $s, $m)) {
                return null;
            }
            $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
            return sprintf('%04d-%02d-%02d 00:00:00', $g['gy'], $g['gm'], $g['gd']);
        };
        $from = $parse($fromJalali);
        $to = $parse($toJalali);
        $fromUtc = $from !== null ? (new \DateTimeImmutable($from, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
        $toUtc = $to !== null ? (new \DateTimeImmutable($to, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d H:i:s') : null;
        return [$fromUtc, $toUtc];
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Policies\InvoicePolicy;
use App\Repositories\CustomerRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\InvoiceSequenceRepository;
use App\Repositories\ProductRepository;
use App\Repositories\ShippingMethodRepository;
use App\Repositories\UserRepository;

/**
 * Sales invoice & proforma engine with locked sequential numbering, B2B manual tax,
 * immutable snapshots, and atomic stock deduction/restoration (FR-07, FR-16).
 */
final class InvoiceService
{
    public const DELIVERY_STATUSES = [
        'pending' => 'در انتظار آماده‌سازی',
        'preparing' => 'در حال بسته‌بندی',
        'shipped' => 'ارسال‌شده',
        'delivered' => 'تحویل‌شده',
        'returned' => 'مرجوع‌شده',
    ];

    public const PAYMENT_STATUSES = [
        'unpaid' => 'پرداخت‌نشده',
        'partial' => 'پرداخت جزئی',
        'paid' => 'تسویه‌شده',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceSequenceRepository $sequences,
        private readonly CustomerRepository $customers,
        private readonly ProductRepository $products,
        private readonly ShippingMethodRepository $shipping,
        private readonly UserRepository $users,
        private readonly InventoryService $inventory,
        private readonly SettingService $settings,
        private readonly AuthorizationService $authz,
        private readonly CustomerPolicy $customerPolicy,
        private readonly InvoicePolicy $invoicePolicy,
        private readonly AuditLogger $audit,
        private readonly ?LoyaltyService $loyalty = null
    ) {
    }

    /**
     * Pure deterministic server-side invoice financial calculation.
     *
     * @param array<int, array{quantity:int|string, unit_price:int|string, discount_amount?:int|string}> $items
     * @return array{
     *   items:array<int, array{quantity:int, unit_price:int, discount_amount:int, line_total:int}>,
     *   subtotal:int,
     *   discount_amount:int,
     *   taxable_base:int,
     *   tax_percent:float,
     *   tax_amount:int,
     *   shipping_fee:int,
     *   grand_total:int,
     *   paid_amount:int,
     *   payment_status:string
     * }
     */
    public static function calculateTotals(
        array $items,
        int $discountAmount,
        float|int|string $taxPercentRaw,
        int $shippingFee,
        string $customerType,
        int $paidAmount = 0
    ): array {
        if ($items === []) {
            throw new ValidationException(['items' => ['حداقل یک ردیف کالا باید در فاکتور ثبت شود.']]);
        }

        $resolvedItems = [];
        $subtotal = 0;

        foreach (array_values($items) as $idx => $item) {
            $qty = (int) $item['quantity'];
            $price = (int) $item['unit_price'];
            $lineDiscount = (int) ($item['discount_amount'] ?? 0);

            if ($qty < 1) {
                throw new ValidationException(["items.{$idx}.quantity" => ['تعداد کالا در هر ردیف باید حداقل ۱ باشد.']]);
            }
            if ($price < 0) {
                throw new ValidationException(["items.{$idx}.unit_price" => ['قیمت واحد نمی‌تواند منفی باشد.']]);
            }
            $gross = $qty * $price;
            if ($lineDiscount < 0 || $lineDiscount > $gross) {
                throw new ValidationException(["items.{$idx}.discount_amount" => ['تخفیف ردیف باید بین ۰ تا مبلغ کل ردیف باشد.']]);
            }

            $lineTotal = $gross - $lineDiscount;
            $subtotal += $lineTotal;
            $resolvedItems[] = [
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_amount' => $lineDiscount,
                'line_total' => $lineTotal,
            ];
        }

        if ($discountAmount < 0 || $discountAmount > $subtotal) {
            throw new ValidationException(['discount_amount' => ['تخفیف کل فاکتور باید بین ۰ تا جمع کل کالاها باشد.']]);
        }

        $taxStr = Digits::toLatin(trim((string) $taxPercentRaw));
        if ($taxStr === '') {
            $taxStr = '0';
        }
        if (!is_numeric($taxStr)) {
            throw new ValidationException(['tax_percent' => ['درصد مالیات باید عدد معتبر باشد.']]);
        }
        $taxPercent = (float) $taxStr;
        if ($taxPercent < 0.0 || $taxPercent > 100.0) {
            throw new ValidationException(['tax_percent' => ['درصد مالیات باید بین ۰ تا ۱۰۰ باشد.']]);
        }
        if (abs($taxPercent - round($taxPercent, 2)) > 0.00001) {
            throw new ValidationException(['tax_percent' => ['درصد مالیات حداکثر می‌تواند ۲ رقم اعشار داشته باشد.']]);
        }
        $taxPercent = round($taxPercent, 2);

        if ($customerType !== 'organization' && $taxPercent > 0.0) {
            throw new ValidationException(['tax_percent' => ['مالیات فقط برای فاکتورهای سازمانی قابل ثبت است.']]);
        }
        if ($customerType !== 'organization') {
            $taxPercent = 0.0;
        }

        if ($shippingFee < 0) {
            throw new ValidationException(['shipping_fee' => ['هزینه ارسال نمی‌تواند منفی باشد.']]);
        }

        $taxableBase = max(0, $subtotal - $discountAmount);
        $taxAmount = (int) round($taxableBase * ($taxPercent / 100));
        $grandTotal = $taxableBase + $taxAmount + $shippingFee;

        if ($paidAmount < 0 || $paidAmount > $grandTotal) {
            throw new ValidationException(['paid_amount' => ['مبلغ پرداخت‌شده باید بین ۰ تا مبلغ قابل پرداخت فاکتور باشد.']]);
        }

        $paymentStatus = $paidAmount === 0
            ? 'unpaid'
            : ($paidAmount < $grandTotal ? 'partial' : 'paid');

        return [
            'items' => $resolvedItems,
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'taxable_base' => $taxableBase,
            'tax_percent' => $taxPercent,
            'tax_amount' => $taxAmount,
            'shipping_fee' => $shippingFee,
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'payment_status' => $paymentStatus,
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function list(array $actor, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->invoices->paginate($filters, $this->authz->invoiceScope($actor), $page, $perPage);
    }

    /**
     * Load invoice + items + current customer record (if active) with strict RBAC check.
     *
     * @param array<string, mixed> $actor
     * @return array{invoice:array<string, mixed>, items:array<int, array<string, mixed>>, customer:?array<string, mixed>}
     */
    public function findForView(array $actor, int $id): array
    {
        $invoice = $this->invoices->findById($id, null);
        if ($invoice === null) {
            throw new NotFoundException('فاکتور مورد نظر یافت نشد.');
        }

        $customer = $this->customers->findById((int) $invoice['customer_id'], null);
        if (!$this->invoicePolicy->canView($actor, $invoice, $customer)) {
            throw new NotFoundException('فاکتور مورد نظر یافت نشد.');
        }

        return [
            'invoice' => $invoice,
            'items' => $this->invoices->findItems($id),
            'customer' => $customer,
        ];
    }

    /**
     * Create a proforma (draft, no stock deduction) or finalized invoice (atomic stock deduction).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, array $data, ?Request $request = null): array
    {
        $this->authz->authorize($actor, 'invoices.create');

        $customerId = (int) ($data['customer_id'] ?? 0);
        if ($customerId <= 0) {
            throw new ValidationException(['customer_id' => ['انتخاب مشتری الزامی است.']]);
        }
        $customer = $this->customers->findById($customerId, null);
        if ($customer === null) {
            throw new NotFoundException('مشتری انتخاب‌شده یافت نشد.');
        }
        if (!$this->customerPolicy->canCreateInvoiceFor($actor, $customer)) {
            throw new AuthorizationException('شما مجاز به صدور فاکتور برای مشتری این کارشناس نیستید.');
        }

        $docType = trim((string) ($data['doc_type'] ?? 'invoice'));
        if (!in_array($docType, ['invoice', 'proforma'], true)) {
            throw new ValidationException(['doc_type' => ['نوع سند باید فاکتور یا پیش‌فاکتور باشد.']]);
        }

        $channel = trim((string) ($data['channel'] ?? $customer['channel']));
        if (!in_array($channel, ['in_person', 'online', 'b2b'], true)) {
            throw new ValidationException(['channel' => ['کانال فروش معتبر نیست.']]);
        }

        [$parsedItems, $calcInputs] = $this->parseAndSnapshotItems($data['items'] ?? [], $channel);
        [$shippingId, $shippingName, $shippingFee] = $this->resolveShipping($data['shipping_method_id'] ?? null, $data['shipping_fee'] ?? null);

        $discountAmount = $this->parseIntAmount($data['discount_amount'] ?? 0);
        $paidAmount = $docType === 'invoice' ? $this->parseIntAmount($data['paid_amount'] ?? 0) : 0;
        $taxRaw = $data['tax_percent'] ?? '0';

        $totals = self::calculateTotals($calcInputs, $discountAmount, $taxRaw, $shippingFee, (string) $customer['customer_type'], $paidAmount);

        foreach ($totals['items'] as $idx => $calcRow) {
            $parsedItems[$idx]['quantity'] = $calcRow['quantity'];
            $parsedItems[$idx]['unit_price'] = $calcRow['unit_price'];
            $parsedItems[$idx]['discount_amount'] = $calcRow['discount_amount'];
            $parsedItems[$idx]['line_total'] = $calcRow['line_total'];
        }

        // Credit the customer's owning salesperson (always matches actor for sales_rep); never trust forged salesperson_id
        $salespersonId = (int) $customer['assigned_to'];
        $salesperson = $this->users->findById($salespersonId, true);
        $salespersonName = $salesperson !== null ? (string) $salesperson['full_name'] : (string) $actor['full_name'];

        $customerNameSnap = ($customer['customer_type'] === 'organization' && !empty($customer['company_name']))
            ? (string) $customer['company_name'] . ' (' . $customer['full_name'] . ')'
            : (string) $customer['full_name'];

        $currencyCode = $this->settings->currencyCode();
        $prefix = $docType === 'proforma' ? $this->settings->proformaPrefix() : $this->settings->invoicePrefix();
        $notes = trim((string) ($data['notes'] ?? ''));
        $trackingCode = trim((string) ($data['tracking_code'] ?? ''));
        if (mb_strlen($trackingCode) > 100) {
            throw new ValidationException(['tracking_code' => ['کد رهگیری نباید بیشتر از ۱۰۰ کاراکتر باشد.']]);
        }

        $now = gmdate('Y-m-d H:i:s');
        $jalaliYear = Jalali::currentYear($now);

        $invoiceId = $this->db->writeTransaction(function () use (
            $docType, $jalaliYear, $prefix, $totals, $customer, $customerNameSnap,
            $salespersonId, $salespersonName, $actor, $channel, $currencyCode,
            $shippingId, $shippingName, $trackingCode, $notes, $now, $parsedItems
        ): int {
            $number = $this->sequences->nextNumber($docType, $jalaliYear, $prefix);

            $newId = $this->invoices->create([
                'invoice_number' => $number,
                'doc_type' => $docType,
                'status' => $docType === 'invoice' ? 'finalized' : 'draft',
                'payment_status' => $docType === 'invoice' ? $totals['payment_status'] : 'unpaid',
                'paid_amount' => $docType === 'invoice' ? $totals['paid_amount'] : 0,
                'customer_id' => (int) $customer['id'],
                'customer_name_snapshot' => $customerNameSnap,
                'customer_type_snapshot' => $customer['customer_type'],
                'customer_phone_snapshot' => $customer['phone'],
                'salesperson_id' => $salespersonId,
                'salesperson_name_snapshot' => $salespersonName,
                'created_by' => (int) $actor['id'],
                'channel' => $channel,
                'currency_code' => $currencyCode,
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount_amount'],
                'tax_percent' => $totals['tax_percent'],
                'tax_amount' => $totals['tax_amount'],
                'shipping_method_id' => $shippingId,
                'shipping_method_name_snapshot' => $shippingName,
                'shipping_fee' => $totals['shipping_fee'],
                'tracking_code' => $trackingCode !== '' ? $trackingCode : null,
                'delivery_status' => 'pending',
                'grand_total' => $totals['grand_total'],
                'notes' => $notes !== '' ? $notes : null,
                'issued_at' => $now,
                'finalized_at' => $docType === 'invoice' ? $now : null,
            ]);

            $this->invoices->replaceItems($newId, $parsedItems);

            if ($docType === 'invoice') {
                $stockLines = array_map(static fn(array $r): array => [
                    'product_id' => (int) $r['product_id'],
                    'quantity' => (int) $r['quantity'],
                ], $parsedItems);
                $this->inventory->deductItems($stockLines, 'invoice_deduct', 'invoice', $newId, (int) $actor['id'], 'کسر بابت فاکتور ' . $number);
            }

            return $newId;
        });

        $created = $this->invoices->findById($invoiceId, null) ?? [];
        $this->audit->log($actor, 'invoice.created', 'invoice', $invoiceId, null, [
            'invoice_number' => $created['invoice_number'] ?? '',
            'doc_type' => $docType,
            'status' => $created['status'] ?? '',
            'customer_id' => (int) $customer['id'],
            'grand_total' => $totals['grand_total'],
            'currency_code' => $currencyCode,
        ], $request);

        if ($docType === 'invoice' && ($created['status'] ?? '') === 'finalized' && $this->loyalty !== null) {
            $this->loyalty->recalculateForCustomer((int) $customer['id']);
        }

        return $created;
    }

    /**
     * Update a draft proforma (does not touch inventory).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateProforma(array $actor, int $id, array $data, ?Request $request = null): array
    {
        $existing = $this->invoices->findById($id, null);
        if ($existing === null) {
            throw new NotFoundException('پیش‌فاکتور مورد نظر یافت نشد.');
        }
        if (!$this->invoicePolicy->canEdit($actor, $existing)) {
            throw new AuthorizationException('شما مجوز ویرایش این پیش‌فاکتور را ندارید.');
        }
        if ($existing['doc_type'] !== 'proforma' || $existing['status'] !== 'draft') {
            throw new ConflictException('تنها پیش‌فاکتورهای پیش‌نویس قابل ویرایش هستند.');
        }

        $channel = trim((string) ($data['channel'] ?? $existing['channel']));
        if (!in_array($channel, ['in_person', 'online', 'b2b'], true)) {
            throw new ValidationException(['channel' => ['کانال فروش معتبر نیست.']]);
        }

        [$parsedItems, $calcInputs] = $this->parseAndSnapshotItems($data['items'] ?? [], $channel);
        [$shippingId, $shippingName, $shippingFee] = $this->resolveShipping(
            array_key_exists('shipping_method_id', $data) ? $data['shipping_method_id'] : $existing['shipping_method_id'],
            array_key_exists('shipping_fee', $data) ? $data['shipping_fee'] : $existing['shipping_fee']
        );

        $discountAmount = $this->parseIntAmount($data['discount_amount'] ?? 0);
        $taxRaw = $data['tax_percent'] ?? '0';
        $totals = self::calculateTotals($calcInputs, $discountAmount, $taxRaw, $shippingFee, (string) $existing['customer_type_snapshot'], 0);

        foreach ($totals['items'] as $idx => $calcRow) {
            $parsedItems[$idx]['quantity'] = $calcRow['quantity'];
            $parsedItems[$idx]['unit_price'] = $calcRow['unit_price'];
            $parsedItems[$idx]['discount_amount'] = $calcRow['discount_amount'];
            $parsedItems[$idx]['line_total'] = $calcRow['line_total'];
        }

        $notes = trim((string) ($data['notes'] ?? ''));

        $this->db->writeTransaction(function () use ($id, $channel, $totals, $shippingId, $shippingName, $notes, $parsedItems): void {
            $locked = $this->invoices->findByIdLocked($id);
            if ($locked === null || $locked['doc_type'] !== 'proforma' || $locked['status'] !== 'draft') {
                throw new ConflictException('این سند دیگر در وضعیت پیش‌فاکتور پیش‌نویس نیست.');
            }
            $this->invoices->update($id, [
                'channel' => $channel,
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount_amount'],
                'tax_percent' => $totals['tax_percent'],
                'tax_amount' => $totals['tax_amount'],
                'shipping_method_id' => $shippingId,
                'shipping_method_name_snapshot' => $shippingName,
                'shipping_fee' => $totals['shipping_fee'],
                'grand_total' => $totals['grand_total'],
                'notes' => $notes !== '' ? $notes : null,
            ]);
            $this->invoices->replaceItems($id, $parsedItems);
        });

        $updated = $this->invoices->findById($id, null) ?? [];
        $this->audit->log($actor, 'invoice.updated', 'invoice', $id, [
            'grand_total' => (int) $existing['grand_total'],
        ], [
            'grand_total' => $totals['grand_total'],
            'tax_percent' => $totals['tax_percent'],
        ], $request);

        return $updated;
    }

    /**
     * Atomically convert a draft proforma into a finalized invoice and deduct stock.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $overrides Optional tax_percent (organization only)
     * @return array<string, mixed>
     */
    public function finalizeProforma(array $actor, int $id, array $overrides = [], ?Request $request = null): array
    {
        $existing = $this->invoices->findById($id, null);
        if ($existing === null) {
            throw new NotFoundException('پیش‌فاکتور مورد نظر یافت نشد.');
        }
        if (!$this->invoicePolicy->canEdit($actor, $existing)) {
            throw new AuthorizationException('شما مجوز قطعی‌سازی این پیش‌فاکتور را ندارید.');
        }

        $oldNumber = (string) $existing['invoice_number'];
        $prefix = $this->settings->invoicePrefix();
        $now = gmdate('Y-m-d H:i:s');
        $jalaliYear = Jalali::currentYear($now);

        $newNumber = $this->db->writeTransaction(function () use ($id, $overrides, $prefix, $now, $jalaliYear, $actor): string {
            $locked = $this->invoices->findByIdLocked($id);
            if ($locked === null) {
                throw new NotFoundException('پیش‌فاکتور مورد نظر یافت نشد.');
            }
            if ($locked['doc_type'] !== 'proforma' || $locked['status'] !== 'draft') {
                throw new ConflictException('تنها پیش‌فاکتورهای پیش‌نویس قابل تبدیل به فاکتور قطعی هستند.');
            }

            $items = $this->invoices->findItems($id);
            if ($items === []) {
                throw new ConflictException('امکان قطعی‌سازی پیش‌فاکتور بدون ردیف کالا وجود ندارد.');
            }

            $stockLines = [];
            $calcInputs = [];
            foreach ($items as $item) {
                if ($item['product_id'] === null) {
                    throw new ConflictException('یکی از محصولات این پیش‌فاکتور از سیستم حذف شده است.');
                }
                $stockLines[] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                ];
                $calcInputs[] = [
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (int) $item['unit_price'],
                    'discount_amount' => (int) $item['discount_amount'],
                ];
            }

            $taxRaw = array_key_exists('tax_percent', $overrides) && $overrides['tax_percent'] !== ''
                ? $overrides['tax_percent']
                : (string) $locked['tax_percent'];
            $paidAmount = array_key_exists('paid_amount', $overrides) && $overrides['paid_amount'] !== ''
                ? $this->parseIntAmount($overrides['paid_amount'])
                : (int) $locked['paid_amount'];

            $totals = self::calculateTotals(
                $calcInputs,
                (int) $locked['discount_amount'],
                $taxRaw,
                (int) $locked['shipping_fee'],
                (string) $locked['customer_type_snapshot'],
                $paidAmount
            );

            $invNumber = $this->sequences->nextNumber('invoice', $jalaliYear, $prefix);

            // Deduct stock atomically inside the same transaction
            $this->inventory->deductItems($stockLines, 'invoice_deduct', 'invoice', $id, (int) $actor['id'], 'کسر بابت تبدیل پیش‌فاکتور به فاکتور ' . $invNumber);

            $this->invoices->update($id, [
                'invoice_number' => $invNumber,
                'doc_type' => 'invoice',
                'status' => 'finalized',
                'tax_percent' => $totals['tax_percent'],
                'tax_amount' => $totals['tax_amount'],
                'grand_total' => $totals['grand_total'],
                'paid_amount' => $totals['paid_amount'],
                'payment_status' => $totals['payment_status'],
                'issued_at' => $now,
                'finalized_at' => $now,
            ]);

            return $invNumber;
        });

        $updated = $this->invoices->findById($id, null) ?? [];
        $this->audit->log($actor, 'invoice.finalized', 'invoice', $id, [
            'invoice_number' => $oldNumber,
            'doc_type' => 'proforma',
        ], [
            'invoice_number' => $newNumber,
            'doc_type' => 'invoice',
            'grand_total' => (int) ($updated['grand_total'] ?? 0),
        ], $request);

        if ($this->loyalty !== null && !empty($updated['customer_id'])) {
            $this->loyalty->recalculateForCustomer((int) $updated['customer_id']);
        }

        return $updated;
    }

    /**
     * Cancel a finalized invoice (restoring exact stock atomically) or draft proforma.
     * Prevents double-cancellation via locked status check.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function cancel(array $actor, int $id, string $reason, ?Request $request = null): array
    {
        $this->authz->authorize($actor, 'invoices.cancel_all', 'تنها مدیرکل یا مدیر فروش مجاز به ابطال فاکتور است.');

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 2 || mb_strlen($cleanReason) > 255) {
            throw new ValidationException(['cancel_reason' => ['لطفاً دلیل ابطال را وارد کنید (۲ تا ۲۵۵ کاراکتر).']]);
        }

        $now = gmdate('Y-m-d H:i:s');
        $restored = false;
        $prevStatus = '';

        $this->db->writeTransaction(function () use ($id, $cleanReason, $now, $actor, &$restored, &$prevStatus): void {
            $locked = $this->invoices->findByIdLocked($id);
            if ($locked === null) {
                throw new NotFoundException('فاکتور مورد نظر یافت نشد.');
            }
            if ($locked['status'] === 'cancelled') {
                throw new ConflictException('این سند قبلاً ابطال شده است.');
            }
            $prevStatus = (string) $locked['status'];

            if ($locked['doc_type'] === 'invoice' && $locked['status'] === 'finalized') {
                $items = $this->invoices->findItems($id);
                $restoreLines = [];
                foreach ($items as $item) {
                    if ($item['product_id'] !== null) {
                        $restoreLines[] = [
                            'product_id' => (int) $item['product_id'],
                            'quantity' => (int) $item['quantity'],
                        ];
                    }
                }
                if ($restoreLines !== []) {
                    $this->inventory->restoreItems($restoreLines, 'invoice_cancel', 'invoice', $id, (int) $actor['id'], 'برگشت بابت ابطال فاکتور ' . $locked['invoice_number']);
                    $restored = true;
                }
            }

            $this->invoices->update($id, [
                'status' => 'cancelled',
                'cancelled_at' => $now,
                'cancel_reason' => $cleanReason,
            ]);
        });

        $updated = $this->invoices->findById($id, null) ?? [];
        $this->audit->log($actor, 'invoice.cancelled', 'invoice', $id, [
            'status' => $prevStatus,
        ], [
            'status' => 'cancelled',
            'cancel_reason' => $cleanReason,
            'stock_restored' => $restored,
        ], $request);

        if ($this->loyalty !== null && !empty($updated['customer_id'])) {
            $this->loyalty->recalculateForCustomer((int) $updated['customer_id']);
        }

        return $updated;
    }

    /**
     * Update payment status/amount, tracking code, and delivery status on a non-cancelled invoice.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updatePaymentAndDelivery(array $actor, int $id, array $data, ?Request $request = null): array
    {
        $existing = $this->invoices->findById($id, null);
        if ($existing === null) {
            throw new NotFoundException('فاکتور مورد نظر یافت نشد.');
        }
        if (!$this->invoicePolicy->canEdit($actor, $existing)) {
            throw new AuthorizationException('شما مجوز ویرایش وضعیت این فاکتور را ندارید.');
        }
        if ($existing['status'] === 'cancelled') {
            throw new ConflictException('امکان تغییر وضعیت فاکتور ابطال‌شده وجود ندارد.');
        }

        $grandTotal = (int) $existing['grand_total'];
        $paidAmount = array_key_exists('paid_amount', $data) && trim((string) $data['paid_amount']) !== ''
            ? $this->parseIntAmount($data['paid_amount'])
            : (int) $existing['paid_amount'];

        if ($paidAmount < 0 || $paidAmount > $grandTotal) {
            throw new ValidationException(['paid_amount' => ['مبلغ پرداخت‌شده باید بین ۰ تا مبلغ قابل پرداخت فاکتور باشد.']]);
        }

        $paymentStatus = $paidAmount === 0
            ? 'unpaid'
            : ($paidAmount < $grandTotal ? 'partial' : 'paid');

        $deliveryStatus = trim((string) ($data['delivery_status'] ?? $existing['delivery_status']));
        if (!array_key_exists($deliveryStatus, self::DELIVERY_STATUSES)) {
            throw new ValidationException(['delivery_status' => ['وضعیت ارسال معتبر نیست.']]);
        }

        $trackingCode = trim((string) ($data['tracking_code'] ?? ($existing['tracking_code'] ?? '')));
        if (mb_strlen($trackingCode) > 100) {
            throw new ValidationException(['tracking_code' => ['کد رهگیری نباید بیشتر از ۱۰۰ کاراکتر باشد.']]);
        }

        $this->invoices->update($id, [
            'paid_amount' => $paidAmount,
            'payment_status' => $paymentStatus,
            'delivery_status' => $deliveryStatus,
            'tracking_code' => $trackingCode !== '' ? $trackingCode : null,
        ]);

        $updated = $this->invoices->findById($id, null) ?? [];
        $this->audit->log($actor, 'invoice.updated', 'invoice', $id, [
            'paid_amount' => (int) $existing['paid_amount'],
            'payment_status' => $existing['payment_status'],
            'delivery_status' => $existing['delivery_status'],
            'tracking_code' => $existing['tracking_code'],
        ], [
            'paid_amount' => $paidAmount,
            'payment_status' => $paymentStatus,
            'delivery_status' => $deliveryStatus,
            'tracking_code' => $trackingCode !== '' ? $trackingCode : null,
        ], $request);

        return $updated;
    }

    /**
     * @param mixed $rawItems
     * @return array{0:array<int, array<string, mixed>>, 1:array<int, array{quantity:int, unit_price:int, discount_amount:int}>}
     */
    private function parseAndSnapshotItems(mixed $rawItems, string $channel): array
    {
        if (!is_array($rawItems) || $rawItems === []) {
            throw new ValidationException(['items' => ['حداقل یک ردیف کالا باید در فاکتور ثبت شود.']]);
        }

        $snaps = [];
        $calc = [];

        foreach (array_values($rawItems) as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = (int) ($row['product_id'] ?? 0);
            if ($pid <= 0) {
                throw new ValidationException(["items.{$idx}.product_id" => ['لطفاً محصول ردیف را انتخاب کنید.']]);
            }
            $product = $this->products->findById($pid, false);
            if ($product === null || (int) $product['is_active'] !== 1) {
                throw new ValidationException(["items.{$idx}.product_id" => ['محصول انتخاب‌شده یافت نشد یا غیرفعال است.']]);
            }

            $qty = (int) Digits::toLatin(trim((string) ($row['quantity'] ?? '0')));
            $unitPrice = array_key_exists('unit_price', $row) && trim((string) $row['unit_price']) !== ''
                ? $this->parseIntAmount($row['unit_price'])
                : ProductService::priceForChannel($product, $channel);
            $lineDiscount = $this->parseIntAmount($row['discount_amount'] ?? 0);

            $snaps[] = [
                'product_id' => $pid,
                'product_sku_snapshot' => (string) $product['sku'],
                'product_name_snapshot' => (string) $product['name'],
                'product_unit_snapshot' => (string) $product['unit'],
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'discount_amount' => $lineDiscount,
                'line_total' => 0,
            ];
            $calc[] = [
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'discount_amount' => $lineDiscount,
            ];
        }

        if ($snaps === []) {
            throw new ValidationException(['items' => ['حداقل یک ردیف کالا باید در فاکتور ثبت شود.']]);
        }

        return [$snaps, $calc];
    }

    /** @return array{0:?int, 1:?string, 2:int} */
    private function resolveShipping(mixed $rawMethodId, mixed $rawFee): array
    {
        $methodId = null;
        $methodName = null;
        $defaultFee = 0;

        $midStr = trim((string) ($rawMethodId ?? ''));
        if ($midStr !== '' && ctype_digit($midStr)) {
            $mid = (int) $midStr;
            $method = $this->shipping->findById($mid, false);
            if ($method === null) {
                throw new ValidationException(['shipping_method_id' => ['روش ارسال انتخاب‌شده معتبر نیست.']]);
            }
            $methodId = $mid;
            $methodName = (string) $method['name'];
            $defaultFee = (int) $method['default_fee'];
        }

        $feeStr = trim((string) ($rawFee ?? ''));
        $fee = $feeStr !== '' ? $this->parseIntAmount($feeStr) : $defaultFee;

        return [$methodId, $methodName, $fee];
    }

    private function parseIntAmount(mixed $raw): int
    {
        if (is_int($raw)) {
            return $raw;
        }
        $latin = str_replace([',', ' '], '', Digits::toLatin(trim((string) ($raw ?? '0'))));
        if ($latin === '') {
            return 0;
        }
        if (preg_match('/^-?\d+$/', $latin) !== 1) {
            throw new ValidationException(['amount' => ['مقدار مبلغ باید یک عدد صحیح باشد.']]);
        }
        return (int) $latin;
    }
}

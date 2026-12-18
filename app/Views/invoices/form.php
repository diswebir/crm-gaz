<?php
$isEdit = $invoice !== null;
$action = $isEdit ? url('/invoices/' . (int) $invoice['id']) : url('/invoices');
$curr = (string) ($isEdit ? $invoice['currency_code'] : ($currencyCode ?? 'IRT'));
$unitLabel = \App\Core\Money::unitLabel($curr);

$seedItems = [];
if (!empty($items)) {
    foreach ($items as $it) {
        $seedItems[] = [
            'product_id' => (string) ($it['product_id'] ?? ''),
            'quantity' => (int) $it['quantity'],
            'unit_price' => (int) $it['unit_price'],
            'discount_amount' => (int) $it['discount_amount'],
        ];
    }
} else {
    $seedItems[] = ['product_id' => '', 'quantity' => 1, 'unit_price' => 0, 'discount_amount' => 0];
}

$shippingFees = [];
foreach ($shippingMethods as $sm) {
    $shippingFees[(string) $sm['id']] = (int) $sm['default_fee'];
}

$catalogJson = array_map(static fn(array $p): array => [
    'id' => (string) $p['id'],
    'sku' => (string) $p['sku'],
    'name' => (string) $p['name'],
    'unit' => (string) $p['unit'],
    'price_retail' => (int) $p['price_retail'],
    'price_online' => (int) $p['price_online'],
    'price_wholesale' => (int) $p['price_wholesale'],
    'stock_qty' => (int) $p['stock_qty'],
], $initialProducts);

$initCustomer = $preCustomer ? [
    'id' => (int) $preCustomer['id'],
    'full_name' => (string) $preCustomer['full_name'],
    'company_name' => (string) ($preCustomer['company_name'] ?? ''),
    'customer_type' => (string) $preCustomer['customer_type'],
    'channel' => (string) ($preCustomer['channel'] ?? 'in_person'),
    'phone' => (string) ($preCustomer['phone'] ?? ''),
    'default_shipping_method_id' => $preCustomer['default_shipping_method_id'] ?? '',
] : null;
?>
<div class="space-y-5 max-w-5xl" x-data="{
  isEdit: <?= $isEdit ? 'true' : 'false' ?>,
  customer: <?= e(json_encode($initCustomer, JSON_UNESCAPED_UNICODE)) ?>,
  custQuery: <?= e(json_encode($initCustomer ? $initCustomer['full_name'] : '', JSON_UNESCAPED_UNICODE)) ?>,
  custResults: [],
  custOpen: false,
  docType: <?= e(json_encode($isEdit ? 'proforma' : old('doc_type', 'invoice'))) ?>,
  channel: <?= e(json_encode(old('channel', $isEdit ? $invoice['channel'] : ($initCustomer['channel'] ?? 'in_person')))) ?>,
  shippingMethodId: <?= e(json_encode((string) old('shipping_method_id', $isEdit ? ($invoice['shipping_method_id'] ?? '') : ($initCustomer['default_shipping_method_id'] ?? '')))) ?>,
  shippingFee: <?= (int) old('shipping_fee', $isEdit ? (int) $invoice['shipping_fee'] : 0) ?>,
  discountAmount: <?= (int) old('discount_amount', $isEdit ? (int) $invoice['discount_amount'] : 0) ?>,
  taxPercent: <?= (float) old('tax_percent', $isEdit ? (float) $invoice['tax_percent'] : 0) ?>,
  paidAmount: <?= (int) old('paid_amount', 0) ?>,
  rows: <?= e(json_encode($seedItems)) ?>,
  catalog: <?= e(json_encode($catalogJson, JSON_UNESCAPED_UNICODE)) ?>,
  shipFees: <?= e(json_encode($shippingFees)) ?>,
  timer: null,
  get isOrg() { return this.customer && this.customer.customer_type === 'organization'; },
  priceFor(p) {
    if (!p) return 0;
    if (this.channel === 'online' && p.price_online > 0) return p.price_online;
    if (this.channel === 'b2b' && p.price_wholesale > 0) return p.price_wholesale;
    return p.price_retail;
  },
  onProductSelect(row) {
    const p = this.catalog.find(x => x.id === String(row.product_id));
    if (p) row.unit_price = this.priceFor(p);
  },
  onShippingChange() {
    if (this.shippingMethodId && this.shipFees[this.shippingMethodId] !== undefined) {
      this.shippingFee = this.shipFees[this.shippingMethodId];
    }
  },
  addRow() { this.rows.push({ product_id: '', quantity: 1, unit_price: 0, discount_amount: 0 }); },
  removeRow(i) { if (this.rows.length > 1) this.rows.splice(i, 1); },
  lineTotal(r) { return Math.max(0, (Number(r.quantity || 0) * Number(r.unit_price || 0)) - Number(r.discount_amount || 0)); },
  get subtotal() { return this.rows.reduce((s, r) => s + this.lineTotal(r), 0); },
  get taxable() { return Math.max(0, this.subtotal - Number(this.discountAmount || 0)); },
  get taxAmount() { return this.isOrg ? Math.round(this.taxable * (Number(this.taxPercent || 0) / 100)) : 0; },
  get grandTotal() { return this.taxable + this.taxAmount + Number(this.shippingFee || 0); },
  fmt(n) { return (Math.round(Number(n) || 0)).toLocaleString('fa-IR'); },
  searchCustomers() {
    clearTimeout(this.timer);
    this.timer = setTimeout(async () => {
      const res = await fetch('<?= e(url('/api/v1/customers/search')) ?>?q=' + encodeURIComponent(this.custQuery));
      if (!res.ok) return;
      const json = await res.json();
      if (json.ok) { this.custResults = json.data.items; this.custOpen = true; }
    }, 250);
  },
  pickCustomer(c) {
    this.customer = c;
    this.custQuery = c.company_name ? (c.company_name + ' (' + c.full_name + ')') : c.full_name;
    this.channel = c.channel || 'in_person';
    if (c.customer_type !== 'organization') this.taxPercent = 0;
    if (c.default_shipping_method_id) {
      this.shippingMethodId = String(c.default_shipping_method_id);
      this.onShippingChange();
    }
    this.custOpen = false;
  }
}">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink"><?= $isEdit ? 'ویرایش پیش‌فاکتور ' . e($invoice['invoice_number']) : 'صدور فاکتور / پیش‌فاکتور جدید' ?></h1>
      <p class="text-xs text-ink-muted mt-1">مبالغ نهایی، مالیات و کسر موجودی به‌صورت دقیق و اتمیک در سرور محاسبه و ثبت می‌شوند.</p>
    </div>
    <a href="<?= e($isEdit ? url('/invoices/' . (int) $invoice['id']) : url('/invoices')) ?>" class="btn-secondary">بازگشت</a>
  </div>

  <form method="post" action="<?= e($action) ?>" class="space-y-5">
    <?= csrf_field() ?>

    <!-- Customer & Doc Header -->
    <div class="card card-body space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="relative md:col-span-1">
          <label class="label" for="cust_search">مشتری *</label>
          <input type="hidden" name="customer_id" :value="customer ? customer.id : ''">
          <input
            id="cust_search"
            type="text"
            x-model="custQuery"
            @input="!isEdit && searchCustomers()"
            @focus="!isEdit && custResults.length === 0 && searchCustomers()"
            :readonly="isEdit"
            autocomplete="off"
            placeholder="جستجوی نام، شرکت یا موبایل..."
            class="input <?= has_error('customer_id') ? 'input-error' : '' ?>"
          >
          <div x-show="custOpen && !isEdit" @click.outside="custOpen = false" x-cloak class="absolute z-30 mt-1 w-full rounded-xl border border-line bg-surface shadow-lg max-h-56 overflow-y-auto">
            <template x-if="custResults.length === 0">
              <div class="p-3 text-xs text-ink-muted text-center">مشتری یافت نشد.</div>
            </template>
            <template x-for="c in custResults" :key="c.id">
              <button type="button" @click="pickCustomer(c)" class="w-full text-right px-3 py-2 hover:bg-surface-muted text-xs border-b border-line last:border-0">
                <div class="font-semibold text-ink" x-text="c.company_name ? (c.company_name + ' — ' + c.full_name) : c.full_name"></div>
                <div class="text-[11px] text-ink-muted flex justify-between mt-0.5">
                  <span x-text="c.customer_type === 'organization' ? 'سازمانی' : 'حقیقی'"></span>
                  <span dir="ltr" x-text="c.phone"></span>
                </div>
              </button>
            </template>
          </div>
          <template x-if="customer">
            <div class="text-[11px] text-primary mt-1 font-medium" x-text="isOrg ? 'مشتری سازمانی (امکان ثبت مالیات دستی فعال)' : 'مشتری حقیقی (مالیات ۰٪)'"></div>
          </template>
          <?= field_error('customer_id') ?>
        </div>

        <div>
          <label class="label" for="doc_type">نوع سند</label>
          <select id="doc_type" name="doc_type" x-model="docType" :disabled="isEdit" class="select">
            <option value="invoice">فاکتور قطعی (کسر فوری موجودی)</option>
            <option value="proforma">پیش‌فاکتور پیش‌نویس (بدون کسر موجودی)</option>
          </select>
        </div>

        <div>
          <label class="label" for="channel">کانال فروش</label>
          <select id="channel" name="channel" x-model="channel" class="select">
            <?php foreach ($channels as $k => $lbl): ?>
              <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <!-- Line Items -->
    <div class="card overflow-hidden">
      <div class="card-header flex items-center justify-between">
        <h2 class="font-bold text-sm text-ink">ردیف‌های کالا</h2>
        <button type="button" @click="addRow()" class="btn-secondary text-xs py-1.5 px-3">
          <?= icon('plus', 'w-3.5 h-3.5') ?>
          <span>افزودن ردیف</span>
        </button>
      </div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th class="min-w-[240px]">محصول</th>
              <th class="w-24">تعداد</th>
              <th class="w-40">قیمت واحد (<?= e($unitLabel) ?>)</th>
              <th class="w-36">تخفیف ردیف</th>
              <th class="w-36">جمع ردیف</th>
              <th class="w-12"></th>
            </tr>
          </thead>
          <tbody>
            <template x-for="(row, idx) in rows" :key="idx">
              <tr>
                <td>
                  <select :name="'items[' + idx + '][product_id]'" x-model="row.product_id" @change="onProductSelect(row)" required class="select text-xs">
                    <option value="">انتخاب محصول...</option>
                    <template x-for="p in catalog" :key="p.id">
                      <option :value="p.id" x-text="p.name + ' [' + p.sku + '] — موجودی: ' + p.stock_qty"></option>
                    </template>
                  </select>
                </td>
                <td>
                  <input type="number" min="1" dir="ltr" :name="'items[' + idx + '][quantity]'" x-model.number="row.quantity" required class="input text-xs text-center num">
                </td>
                <td>
                  <input type="number" min="0" dir="ltr" :name="'items[' + idx + '][unit_price]'" x-model.number="row.unit_price" required class="input text-xs num">
                </td>
                <td>
                  <input type="number" min="0" dir="ltr" :name="'items[' + idx + '][discount_amount]'" x-model.number="row.discount_amount" class="input text-xs num">
                </td>
                <td class="num text-xs font-bold text-ink" x-text="fmt(lineTotal(row))"></td>
                <td>
                  <button type="button" @click="removeRow(idx)" x-show="rows.length > 1" class="btn-ghost p-1.5 text-rose-600" aria-label="حذف ردیف">
                    <?= icon('trash', 'w-4 h-4') ?>
                  </button>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <?= field_error('items') ?>
    </div>

    <!-- Shipping, Notes & Totals -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
      <div class="card card-body space-y-4">
        <h2 class="font-bold text-sm text-ink border-b border-line pb-2">ارسال و توضیحات</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="label" for="shipping_method_id">روش ارسال</label>
            <select id="shipping_method_id" name="shipping_method_id" x-model="shippingMethodId" @change="onShippingChange()" class="select">
              <option value="">انتخاب نشده</option>
              <?php foreach ($shippingMethods as $sm): ?>
                <option value="<?= e((string) $sm['id']) ?>"><?= e($sm['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="label" for="shipping_fee">هزینه ارسال (<?= e($unitLabel) ?>)</label>
            <input id="shipping_fee" name="shipping_fee" type="number" min="0" dir="ltr" x-model.number="shippingFee" class="input num">
          </div>
        </div>
        <div>
          <label class="label" for="notes">توضیحات فاکتور (اختیاری)</label>
          <textarea id="notes" name="notes" rows="3" class="textarea" placeholder="توضیحات چاپ‌شونده روی فاکتور..."><?= e(old('notes', $invoice['notes'] ?? '')) ?></textarea>
        </div>
      </div>

      <div class="card card-body space-y-3 text-sm">
        <h2 class="font-bold text-sm text-ink border-b border-line pb-2">جمع‌بندی مالی</h2>
        <div class="flex justify-between text-xs"><span class="text-ink-muted">جمع کل کالاها:</span><span class="font-semibold num" x-text="fmt(subtotal) + ' <?= e($unitLabel) ?>'"></span></div>

        <div class="flex items-center justify-between gap-3">
          <label class="text-xs text-ink-muted" for="discount_amount">تخفیف کل فاکتور:</label>
          <input id="discount_amount" name="discount_amount" type="number" min="0" dir="ltr" x-model.number="discountAmount" class="input w-40 text-xs num py-1.5">
        </div>
        <?= field_error('discount_amount') ?>

        <div x-show="isOrg" x-cloak class="flex items-center justify-between gap-3 rounded-xl bg-primary-soft/50 border border-primary/30 px-3 py-2">
          <label class="text-xs font-medium text-ink" for="tax_percent">مالیات سازمانی (٪):</label>
          <div class="flex items-center gap-2">
            <input id="tax_percent" name="tax_percent" type="number" min="0" max="100" step="0.01" dir="ltr" :disabled="!isOrg" x-model.number="taxPercent" class="input w-24 text-xs text-center num py-1">
            <span class="text-xs num text-ink-muted" x-text="fmt(taxAmount)"></span>
          </div>
        </div>
        <?= field_error('tax_percent') ?>

        <div class="flex justify-between text-xs"><span class="text-ink-muted">هزینه ارسال:</span><span class="font-medium num" x-text="fmt(shippingFee) + ' <?= e($unitLabel) ?>'"></span></div>

        <div class="flex justify-between items-center pt-3 border-t border-line text-base font-bold text-ink">
          <span>مبلغ قابل پرداخت:</span>
          <span class="text-primary num" x-text="fmt(grandTotal) + ' <?= e($unitLabel) ?>'"></span>
        </div>

        <div x-show="!isEdit && docType === 'invoice'" class="flex items-center justify-between gap-3 pt-2 border-t border-line">
          <label class="text-xs text-ink-muted" for="paid_amount">مبلغ دریافت‌شده فعلی:</label>
          <input id="paid_amount" name="paid_amount" type="number" min="0" dir="ltr" x-model.number="paidAmount" class="input w-40 text-xs num py-1.5">
        </div>
        <?= field_error('paid_amount') ?>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?= e($isEdit ? url('/invoices/' . (int) $invoice['id']) : url('/invoices')) ?>" class="btn-secondary">انصراف</a>
      <button type="submit" class="btn-primary">
        <?= icon('check', 'w-4 h-4') ?>
        <span x-text="isEdit ? 'ذخیره تغییرات پیش‌فاکتور' : (docType === 'proforma' ? 'ثبت پیش‌فاکتور' : 'ثبت فاکتور قطعی')"></span>
      </button>
    </div>
  </form>
</div>

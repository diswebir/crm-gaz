<?php
use App\Core\Money;
use App\Services\CustomerService;
use App\Services\InvoiceService;

$iid = (int) $invoice['id'];
$curr = (string) $invoice['currency_code'];
$isProforma = $invoice['doc_type'] === 'proforma';
$isDraft = $invoice['status'] === 'draft';
$isCancelled = $invoice['status'] === 'cancelled';
$isFinalized = $invoice['status'] === 'finalized';
$remaining = max(0, (int) $invoice['grand_total'] - (int) $invoice['paid_amount']);
$taxPct = (float) $invoice['tax_percent'];
?>
<div class="space-y-5 max-w-5xl" x-data="{ cancelOpen: false }">
  <!-- Header -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
    <div>
      <div class="flex items-center gap-2 flex-wrap">
        <h1 class="text-xl font-bold text-ink">
          <?= $isProforma ? 'پیش‌فاکتور' : 'فاکتور فروش' ?>
          <span dir="ltr" class="font-mono text-primary"><?= e($invoice['invoice_number']) ?></span>
        </h1>
        <?php if ($isCancelled): ?>
          <span class="badge-danger">ابطال‌شده</span>
        <?php elseif ($isProforma): ?>
          <span class="badge-info">پیش‌نویس</span>
        <?php else: ?>
          <span class="badge-success">قطعی‌شده</span>
        <?php endif; ?>
      </div>
      <p class="text-xs text-ink-muted mt-1 num">
        تاریخ صدور: <?= e(jdate($invoice['issued_at'], 'Y/m/d H:i')) ?>
        · کانال: <?= e(CustomerService::channelLabel((string) $invoice['channel'])) ?>
        · فروشنده: <?= e($invoice['salesperson_name_snapshot']) ?>
      </p>
    </div>

    <div class="flex items-center flex-wrap gap-2">
      <a href="<?= e(url('/invoices')) ?>" class="btn-secondary">فهرست</a>
      <a href="<?= e(url('/invoices/' . $iid . '/print?format=a4')) ?>" target="_blank" class="btn-secondary text-xs">
        <?= icon('printer', 'w-4 h-4') ?>
        <span>چاپ A4</span>
      </a>
      <a href="<?= e(url('/invoices/' . $iid . '/print?format=thermal')) ?>" target="_blank" class="btn-secondary text-xs">
        <?= icon('printer', 'w-4 h-4') ?>
        <span>فیش حرارتی</span>
      </a>
      <a href="<?= e(url('/invoices/' . $iid . '/pdf?format=a4&download=1')) ?>" class="btn-secondary text-xs">
        <?= icon('download', 'w-4 h-4') ?>
        <span>PDF</span>
      </a>
      <?php if ($isProforma && $isDraft && $canEdit): ?>
        <a href="<?= e(url('/invoices/' . $iid . '/edit')) ?>" class="btn-secondary text-xs">ویرایش</a>
        <form method="post" action="<?= e(url('/invoices/' . $iid . '/finalize')) ?>" class="inline" onsubmit="return confirm('با تبدیل به فاکتور قطعی، موجودی انبار کسر و شماره فاکتور جدید صادر می‌شود. ادامه می‌دهید؟');">
          <?= csrf_field() ?>
          <button type="submit" class="btn-primary text-xs">تبدیل به فاکتور قطعی</button>
        </form>
      <?php endif; ?>
      <?php if (!$isCancelled && $canCancel): ?>
        <button type="button" @click="cancelOpen = true" class="btn-danger text-xs">ابطال سند</button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($isCancelled): ?>
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/60 dark:text-rose-200">
      <strong>این سند ابطال شده است</strong>
      (<?= e(jdate($invoice['cancelled_at'], 'Y/m/d H:i')) ?>) — دلیل: <?= e($invoice['cancel_reason'] ?? '—') ?>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Items & Totals -->
    <div class="lg:col-span-2 space-y-5">
      <div class="card overflow-hidden">
        <div class="card-header">
          <h2 class="font-bold text-sm text-ink">اقلام فاکتور</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="data-table">
            <thead>
              <tr>
                <th>#</th>
                <th>کد کالا</th>
                <th>شرح کالا</th>
                <th>تعداد</th>
                <th>مبلغ واحد</th>
                <th>تخفیف</th>
                <th>جمع کل</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $i => $it): ?>
                <tr>
                  <td class="num text-xs text-ink-muted"><?= e(fa($i + 1)) ?></td>
                  <td dir="ltr" class="font-mono text-xs text-ink-muted"><?= e($it['product_sku_snapshot']) ?></td>
                  <td class="text-xs font-semibold text-ink"><?= e($it['product_name_snapshot']) ?></td>
                  <td class="num text-xs"><?= e(fa((int) $it['quantity'])) ?> <?= e($it['product_unit_snapshot']) ?></td>
                  <td class="num text-xs"><?= e(money((int) $it['unit_price'], $curr, false)) ?></td>
                  <td class="num text-xs text-ink-muted"><?= (int) $it['discount_amount'] > 0 ? e(money((int) $it['discount_amount'], $curr, false)) : '—' ?></td>
                  <td class="num text-xs font-bold text-ink"><?= e(money((int) $it['line_total'], $curr)) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card card-body space-y-2 text-xs">
        <div class="flex justify-between"><span class="text-ink-muted">جمع کل کالاها:</span><span class="num font-medium"><?= e(money((int) $invoice['subtotal'], $curr)) ?></span></div>
        <?php if ((int) $invoice['discount_amount'] > 0): ?>
          <div class="flex justify-between"><span class="text-ink-muted">تخفیف کل فاکتور:</span><span class="num text-rose-600">- <?= e(money((int) $invoice['discount_amount'], $curr)) ?></span></div>
        <?php endif; ?>
        <?php if ($taxPct > 0): ?>
          <div class="flex justify-between"><span class="text-ink-muted">مالیات (<?= e(fa(rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.'))) ?>٪):</span><span class="num"><?= e(money((int) $invoice['tax_amount'], $curr)) ?></span></div>
        <?php endif; ?>
        <?php if ((int) $invoice['shipping_fee'] > 0 || !empty($invoice['shipping_method_name_snapshot'])): ?>
          <div class="flex justify-between">
            <span class="text-ink-muted">هزینه ارسال <?= !empty($invoice['shipping_method_name_snapshot']) ? '(' . e($invoice['shipping_method_name_snapshot']) . ')' : '' ?>:</span>
            <span class="num"><?= e(money((int) $invoice['shipping_fee'], $curr)) ?></span>
          </div>
        <?php endif; ?>
        <div class="flex justify-between items-center pt-2.5 border-t border-line text-sm font-bold text-ink">
          <span>مبلغ قابل پرداخت:</span>
          <span class="num text-primary"><?= e(money((int) $invoice['grand_total'], $curr)) ?></span>
        </div>
        <div class="text-[11px] text-ink-muted text-left">به حروف: <?= e(Money::toWords((int) $invoice['grand_total'], $curr)) ?></div>
        <?php if ($isFinalized): ?>
          <div class="flex justify-between pt-2 border-t border-line"><span class="text-ink-muted">مبلغ پرداخت‌شده:</span><span class="num text-emerald-600 font-semibold"><?= e(money((int) $invoice['paid_amount'], $curr)) ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">مانده:</span><span class="num font-bold <?= $remaining > 0 ? 'text-amber-600' : 'text-emerald-600' ?>"><?= e(money($remaining, $curr)) ?></span></div>
        <?php endif; ?>
      </div>

      <?php if (!empty($invoice['notes'])): ?>
        <div class="card card-body text-xs space-y-1">
          <div class="font-bold text-ink">توضیحات</div>
          <div class="text-ink-muted leading-relaxed whitespace-pre-line"><?= e($invoice['notes']) ?></div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Side column: Customer snapshot + Fulfillment -->
    <div class="space-y-5">
      <div class="card">
        <div class="card-header">
          <h2 class="font-bold text-sm text-ink">مشخصات خریدار (اسنپ‌شات)</h2>
        </div>
        <div class="card-body space-y-2 text-xs">
          <div class="font-bold text-ink text-sm">
            <?php if ($customer !== null): ?>
              <a href="<?= e(url('/customers/' . (int) $customer['id'])) ?>" class="hover:text-primary"><?= e($invoice['customer_name_snapshot']) ?></a>
            <?php else: ?>
              <?= e($invoice['customer_name_snapshot']) ?>
            <?php endif; ?>
          </div>
          <div class="text-ink-muted"><?= e(CustomerService::typeLabel((string) $invoice['customer_type_snapshot'])) ?></div>
          <div class="flex justify-between"><span class="text-ink-muted">تلفن:</span><span class="num" dir="ltr"><?= e(fa($invoice['customer_phone_snapshot'])) ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">روش ارسال:</span><span><?= e($invoice['shipping_method_name_snapshot'] ?: '—') ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">کد رهگیری:</span><span class="font-mono num" dir="ltr"><?= e($invoice['tracking_code'] ?: '—') ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">وضعیت ارسال:</span><span><?= e(InvoiceService::DELIVERY_STATUSES[$invoice['delivery_status']] ?? $invoice['delivery_status']) ?></span></div>
        </div>
      </div>

      <?php if (!$isCancelled && $canEdit): ?>
        <div class="card">
          <div class="card-header">
            <h2 class="font-bold text-sm text-ink">به‌روزرسانی پرداخت و ارسال</h2>
          </div>
          <div class="card-body">
            <form method="post" action="<?= e(url('/invoices/' . $iid . '/fulfillment')) ?>" class="space-y-3">
              <?= csrf_field() ?>
              <?php if ($isFinalized): ?>
                <div>
                  <label class="label" for="paid_amount">مبلغ پرداخت‌شده تا کنون</label>
                  <input id="paid_amount" name="paid_amount" type="number" min="0" max="<?= (int) $invoice['grand_total'] ?>" dir="ltr" value="<?= (int) $invoice['paid_amount'] ?>" class="input num">
                  <?= field_error('paid_amount') ?>
                </div>
              <?php endif; ?>
              <div>
                <label class="label" for="delivery_status">وضعیت ارسال</label>
                <select id="delivery_status" name="delivery_status" class="select">
                  <?php foreach ($deliveryStatuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $invoice['delivery_status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label class="label" for="tracking_code">کد رهگیری پستی / باربری</label>
                <input id="tracking_code" name="tracking_code" type="text" dir="ltr" value="<?= e($invoice['tracking_code'] ?? '') ?>" class="input font-mono num">
              </div>
              <button type="submit" class="btn-primary w-full text-xs">ذخیره وضعیت</button>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Cancel modal -->
  <?php if (!$isCancelled && $canCancel): ?>
    <div x-show="cancelOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="cancelOpen = false">
      <div class="card w-full max-w-md" @click.outside="cancelOpen = false">
        <div class="card-header flex items-center justify-between">
          <h3 class="font-bold text-sm text-rose-600">تأیید ابطال سند</h3>
          <button type="button" @click="cancelOpen = false" class="btn-ghost p-1"><?= icon('x', 'w-4 h-4') ?></button>
        </div>
        <form method="post" action="<?= e(url('/invoices/' . $iid . '/cancel')) ?>" class="card-body space-y-3">
          <?= csrf_field() ?>
          <p class="text-xs text-ink-muted">
            <?= $isFinalized ? 'با ابطال این فاکتور قطعی، موجودی تمام اقلام به‌صورت خودکار به انبار برگردانده می‌شود و این عملیات قابل بازگشت نیست.' : 'این پیش‌فاکتور به وضعیت ابطال‌شده تغییر خواهد یافت.' ?>
          </p>
          <div>
            <label class="label" for="cancel_reason">دلیل ابطال *</label>
            <input id="cancel_reason" name="cancel_reason" type="text" required minlength="2" maxlength="255" class="input" placeholder="مثلاً: انصراف مشتری پیش از ارسال">
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="cancelOpen = false" class="btn-secondary">انصراف</button>
            <button type="submit" class="btn-danger">تأیید ابطال</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>

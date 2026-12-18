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

      <?php if ($isFinalized && !$isCancelled): ?>
        <!-- Installments (FR-13) -->
        <div class="card">
          <div class="card-header flex items-center justify-between">
            <h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('calendar', 'w-4 h-4') ?> برنامه اقساط</h2>
            <a href="<?= e(url('/finance/receivables')) ?>" class="text-xs text-primary hover:underline">همه مطالبات</a>
          </div>
          <div class="card-body space-y-3 text-xs">
            <?php if (!empty($installmentPlan)): ?>
              <div class="flex flex-wrap gap-4 text-ink-muted num">
                <span>پیش‌پرداخت: <strong class="text-ink"><?= e(money((int) $installmentPlan['down_payment'], $curr)) ?></strong></span>
                <span>تعداد اقساط: <strong class="text-ink"><?= e(fa((int) $installmentPlan['installment_count'])) ?></strong></span>
              </div>
              <div class="overflow-x-auto">
                <table class="data-table text-xs">
                  <thead><tr><th>#</th><th>سررسید</th><th>مبلغ</th><th>وضعیت</th><th></th></tr></thead>
                  <tbody>
                    <?php foreach (($installments ?? []) as $ins): ?>
                      <tr>
                        <td class="num"><?= e(fa((int) $ins['sequence_no'])) ?></td>
                        <td class="num"><?= e(jdate($ins['due_date'] . ' 12:00:00', 'Y/m/d')) ?></td>
                        <td class="num font-semibold"><?= e(money((int) $ins['amount'], $curr, false)) ?></td>
                        <td>
                          <?php if ($ins['status'] === 'paid'): ?><span class="badge-success">پرداخت‌شده</span>
                          <?php elseif ($ins['due_date'] < gmdate('Y-m-d')): ?><span class="badge-danger">معوق</span>
                          <?php else: ?><span class="badge-warning">در انتظار</span><?php endif; ?>
                        </td>
                        <td class="text-left">
                          <?php if ($canEdit && $ins['status'] === 'pending'): ?>
                            <form method="post" action="<?= e(url('/installments/' . (int) $ins['id'] . '/pay')) ?>">
                              <?= csrf_field() ?>
                              <button type="submit" class="btn-secondary py-1 px-2 text-[11px]">ثبت پرداخت</button>
                            </form>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php elseif ($canEdit): ?>
              <form method="post" action="<?= e(url('/invoices/' . $iid . '/installments')) ?>" class="grid grid-cols-1 sm:grid-cols-4 gap-2.5 items-end">
                <?= csrf_field() ?>
                <div><label class="label">پیش‌پرداخت</label><input type="number" name="down_payment" min="0" max="<?= max(0, (int) $invoice['grand_total'] - 1) ?>" dir="ltr" value="0" class="input text-xs num"></div>
                <div><label class="label">تعداد قسط *</label><input type="number" name="installment_count" min="1" max="60" dir="ltr" value="3" required class="input text-xs num"></div>
                <div><label class="label">سررسید اول *</label><input type="text" name="first_due_date" dir="ltr" required placeholder="1405/10/15" class="input text-xs num"></div>
                <button type="submit" class="btn-secondary text-xs">ایجاد اقساط</button>
              </form>
            <?php else: ?>
              <p class="text-ink-muted">برنامه اقساطی ثبت نشده است.</p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Sayadi Checks (FR-14) -->
        <div class="card">
          <div class="card-header"><h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('credit-card', 'w-4 h-4') ?> چک‌های صیادی</h2></div>
          <div class="card-body space-y-3 text-xs">
            <?php if (!empty($checks)): ?>
              <div class="space-y-2">
                <?php foreach ($checks as $ch): ?>
                  <div class="rounded-xl border border-line p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div class="space-y-0.5">
                      <div class="font-semibold text-ink">
                        صیادی: <span dir="ltr" class="font-mono"><?= e($ch['sayadi_id']) ?></span>
                        · <span class="num"><?= e(money((int) $ch['amount'], $curr)) ?></span>
                      </div>
                      <div class="text-[11px] text-ink-muted">
                        شماره چک: <span dir="ltr" class="font-mono"><?= e($ch['check_number']) ?></span> · بانک <?= e($ch['bank_name']) ?> · سررسید <span class="num"><?= e(jdate($ch['due_date'] . ' 12:00:00', 'Y/m/d')) ?></span>
                        <?php if (!empty($ch['image_filename'])): ?>
                          · <a href="<?= e(url('/checks/' . (int) $ch['id'] . '/image')) ?>" target="_blank" class="text-primary hover:underline">مشاهده تصویر</a>
                        <?php endif; ?>
                      </div>
                    </div>
                    <?php if ($canEdit): ?>
                      <div class="flex items-center gap-1.5">
                        <form method="post" action="<?= e(url('/checks/' . (int) $ch['id'] . '/status')) ?>" class="flex items-center gap-1">
                          <?= csrf_field() ?>
                          <select name="status" class="select py-1 px-2 text-[11px]">
                            <?php foreach (($checkStatuses ?? []) as $sk => $sl): ?>
                              <option value="<?= e($sk) ?>" <?= $ch['status'] === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="btn-secondary py-1 px-2 text-[11px]">تغییر</button>
                        </form>
                        <form method="post" action="<?= e(url('/checks/' . (int) $ch['id'] . '/delete')) ?>" onsubmit="return confirm('حذف این چک؟');">
                          <?= csrf_field() ?>
                          <button type="submit" class="btn-ghost p-1 text-rose-600"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                        </form>
                      </div>
                    <?php else: ?>
                      <span class="badge-neutral"><?= e($checkStatuses[$ch['status']] ?? $ch['status']) ?></span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if ($canEdit): ?>
              <form method="post" action="<?= e(url('/invoices/' . $iid . '/checks')) ?>" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-3 border-t border-line">
                <?= csrf_field() ?>
                <input name="check_number" dir="ltr" required placeholder="شماره چک *" class="input text-xs font-mono">
                <input name="sayadi_id" dir="ltr" required maxlength="16" placeholder="شناسه صیادی ۱۶ رقمی *" class="input text-xs font-mono">
                <input name="bank_name" required placeholder="نام بانک *" class="input text-xs">
                <input name="amount" type="number" min="1" dir="ltr" required placeholder="مبلغ *" class="input text-xs num">
                <input name="due_date" dir="ltr" required placeholder="سررسید 1405/11/01 *" class="input text-xs num">
                <input name="image" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input text-[11px] py-1.5">
                <div class="sm:col-span-3 flex justify-end"><button type="submit" class="btn-secondary text-xs">ثبت چک صیادی</button></div>
              </form>
            <?php endif; ?>
          </div>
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

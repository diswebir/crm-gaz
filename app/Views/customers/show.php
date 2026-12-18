<?php
use App\Services\CustomerService;

$cid = (int) $customer['id'];
$curr = (string) ($currencyCode ?? 'IRT');
$meId = (int) ($currentUser['id'] ?? 0);
$isOrg = $customer['customer_type'] === 'organization';
$initial = mb_substr((string) ($isOrg && !empty($customer['company_name']) ? $customer['company_name'] : $customer['full_name']), 0, 1);

$statusBadge = static function (string $docType, string $status): array {
    if ($status === 'cancelled') {
        return ['ابطال‌شده', 'badge-danger'];
    }
    if ($docType === 'proforma') {
        return ['پیش‌فاکتور', 'badge-info'];
    }
    return ['فاکتور قطعی', 'badge-success'];
};
$payBadge = static fn(string $ps): array => match ($ps) {
    'paid' => ['تسویه‌شده', 'badge-success'],
    'partial' => ['پرداخت جزئی', 'badge-warning'],
    default => ['پرداخت‌نشده', 'badge-neutral'],
};
?>
<div class="space-y-5" x-data="{ transferOpen: false }">
  <!-- Header -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
    <div class="flex items-center gap-3.5 min-w-0">
      <div class="w-14 h-14 rounded-2xl bg-primary text-primary-fg flex items-center justify-center text-xl font-bold shrink-0 shadow-soft">
        <?= $isOrg ? icon('building', 'w-7 h-7') : e($initial) ?>
      </div>
      <div class="min-w-0">
        <div class="flex items-center gap-2 flex-wrap">
          <h1 class="text-xl font-bold text-ink truncate"><?= e($customer['full_name']) ?></h1>
          <span class="<?= $isOrg ? 'badge-primary' : 'badge-neutral' ?>"><?= e(CustomerService::typeLabel((string) $customer['customer_type'])) ?></span>
          <span class="badge-info"><?= e(CustomerService::channelLabel((string) $customer['channel'])) ?></span>
        </div>
        <?php if (!empty($customer['company_name'])): ?>
          <div class="text-xs text-ink-muted mt-0.5 truncate"><?= e($customer['company_name']) ?></div>
        <?php endif; ?>
        <div class="text-xs text-ink-muted mt-0.5">کارشناس مسئول: <strong class="text-ink"><?= e($customer['assignee_name'] ?? '—') ?></strong></div>
      </div>
    </div>

    <div class="flex items-center flex-wrap gap-2">
      <a href="<?= e(url('/customers')) ?>" class="btn-secondary">فهرست</a>
      <?php if ($canEdit): ?>
        <a href="<?= e(url('/customers/' . $cid . '/edit')) ?>" class="btn-secondary">
          <?= icon('edit', 'w-4 h-4') ?>
          <span>ویرایش</span>
        </a>
      <?php endif; ?>
      <?php if ($canTransfer && !empty($staffList)): ?>
        <button type="button" @click="transferOpen = true" class="btn-secondary">
          <?= icon('swap', 'w-4 h-4') ?>
          <span>انتقال مشتری</span>
        </button>
      <?php endif; ?>
      <?php if ($canCreateInvoice): ?>
        <a href="<?= e(url('/invoices/create?customer_id=' . $cid)) ?>" class="btn-primary">
          <?= icon('plus', 'w-4 h-4') ?>
          <span>ثبت فاکتور جدید</span>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- 4 KPI cards -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">مجموع خرید (LTV)</div>
      <div class="text-lg font-bold text-ink num mt-1"><?= e(money($stats['total_spend'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num">میانگین سبد: <?= e(money($stats['avg_order_value'], $curr)) ?></div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">تعداد سفارش قطعی</div>
      <div class="text-2xl font-bold text-ink num mt-1"><?= e(fa($stats['order_count'])) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num">
        آخرین خرید: <?= $stats['last_purchase_at'] ? e(jdate($stats['last_purchase_at'], 'Y/m/d')) : '—' ?>
      </div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">مانده تسویه‌نشده</div>
      <div class="text-lg font-bold num mt-1 <?= $stats['unpaid_balance'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' ?>">
        <?= e(money($stats['unpaid_balance'], $curr)) ?>
      </div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">مدت عضویت</div>
      <div class="text-base font-bold text-ink mt-1 num"><?= e($stats['membership_duration']) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num">ثبت: <?= e(jdate($customer['created_at'], 'Y/m/d')) ?></div>
    </div>
  </div>

  <!-- 2-column layout -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Primary column: Invoices + Notes -->
    <div class="lg:col-span-2 space-y-5">
      <!-- Invoices -->
      <div class="card overflow-hidden">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink">تاریخچه فاکتورها و پیش‌فاکتورها</h2>
          <span class="text-xs text-ink-muted num"><?= e(fa($invoices['total'])) ?> سند</span>
        </div>
        <div class="overflow-x-auto">
          <table class="data-table">
            <thead>
              <tr>
                <th>شماره سند</th>
                <th>تاریخ صدور</th>
                <th>وضعیت</th>
                <th>پرداخت</th>
                <th>مبلغ کل</th>
                <th>فروشنده صادرکننده</th>
                <th class="text-left">مشاهده</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($invoices['items'])): ?>
                <tr>
                  <td colspan="7" class="text-center py-8 text-xs text-ink-muted">هنوز هیچ فاکتور یا پیش‌فاکتوری برای این مشتری ثبت نشده است.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($invoices['items'] as $inv): ?>
                  <?php
                  [$sLabel, $sClass] = $statusBadge((string) $inv['doc_type'], (string) $inv['status']);
                  [$pLabel, $pClass] = $payBadge((string) $inv['payment_status']);
                  ?>
                  <tr>
                    <td dir="ltr" class="font-mono text-xs font-semibold text-ink"><?= e($inv['invoice_number']) ?></td>
                    <td class="num text-xs text-ink-muted"><?= e(jdate($inv['issued_at'], 'Y/m/d')) ?></td>
                    <td><span class="<?= e($sClass) ?>"><?= e($sLabel) ?></span></td>
                    <td>
                      <?php if ($inv['doc_type'] === 'invoice' && $inv['status'] === 'finalized'): ?>
                        <span class="<?= e($pClass) ?>"><?= e($pLabel) ?></span>
                      <?php else: ?>
                        <span class="text-xs text-ink-muted">—</span>
                      <?php endif; ?>
                    </td>
                    <td class="num text-xs font-semibold text-ink"><?= e(money((int) $inv['grand_total'], (string) $inv['currency_code'])) ?></td>
                    <td class="text-xs text-ink-muted"><?= e($inv['salesperson_name_snapshot']) ?></td>
                    <td class="text-left">
                      <a href="<?= e(url('/invoices/' . (int) $inv['id'])) ?>" class="btn-ghost px-2 py-1 text-xs">باز کردن</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($invoices['last_page'] > 1): ?>
          <div class="flex items-center justify-between px-5 py-3 border-t border-line text-xs text-ink-muted">
            <span class="num">صفحه <?= e(fa($invoices['page'])) ?> از <?= e(fa($invoices['last_page'])) ?></span>
            <div class="flex gap-1.5">
              <?php if ($invoices['page'] > 1): ?>
                <a href="<?= e(url('/customers/' . $cid . '?inv_page=' . ($invoices['page'] - 1))) ?>" class="btn-secondary btn-sm">قبلی</a>
              <?php endif; ?>
              <?php if ($invoices['page'] < $invoices['last_page']): ?>
                <a href="<?= e(url('/customers/' . $cid . '?inv_page=' . ($invoices['page'] + 1))) ?>" class="btn-secondary btn-sm">بعدی</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- Notes & interactions -->
      <div id="notes" class="card">
        <div class="card-header">
          <h2 class="font-bold text-sm text-ink">یادداشت‌ها و تعاملات</h2>
        </div>
        <div class="card-body space-y-4">
          <form method="post" action="<?= e(url('/customers/' . $cid . '/notes')) ?>" class="space-y-2.5">
            <?= csrf_field() ?>
            <textarea name="body" rows="3" required class="textarea <?= has_error('body') ? 'input-error' : '' ?>" placeholder="خلاصه تماس، درخواست نمونه، سلیقه مشتری یا نکته مهم را ثبت کنید..."><?= e(old('body')) ?></textarea>
            <?= field_error('body') ?>
            <div class="flex justify-end">
              <button type="submit" class="btn-primary text-xs py-2 px-4">ثبت یادداشت</button>
            </div>
          </form>

          <div class="divide-y divide-line border-t border-line">
            <?php if (empty($notes)): ?>
              <p class="py-6 text-center text-xs text-ink-muted">هنوز یادداشتی برای این مشتری ثبت نشده است.</p>
            <?php else: ?>
              <?php foreach ($notes as $note): ?>
                <?php $canDelNote = $isAdminOrManager || ($note['author_user_id'] !== null && (int) $note['author_user_id'] === $meId); ?>
                <div class="py-3.5 space-y-1.5">
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2">
                      <span class="font-semibold text-ink"><?= e($note['author_name_snapshot']) ?></span>
                      <span class="text-ink-muted num"><?= e(jdate($note['created_at'], 'Y/m/d H:i')) ?></span>
                    </div>
                    <?php if ($canDelNote): ?>
                      <form method="post" action="<?= e(url('/customers/' . $cid . '/notes/' . (int) $note['id'] . '/delete')) ?>" onsubmit="return confirm('این یادداشت حذف شود؟');">
                        <?= csrf_field() ?>
                        <button type="submit" class="text-[11px] text-rose-600 dark:text-rose-400 hover:underline">حذف</button>
                      </form>
                    <?php endif; ?>
                  </div>
                  <div class="text-sm text-ink leading-relaxed whitespace-pre-line"><?= e($note['body']) ?></div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- Side column: Identity & Contact card -->
    <div class="space-y-5">
      <div class="card">
        <div class="card-header">
          <h2 class="font-bold text-sm text-ink">اطلاعات هویتی و تماس</h2>
        </div>
        <div class="card-body space-y-2.5 text-xs">
          <div class="flex justify-between gap-2"><span class="text-ink-muted">شماره تماس اصلی:</span><span class="font-semibold text-ink num" dir="ltr"><?= e(fa($customer['phone'])) ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-ink-muted">شماره تماس دوم:</span><span class="font-medium text-ink num" dir="ltr"><?= e(!empty($customer['secondary_phone']) ? fa($customer['secondary_phone']) : '—') ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-ink-muted"><?= $isOrg ? 'شناسه ملی:' : 'کد ملی:' ?></span><span class="font-medium text-ink num" dir="ltr"><?= e(!empty($customer['national_id']) ? fa($customer['national_id']) : '—') ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-ink-muted">تاریخ تولد:</span><span class="font-medium text-ink num"><?= !empty($customer['birth_date']) ? e(jdate($customer['birth_date'], 'Y/m/d')) : '—' ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-ink-muted">ایمیل:</span><span class="font-medium text-ink truncate" dir="ltr"><?= e($customer['email'] ?: '—') ?></span></div>
          <div class="flex justify-between gap-2 pt-2 border-t border-line"><span class="text-ink-muted">استان / شهر:</span><span class="font-medium text-ink"><?= e(trim(($customer['province'] ?? '') . ($customer['province'] && $customer['city'] ? ' — ' : '') . ($customer['city'] ?? '')) ?: '—') ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-ink-muted">کد پستی:</span><span class="font-medium text-ink num" dir="ltr"><?= e(!empty($customer['postal_code']) ? fa($customer['postal_code']) : '—') ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-ink-muted">ارسال پیش‌فرض:</span><span class="font-medium text-ink"><?= e($customer['shipping_method_name'] ?: '—') ?></span></div>
          <?php if (!empty($customer['address'])): ?>
            <div class="pt-2 border-t border-line">
              <div class="text-ink-muted mb-1">نشانی:</div>
              <div class="text-ink leading-relaxed"><?= nl2br(e($customer['address'])) ?></div>
            </div>
          <?php endif; ?>
          <?php if (!empty($customer['notes_summary'])): ?>
            <div class="pt-2 border-t border-line">
              <div class="text-ink-muted mb-1">خلاصه یادداشت:</div>
              <div class="text-ink leading-relaxed"><?= nl2br(e($customer['notes_summary'])) ?></div>
            </div>
          <?php endif; ?>
          <?php if (!empty($customer['loyalty_tier_name']) || !empty($loyaltyProgress['next'])): ?>
            <div class="pt-2 border-t border-line space-y-1.5">
              <div class="flex items-center justify-between">
                <span class="text-ink-muted">سطح وفاداری:</span>
                <?php if (!empty($customer['loyalty_tier_name'])): ?>
                  <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold text-white" style="background-color: <?= e($customer['loyalty_tier_color'] ?: '#64748b') ?>">
                    <?= e($customer['loyalty_tier_name']) ?>
                  </span>
                <?php else: ?>
                  <span class="text-ink-muted">عضو جدید</span>
                <?php endif; ?>
              </div>
              <?php if (!empty($loyaltyProgress)): ?>
                <div class="h-1.5 rounded-full bg-surface-muted overflow-hidden">
                  <div class="h-full bg-primary rounded-full" style="width: <?= (int) $loyaltyProgress['percent'] ?>%"></div>
                </div>
                <?php if (!empty($loyaltyProgress['next'])): ?>
                  <?php $rem = max(0, (int) $loyaltyProgress['next']['min_spend'] - (int) $loyaltyProgress['spend']); ?>
                  <div class="text-[10px] text-ink-muted num">
                    تا سطح «<?= e($loyaltyProgress['next']['name_fa']) ?>»: <?= e(money($rem, (string) ($currencyCode ?? 'IRT'))) ?> (<?= e(fa((int) $loyaltyProgress['percent'])) ?>٪)
                  </div>
                <?php else: ?>
                  <div class="text-[10px] text-emerald-600">بالاترین سطح وفاداری کسب شده است.</div>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Tags (ENH-04) -->
      <div class="card">
        <div class="card-header"><h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('tag', 'w-4 h-4') ?> برچسب‌ها</h2></div>
        <div class="card-body space-y-3 text-xs">
          <?php $attachedIds = array_map(static fn(array $t): int => (int) $t['id'], $customerTags ?? []); ?>
          <?php if ($canEdit && !empty($allTags)): ?>
            <form method="post" action="<?= e(url('/customers/' . $cid . '/tags')) ?>" class="space-y-2.5">
              <?= csrf_field() ?>
              <div class="flex flex-wrap gap-2">
                <?php foreach ($allTags as $tg): ?>
                  <label class="inline-flex items-center gap-1.5 rounded-full border border-line px-2.5 py-1 cursor-pointer hover:bg-surface-muted">
                    <input type="checkbox" name="tag_ids[]" value="<?= (int) $tg['id'] ?>" <?= in_array((int) $tg['id'], $attachedIds, true) ? 'checked' : '' ?>>
                    <span class="w-2 h-2 rounded-full" style="background: <?= e($tg['color_hex']) ?>"></span>
                    <span><?= e($tg['name_fa']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <button type="submit" class="btn-secondary w-full py-1.5 text-xs">ذخیره برچسب‌ها</button>
            </form>
          <?php else: ?>
            <div class="flex flex-wrap gap-1.5">
              <?php foreach (($customerTags ?? []) as $tg): ?>
                <span class="badge-neutral"><?= e($tg['name_fa']) ?></span>
              <?php endforeach; ?>
              <?php if (empty($customerTags)): ?><span class="text-ink-muted">بدون برچسب</span><?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Follow-ups (ENH-08) -->
      <div class="card">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('clock', 'w-4 h-4') ?> پیگیری‌ها</h2>
          <a href="<?= e(url('/followups')) ?>" class="text-xs text-primary hover:underline">همه</a>
        </div>
        <div class="card-body space-y-3 text-xs">
          <?php if (!empty($followups)): ?>
            <div class="space-y-2">
              <?php foreach ($followups as $fu): ?>
                <div class="rounded-xl border border-line p-2.5 space-y-1">
                  <div class="flex items-center justify-between gap-2">
                    <span class="font-semibold text-ink"><?= e($fu['title']) ?></span>
                    <span class="<?= $fu['status'] === 'done' ? 'badge-success' : 'badge-warning' ?> text-[10px]">
                      <?= $fu['status'] === 'done' ? 'انجام شد' : 'در انتظار' ?>
                    </span>
                  </div>
                  <div class="text-[11px] text-ink-muted num"><?= e(jdate($fu['due_at'], 'Y/m/d H:i')) ?></div>
                  <?php if ($fu['status'] === 'pending'): ?>
                    <form method="post" action="<?= e(url('/followups/' . (int) $fu['id'] . '/complete')) ?>" class="pt-1">
                      <?= csrf_field() ?>
                      <input type="hidden" name="return_to" value="/customers/<?= $cid ?>">
                      <button type="submit" class="btn-secondary py-0.5 px-2 text-[10px]">علامت انجام شد</button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form method="post" action="<?= e(url('/customers/' . $cid . '/followups')) ?>" class="space-y-2 pt-2 border-t border-line">
            <?= csrf_field() ?>
            <input name="title" required placeholder="موضوع پیگیری (مثلاً تماس سفارش نوروز)" class="input py-1.5 text-xs">
            <div class="grid grid-cols-2 gap-2">
              <select name="followup_type" class="select py-1.5 text-xs">
                <option value="call">تماس</option><option value="meeting">جلسه</option><option value="message">پیام</option><option value="other">سایر</option>
              </select>
              <input name="due_date" dir="ltr" required placeholder="1405/10/05" class="input py-1.5 text-xs num">
            </div>
            <button type="submit" class="btn-secondary w-full py-1.5 text-xs">ثبت یادآور</button>
          </form>
        </div>
      </div>

      <?php if ($isOrg): ?>
        <!-- B2B Organization Profile & Contacts (FR-15) -->
        <div class="card">
          <div class="card-header"><h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('building', 'w-4 h-4') ?> پرونده حقوقی B2B</h2></div>
          <div class="card-body space-y-3 text-xs">
            <?php $op = $orgProfile ?? []; ?>
            <form method="post" action="<?= e(url('/customers/' . $cid . '/org-profile')) ?>" class="space-y-2">
              <?= csrf_field() ?>
              <div class="grid grid-cols-2 gap-2">
                <input name="economic_code" dir="ltr" value="<?= e($op['economic_code'] ?? '') ?>" placeholder="کد اقتصادی" class="input py-1.5 text-xs num">
                <input name="registration_number" dir="ltr" value="<?= e($op['registration_number'] ?? '') ?>" placeholder="شماره ثبت" class="input py-1.5 text-xs num">
                <input name="credit_limit" type="number" min="0" dir="ltr" value="<?= (int) ($op['credit_limit'] ?? 0) ?>" placeholder="سقف اعتبار" class="input py-1.5 text-xs num">
                <input name="custom_discount_percent" type="number" min="0" max="100" step="0.5" dir="ltr" value="<?= e((string) ($op['custom_discount_percent'] ?? '0')) ?>" placeholder="تخفیف توافقی ٪" class="input py-1.5 text-xs num">
              </div>
              <?php if ($canEdit): ?>
                <button type="submit" class="btn-secondary w-full py-1.5 text-xs">ذخیره مشخصات حقوقی</button>
              <?php endif; ?>
            </form>
            <div class="pt-2 border-t border-line space-y-2">
              <div class="font-semibold text-ink">رابطین سازمانی</div>
              <?php foreach (($orgContacts ?? []) as $oc): ?>
                <div class="flex items-center justify-between gap-2 rounded-lg bg-surface-muted/60 px-2.5 py-1.5">
                  <div>
                    <div class="font-semibold text-ink"><?= e($oc['full_name']) ?> <?php if (!empty($oc['is_primary'])): ?><span class="badge-primary text-[9px]">اصلی</span><?php endif; ?></div>
                    <div class="text-[11px] text-ink-muted"><?= e($oc['job_title'] ?: '') ?> · <span dir="ltr" class="num"><?= e(fa($oc['phone'])) ?></span></div>
                  </div>
                  <?php if ($canEdit): ?>
                    <form method="post" action="<?= e(url('/customers/' . $cid . '/contacts/' . (int) $oc['id'] . '/delete')) ?>">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-ghost p-1 text-rose-600"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
              <?php if ($canEdit): ?>
                <form method="post" action="<?= e(url('/customers/' . $cid . '/contacts')) ?>" class="grid grid-cols-2 gap-1.5">
                  <?= csrf_field() ?>
                  <input name="full_name" required placeholder="نام رابط *" class="input py-1 text-xs">
                  <input name="phone" dir="ltr" required placeholder="تماس *" class="input py-1 text-xs num">
                  <input name="job_title" placeholder="سمت (مثلاً مسئول خرید)" class="input py-1 text-xs col-span-2">
                  <button type="submit" class="btn-secondary py-1 text-xs col-span-2">افزودن رابط</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Transfer modal -->
  <?php if ($canTransfer && !empty($staffList)): ?>
    <div x-show="transferOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="transferOpen = false">
      <div class="card w-full max-w-md" @click.outside="transferOpen = false">
        <div class="card-header flex items-center justify-between">
          <h3 class="font-bold text-sm text-ink">انتقال مشتری به کارشناس دیگر</h3>
          <button type="button" @click="transferOpen = false" class="btn-ghost p-1"><?= icon('x', 'w-4 h-4') ?></button>
        </div>
        <form method="post" action="<?= e(url('/customers/transfer')) ?>" class="card-body space-y-3">
          <?= csrf_field() ?>
          <input type="hidden" name="customer_ids[]" value="<?= $cid ?>">
          <input type="hidden" name="return_to" value="/customers/<?= $cid ?>">
          <p class="text-xs text-ink-muted">فاکتورهای تاریخی این مشتری همچنان به نام فروشنده صادرکننده آن‌ها محفوظ می‌ماند.</p>
          <div>
            <label class="label" for="tr_target">کارشناس مقصد *</label>
            <select id="tr_target" name="target_user_id" required class="select">
              <?php foreach ($staffList as $s): ?>
                <option value="<?= e((string) $s['id']) ?>"><?= e($s['full_name']) ?> (<?= e($s['role_name_fa']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="label" for="tr_reason">دلیل انتقال (اختیاری)</label>
            <input id="tr_reason" name="reason" type="text" class="input" placeholder="مثلاً: مرخصی کارشناس قبلی">
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="transferOpen = false" class="btn-secondary">انصراف</button>
            <button type="submit" class="btn-primary">تأیید انتقال</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>

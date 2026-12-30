<?php
/** @var array $customer */
/** @var int $invoiceCount */
/** @var int $ltv */
/** @var string|null $lastPurchase */
/** @var array $invoices */
/** @var array $interactions */
/** @var array|null $assigned */
/** @var array|null $birthInfo */
/** @var string $membership */
/** @var array $channelLabels */
/** @var array $interactionLabels */
/** @var array $finance */
use App\Core\Csrf;
use App\Core\Rbac;
$paymentLabels = ['paid' => 'پرداخت‌شده', 'partial' => 'بخشی', 'unpaid' => 'پرداخت‌نشده'];
$editable = Rbac::can('customers.edit_own') || Rbac::can('customers.edit_all');
?>
<div class="page-head">
  <h1><?= e($customer['full_name']) ?>
    <span class="badge badge-<?= e($customer['channel']) ?>" style="vertical-align:middle"><?= e($channelLabels[$customer['channel']] ?? $customer['channel']) ?></span>
    <?php if ($customer['type'] === 'organization'): ?><span class="badge badge-b2b" style="vertical-align:middle">سازمانی</span><?php endif; ?>
  </h1>
  <div class="actions">
    <a class="btn btn-primary" href="<?= e(url('/sales/invoices/new?customer_id=' . $customer['id'])) ?>">+ فاکتور برای این مشتری</a>
    <?php if ($editable): ?><a class="btn btn-ghost" href="<?= e(url('/customers/' . $customer['id'] . '/edit')) ?>">ویرایش</a><?php endif; ?>
    <?php if (Rbac::can('customers.delete')): ?><form method="post" action="<?= e(url('/customers/' . $customer['id'] . '/delete')) ?>" style="display:inline"><?= Csrf::field() ?><button class="btn btn-danger btn-sm" type="submit" data-confirm="مشتری حذف (soft delete) شود؟ فاکتورها دست‌نخورده می‌مانند.">حذف</button></form><?php endif; ?>
  </div>
</div>

<div class="kpi-grid" style="margin-bottom:var(--space-4)">
  <div class="kpi-card"><div class="kpi-card__label">ارزش کل خرید (LTV)</div><div class="kpi-card__value"><?= fa_money($ltv) ?></div></div>
  <div class="kpi-card accent-saffron"><div class="kpi-card__label">تعداد فاکتور فعال</div><div class="kpi-card__value"><?= fa_digits($invoiceCount) ?></div></div>
  <div class="kpi-card accent-slate"><div class="kpi-card__label">آخرین خرید</div><div class="kpi-card__value" style="font-size:1.05rem"><?= $lastPurchase ? e(fa_date($lastPurchase, 'date')) : '—' ?></div></div>
  <div class="kpi-card"><div class="kpi-card__label">مدت همکاری</div><div class="kpi-card__value" style="font-size:1.05rem"><?= e($membership) ?></div></div>
</div>

<div class="card loyalty-card" style="margin-bottom:var(--space-4)">
  <div class="flex-between" style="gap:var(--space-3);flex-wrap:wrap">
    <div>
      <div class="muted small" style="margin-bottom:4px">سطح وفاداری (بر اساس مجموع خرید)</div>
      <?php if ($loyalty && $loyalty['current']): ?>
        <span class="tier-badge tier-<?= e($loyalty['current']['color']) ?>"><?= e($loyalty['current']['name_fa']) ?></span>
        <?php if ($loyalty['current']['discount_pct'] !== null): ?>
          <span class="muted small" style="margin-inline-start:8px">تخفیف لول: <?= fa_digits(rtrim(rtrim(number_format((float)$loyalty['current']['discount_pct'], 2), '0'), '.')) ?>٪</span>
        <?php endif; ?>
      <?php else: ?>
        <span class="muted">ثبت نشده</span>
      <?php endif; ?>
    </div>
    <?php if ($loyalty && $loyalty['next']): ?>
    <div style="min-width:240px;flex:1;max-width:420px">
      <div class="flex-between small muted" style="margin-bottom:4px">
        <span>پیشرفت تا «<?= e($loyalty['next']['name_fa']) ?>»</span>
        <span><?= fa_digits($loyalty['pct']) ?>٪</span>
      </div>
      <div class="progress" role="progressbar" aria-valuenow="<?= (int)$loyalty['pct'] ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= (int)$loyalty['pct'] ?>%"></i></div>
      <div class="muted small" style="margin-top:6px">تا سطح بعد: <?= fa_money($loyalty['remain_amount']) ?> یا <?= fa_digits($loyalty['remain_orders']) ?> فاکتور دیگر</div>
    </div>
    <?php elseif ($loyalty && $loyalty['current']): ?>
    <div class="badge badge-active" style="align-self:center">بالاترین سطح 🎉</div>
    <?php endif; ?>
  </div>
</div>

<?php if (\App\Core\Rbac::can('finance.manage') && (!empty($finance['installments']) || !empty($finance['checks']))): ?>
<div class="card" style="margin-bottom:var(--space-4)">
  <div class="flex-between" style="gap:var(--space-3);flex-wrap:wrap">
    <h2 class="card-title" style="margin:0">اقساط و چک‌های اخیر <span class="muted small">FR-14</span></h2>
    <div class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('/finance/installments')) ?>">همهٔ اقساط</a><a class="btn btn-ghost btn-sm" href="<?= e(url('/finance/checks')) ?>">همهٔ چک‌ها</a></div>
  </div>
  <?php if (!empty($finance['installments'])): ?>
  <div class="table-wrap" style="margin-top:10px">
    <table class="table">
      <thead><tr><th>#</th><th>مبلغ</th><th>سررسید</th><th>وضعیت</th></tr></thead>
      <tbody>
        <?php foreach ($finance['installments'] as $inst): ?>
          <tr>
            <td dir="ltr"><?= fa_digits($inst['seq']) ?>/<?= fa_digits($inst['installment_count']) ?></td>
            <td><?= fa_money((int)$inst['amount']) ?></td>
            <td><?= e(App\Support\Jalali::dateOnly($inst['due_date'])) ?></td>
            <td>
              <?php $st = $inst['status']; ?>
              <span class="badge badge-<?= $st === 'paid' ? 'paid' : ($st === 'overdue' ? 'unpaid' : 'partial') ?>"><?= $st === 'paid' ? 'تسویه‌شده' : ($st === 'overdue' ? 'دیرکرد' : 'در انتظار') ?></span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?php if (!empty($finance['checks'])): ?>
  <div class="table-wrap" style="margin-top:10px">
    <table class="table">
      <thead><tr><th>بانک</th><th>مبلغ</th><th>سررسید</th><th>وضعیت</th></tr></thead>
      <tbody>
        <?php foreach ($finance['checks'] as $chk): ?>
          <tr>
            <td><?= e($chk['bank'] ?: '—') ?><?php if (!empty($chk['sayadi_id'])): ?> <code dir="ltr" class="small"><?= e($chk['sayadi_id']) ?></code><?php endif; ?></td>
            <td><?= fa_money((int)$chk['amount']) ?></td>
            <td><?= e(App\Support\Jalali::dateOnly($chk['due_date'])) ?></td>
            <td>
              <?php $cs = $chk['status']; ?>
              <span class="badge badge-<?= $cs === 'cleared' ? 'paid' : ($cs === 'pending' ? 'partial' : 'unpaid') ?>"><?= ['pending' => 'در انتظار', 'cleared' => 'وصول‌شده', 'bounced' => 'برگشتی', 'returned' => 'مرجوع'][$cs] ?? e($cs) ?></span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($customer['type'] === 'organization'): ?>
<div class="card" style="margin-bottom:var(--space-4)">
  <h2 class="card-title">اطلاعات سازمانی (B2B)</h2>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
    <div><div class="muted small">شناسه ملی</div><code dir="ltr"><?= e($customer['national_id'] ?? '—') ?></code></div>
    <div><div class="muted small">کد اقتصادی</div><code dir="ltr"><?= e($customer['economic_code'] ?? '—') ?></code></div>
    <div><div class="muted small">شماره ثبت</div><code dir="ltr"><?= e($customer['registration_no'] ?? '—') ?></code></div>
    <div><div class="muted small">ایمیل سازمانی</div><code dir="ltr"><?= e($customer['org_email'] ?? '—') ?></code></div>
  </div>
  <?php $creditLimit = (int)($customer['credit_limit'] ?? 0); ?>
  <?php if ($creditLimit > 0): $pct = (int)min(100, floor($creditOutstanding / max(1, $creditLimit) * 100)); $over = $creditOutstanding > $creditLimit; ?>
    <div style="margin-top:12px">
      <div class="flex-between small" style="margin-bottom:4px">
        <span class="muted">مصرف‌شده از سقف اعتبار</span>
        <span><b><?= fa_money($creditOutstanding) ?></b> از <?= fa_money($creditLimit) ?></span>
      </div>
      <div class="progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $pct ?>%;<?= $over ? 'background:var(--color-danger)' : '' ?>"></i></div>
      <?php if ($over): ?><p class="small" style="color:var(--color-danger);margin:6px 0 0;font-weight:700">⚠ سازمان از سقف اعتبار عبور کرده است؛ فروش جدید با تأیید مدیر امکان‌پذیر است.</p><?php endif; ?>
    </div>
  <?php else: ?>
    <p class="muted small" style="margin:10px 0 0">سقف اعتبار تعریف نشده (نامحدود).</p>
  <?php endif; ?>
  <?php if (!empty($contactPersons)): ?>
    <h3 class="small" style="margin:14px 0 6px;font-weight:800">اشخاص مجاز</h3>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>نام</th><th>سمت</th><th>موبایل</th></tr></thead>
        <tbody>
          <?php foreach ($contactPersons as $cp): ?>
            <tr><td><?= e($cp['name'] ?? '') ?></td><td><?= e($cp['role'] ?? '') ?></td><td dir="ltr"><?= fa_digits(e($cp['phone'] ?? '')) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="dashboard-columns">
  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">مشخصات تماس</h2>
      <div class="form-grid" style="margin-top:8px">
        <div><div class="muted small">موبایل</div><div dir="ltr" style="text-align:right"><a href="tel:<?= e($customer['phone']) ?>"><b><?= fa_digits(e($customer['phone'])) ?></b></a></div></div>
        <?php if (!empty($customer['phone2'])): ?><div><div class="muted small">موبایل دوم</div><div dir="ltr" style="text-align:right"><?= fa_digits(e($customer['phone2'])) ?></div></div><?php endif; ?>
        <div><div class="muted small">کد ملی</div><div dir="ltr" style="text-align:right"><?= e($customer['national_id'] ?: '—') ?></div></div>
        <div><div class="muted small">شهر</div><div><?= e($customer['city'] ?: '—') ?></div></div>
        <div class="span-2"><div class="muted small">آدرس</div><div><?= e($customer['address'] ?: '—') ?></div></div>
        <?php if ($birthInfo): ?><div><div class="muted small">تاریخ تولد</div><div><?= e($birthInfo['jalali']) ?> <span class="muted small">(<?= fa_digits($birthInfo['age']) ?> ساله)</span></div></div><?php endif; ?>
        <div><div class="muted small">فروشندهٔ اختصاص‌داده</div><div><?= e($assigned['full_name'] ?? '—') ?></div></div>
        <?php if (!empty($customer['shipping_pref'])): ?><div><div class="muted small">روش ارسال ترجیحی</div><div><?= e($customer['shipping_pref']) ?></div></div><?php endif; ?>
        <?php if (!empty($customer['notes'])): ?><div class="span-2"><div class="muted small">یادداشت</div><div><?= e($customer['notes']) ?></div></div><?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2 class="card-title">فاکتورهای اخیر</h2>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>شماره</th><th>مبلغ</th><th>پرداخت</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
          <tbody>
            <?php if (!$invoices): ?><tr class="empty-row"><td colspan="5">هنوز فاکتوری برای این مشتری ثبت نشده است.</td></tr><?php endif; ?>
            <?php foreach ($invoices as $inv): ?>
              <tr class="<?= $inv['status'] === 'cancelled' ? 'row-warning' : '' ?>">
                <td dir="ltr"><a href="<?= e(url('/sales/invoices/' . $inv['id'])) ?>"><code><?= e($inv['number']) ?></code></a></td>
                <td><?= fa_money((int)$inv['grand_total']) ?></td>
                <td><span class="badge badge-<?= e($inv['payment_status']) ?>"><?= e($paymentLabels[$inv['payment_status']] ?? $inv['payment_status']) ?></span></td>
                <td><?= $inv['status'] === 'cancelled' ? '<span class="badge badge-unpaid">لغو شده</span>' : '<span class="badge badge-active">معتبر</span>' ?></td>
                <td class="muted"><?= e(fa_date($inv['created_at'], 'date')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <h2 class="card-title">تعامل‌ها و پیگیری‌ها</h2>
      <form method="post" action="<?= e(url('/customers/' . $customer['id'] . '/interactions')) ?>" style="margin-bottom:var(--space-4)">
        <?= Csrf::field() ?>
        <div class="form-grid">
          <div class="field">
            <label for="ix-type">نوع</label>
            <select class="input" name="type" id="ix-type">
              <?php foreach ($interactionLabels as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="ix-due">موعد پیگیری <span class="muted small">(نوع پیگیری)</span></label>
            <input class="input" type="datetime-local" name="due_at" id="ix-due" dir="ltr" style="text-align:left">
          </div>
          <div class="field span-2">
            <label for="ix-body">متن</label>
            <textarea class="input" name="body" id="ix-body" rows="2" required placeholder="مثال: تماس دربارهٔ سفارش گز عمده — قرارداد نمونه ارسال شود"></textarea>
          </div>
        </div>
        <button class="btn btn-ghost" type="submit" style="margin-top:8px">+ ثبت تعامل</button>
      </form>

      <?php if (!$interactions): ?><p class="muted small">هنوز تعاملی ثبت نشده است.</p><?php endif; ?>
      <?php foreach ($interactions as $ix): ?>
        <div style="border:1px solid var(--color-border);border-radius:10px;padding:10px 12px;margin-bottom:8px">
          <div class="flex-between">
            <span class="badge badge-<?= $ix['type'] === 'follow_up' ? 'warning' : 'muted' ?>"><?= e($interactionLabels[$ix['type']] ?? $ix['type']) ?></span>
            <span class="muted small"><?= e(fa_date($ix['created_at'], 'datetime')) ?> — <?= e($ix['user_name'] ?? 'سیستمی') ?></span>
          </div>
          <p style="margin:8px 0 4px;line-height:2"><?= nl2br(e($ix['body'])) ?></p>
          <?php if ($ix['type'] === 'follow_up'): ?>
            <?php if ($ix['done_at']): ?>
              <span class="badge badge-paid">انجام شد — <?= e(fa_date($ix['done_at'], 'date')) ?></span>
            <?php else: ?>
              <div class="flex-between"><span class="muted small">موعد: <?= $ix['due_at'] ? e(fa_date($ix['due_at'], 'datetime')) : 'نامشخص' ?></span>
                <form method="post" action="<?= e(url('/interactions/' . $ix['id'] . '/done')) ?>"><?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">✓ انجام شد</button></form>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

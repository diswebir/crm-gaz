<?php
/** @var array $installments */
/** @var string $status */
/** @var int $customerId */
/** @var string $dueRange */
/** @var array $customers */
/** @var bool $canManage */
use App\Core\Csrf;
use App\Support\Jalali;
$statusLabels = ['pending' => 'در انتظار', 'paid' => 'تسویه‌شده', 'overdue' => 'دیرکرد'];
$statusBadge = ['pending' => 'partial', 'paid' => 'paid', 'overdue' => 'unpaid'];
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Tehran'));
$jToday = Jalali::fromGregorianDate($today);
?>
<div class="page-head">
  <h1>اقساط <span class="muted small">سررسید تا امروز: <?= e(sprintf('%d/%02d/%02d', $jToday['jy'], $jToday['jm'], $jToday['jd'])) ?></span></h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/finance/checks')) ?>">چک‌های صیادی</a>
    <?php if ($canManage): ?><a class="btn btn-primary" href="<?= e(url('/finance/installments/create')) ?>">+ طرح اقساطی جدید</a><?php endif; ?>
  </div>
</div>

<form method="get" class="card" style="margin-bottom:var(--space-4);display:flex;gap:10px;flex-wrap:wrap;align-items:end">
  <div class="field" style="min-width:130px">
    <label for="f-due">سررسید</label>
    <select class="input" name="due" id="f-due" onchange="this.form.submit()">
      <option value="">همه</option>
      <option value="week"<?= $dueRange === 'week' ? ' selected' : '' ?>>۷ روز آینده</option>
      <option value="overdue"<?= $dueRange === 'overdue' ? ' selected' : '' ?>>دیرکرد</option>
    </select>
  </div>
  <div class="field" style="min-width:150px">
    <label for="f-status">وضعیت</label>
    <select class="input" name="status" id="f-status" onchange="this.form.submit()">
      <option value="">همه</option>
      <?php foreach ($statusLabels as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field" style="min-width:220px;flex:1;max-width:340px">
    <label for="f-customer">مشتری</label>
    <select class="input" name="customer_id" id="f-customer" onchange="this.form.submit()">
      <option value="0">همهٔ مشتریان</option>
      <?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $customerId === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['full_name']) ?> — <?= e($c['phone']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <noscript><button class="btn btn-ghost" type="submit">اعمال</button></noscript>
  <a class="btn btn-ghost btn-sm" href="<?= e(url('/finance/installments')) ?>">حذف فیلترها</a>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>مشتری</th><th>قسط</th><th>مبلغ</th><th>سررسید</th><th>فاکتور</th><th>وضعیت</th><th></th></tr></thead>
      <tbody>
        <?php if (!$installments): ?><tr class="empty-row"><td colspan="7">قسطی با این فیلترها یافت نشد.</td></tr><?php endif; ?>
        <?php foreach ($installments as $i): $st = $i['status']; ?>
          <tr class="<?= $st === 'overdue' ? 'row-warning' : '' ?>">
            <td><a href="<?= e(url('/customers/' . $i['customer_id'])) ?>"><b><?= e($i['customer_name']) ?></b></a><div class="muted small" dir="ltr"><?= e($i['customer_phone']) ?></div></td>
            <td dir="ltr"><?= fa_digits($i['seq']) ?> / <?= fa_digits($i['installment_count']) ?></td>
            <td><?= fa_money((int)$i['amount']) ?></td>
            <td><?= e(Jalali::dateOnly($i['due_date'])) ?></td>
            <td dir="ltr"><?= $i['invoice_number'] ? e($i['invoice_number']) : '—' ?></td>
            <td><span class="badge badge-<?= e($statusBadge[$st] ?? 'muted') ?>"><?= e($statusLabels[$st] ?? $st) ?></span></td>
            <td>
              <?php if ($canManage && $st !== 'paid'): ?>
                <form method="post" action="<?= e(url('/finance/installments/' . $i['id'] . '/paid')) ?>" style="display:inline"><?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit" data-confirm="این قسط «تسویه‌شده» ثبت شود؟">✓ تسویه</button></form>
              <?php elseif ($st === 'paid' && $i['paid_at']): ?><span class="muted small">تسویه: <?= e(fa_date($i['paid_at'], 'date')) ?></span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small" style="margin-top:10px">حداکثر ۳۰۰ ردیف نمایش داده می‌شود. سررسیدهای گذشته به‌صورت خودکار «دیرکرد» علامت می‌خورند (با هر بار مراجعه به این صفحه و از طریق کران روزانه).</p>
</div>

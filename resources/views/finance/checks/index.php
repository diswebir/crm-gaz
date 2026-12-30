<?php
/** @var array $checks */
/** @var string $status */
/** @var string $q */
/** @var string $dueRange */
/** @var bool $canManage */
use App\Core\Csrf;
use App\Support\Jalali;
$statusLabels = ['pending' => 'در انتظار', 'cleared' => 'وصول‌شده', 'bounced' => 'برگشتی', 'returned' => 'مرجوع'];
$statusBadge = ['pending' => 'partial', 'cleared' => 'paid', 'bounced' => 'unpaid', 'returned' => 'muted'];
?>
<div class="page-head">
  <h1>چک‌های صیادی <span class="muted small">اعتبارسنجی ساختاری شناسهٔ ۱۶ رقمی — مرجع استعلام: سامانهٔ پیچک بانک مرکزی</span></h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/finance/installments')) ?>">اقساط</a>
    <?php if ($canManage): ?><a class="btn btn-primary" href="<?= e(url('/finance/checks/create')) ?>">+ ثبت چک جدید</a><?php endif; ?>
  </div>
</div>

<form method="get" class="card" style="margin-bottom:var(--space-4);display:flex;gap:10px;flex-wrap:wrap;align-items:end">
  <div class="field" style="min-width:150px">
    <label for="f-status">وضعیت</label>
    <select class="input" name="status" id="f-status" onchange="this.form.submit()">
      <option value="">همه</option>
      <?php foreach ($statusLabels as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field" style="min-width:130px">
    <label for="f-due">سررسید</label>
    <select class="input" name="due" id="f-due" onchange="this.form.submit()">
      <option value="">همه</option>
      <option value="week"<?= $dueRange === 'week' ? ' selected' : '' ?>>۷ روز آینده</option>
      <option value="overdue"<?= $dueRange === 'overdue' ? ' selected' : '' ?>>سررسید گذشته</option>
    </select>
  </div>
  <div class="field" style="min-width:200px;flex:1">
    <label for="f-q">جستجو</label>
    <input class="input" type="search" name="q" id="f-q" dir="auto" value="<?= e($q) ?>" placeholder="شناسه صیادی، شماره سریال، بانک، صادرکننده، مشتری…">
  </div>
  <button class="btn btn-ghost" type="submit">جستجو</button>
  <a class="btn btn-ghost btn-sm" href="<?= e(url('/finance/checks')) ?>">حذف فیلترها</a>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>مشتری</th><th>بانک / شناسه صیادی</th><th>سریال</th><th>مبلغ</th><th>صادرکننده</th><th>سررسید</th><th>وضعیت</th><th></th></tr></thead>
      <tbody>
        <?php if (!$checks): ?><tr class="empty-row"><td colspan="8">چکی با این فیلترها یافت نشد.</td></tr><?php endif; ?>
        <?php foreach ($checks as $ch): $st = $ch['status']; $overdue = $st === 'pending' && $ch['due_date'] < date('Y-m-d'); ?>
          <tr class="<?= $overdue ? 'row-warning' : '' ?>">
            <td><a href="<?= e(url('/customers/' . $ch['customer_id'])) ?>"><b><?= e($ch['customer_name']) ?></b></a><div class="muted small" dir="ltr"><?= e($ch['customer_phone']) ?></div></td>
            <td><?= e($ch['bank'] ?: '—') ?><?php if ($ch['branch']): ?> <span class="muted small">— شعبه <?= e($ch['branch']) ?></span><?php endif; ?>
                <?php if ($ch['sayadi_id']): ?><div><code dir="ltr" class="small"><?= e($ch['sayadi_id']) ?></code></div><?php endif; ?></td>
            <td dir="ltr"><?= e($ch['serial'] ?: '—') ?></td>
            <td><?= fa_money((int)$ch['amount']) ?></td>
            <td><?= e($ch['issuer'] ?: '—') ?></td>
            <td><?= e(Jalali::dateOnly($ch['due_date'])) ?><?php if ($overdue): ?> <span class="badge badge-unpaid">گذشته!</span><?php endif; ?></td>
            <td><span class="badge badge-<?= e($statusBadge[$st] ?? 'muted') ?>"><?= e($statusLabels[$st] ?? $st) ?></span></td>
            <td>
              <div style="display:flex;gap:6px;flex-wrap:wrap">
                <?php if ($ch['image']): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/' . $ch['image'])) ?>" target="_blank" rel="noopener">🖼 تصویر</a><?php endif; ?>
                <?php if ($canManage): ?>
                  <?php if ($st === 'pending'): ?>
                    <form method="post" action="<?= e(url('/finance/checks/' . $ch['id'] . '/status')) ?>" style="display:inline"><?= Csrf::field() ?><input type="hidden" name="status" value="cleared"><button class="btn btn-ghost btn-sm" type="submit" data-confirm="چک «وصول‌شده» ثبت شود؟">✓ وصول</button></form>
                    <form method="post" action="<?= e(url('/finance/checks/' . $ch['id'] . '/status')) ?>" style="display:inline"><?= Csrf::field() ?><input type="hidden" name="status" value="bounced"><button class="btn btn-danger btn-sm" type="submit" data-confirm="چک «برگشتی» ثبت شود؟">برگشتی</button></form>
                    <form method="post" action="<?= e(url('/finance/checks/' . $ch['id'] . '/status')) ?>" style="display:inline"><?= Csrf::field() ?><input type="hidden" name="status" value="returned"><button class="btn btn-ghost btn-sm" type="submit" data-confirm="چک «مرجوع» (قبل از وصول بازگردانده شد) ثبت شود؟">مرجوع</button></form>
                  <?php else: ?>
                    <form method="post" action="<?= e(url('/finance/checks/' . $ch['id'] . '/status')) ?>" style="display:inline"><?= Csrf::field() ?><input type="hidden" name="status" value="pending"><button class="btn btn-ghost btn-sm" type="submit" data-confirm="چک به وضعیت «در انتظار» بازگردد؟">↩ بازگشت</button></form>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small" style="margin-top:10px">حداکثر ۳۰۰ ردیف. شناسهٔ صیادی فقط از نظر ساختاری (۱۶ رقمی بودن) بررسی می‌شود؛ تأیید واقعی صادرکننده و استعلام وضعیت اعتبار را از سامانهٔ پیچک بانک مرکزی (پیامک 1*1*شناسه به 701701 یا *717*4#) انجام دهید.</p>
</div>

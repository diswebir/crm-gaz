<?php
$curr = (string) ($currencyCode ?? 'IRT');
$today = gmdate('Y-m-d');
$tabs = ['upcoming' => 'در جریان / سررسیددار', 'overdue' => 'معوق و برگشتی', 'all' => 'همه'];
?>
<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">مطالبات، اقساط و چک‌های صیادی</h1>
      <p class="text-xs text-ink-muted mt-1">پیگیری سررسید اقساط و وضعیت چک‌های دریافتی</p>
    </div>
    <div class="flex items-center gap-2">
      <?php foreach ($tabs as $k => $lbl): ?>
        <a href="<?= e(url('/finance/receivables?filter=' . $k)) ?>" class="<?= $filter === $k ? 'btn-primary' : 'btn-secondary' ?> text-xs py-1.5 px-3"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="card card-body py-3.5">
      <div class="text-xs text-ink-muted">جمع اقساط در انتظار</div>
      <div class="text-lg font-bold text-ink num mt-1"><?= e(money((int) $summary['pending_installments'], $curr)) ?></div>
    </div>
    <div class="card card-body py-3.5">
      <div class="text-xs text-ink-muted">جمع چک‌های در جریان</div>
      <div class="text-lg font-bold text-amber-600 num mt-1"><?= e(money((int) $summary['pending_checks'], $curr)) ?></div>
    </div>
    <div class="card card-body py-3.5">
      <div class="text-xs text-ink-muted">تعداد چک‌های برگشتی</div>
      <div class="text-lg font-bold <?= $summary['bounced_checks_count'] > 0 ? 'text-rose-600' : 'text-emerald-600' ?> num mt-1"><?= e(fa((int) $summary['bounced_checks_count'])) ?> فقره</div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="card overflow-hidden">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">اقساط</h2></div>
      <div class="overflow-x-auto">
        <table class="data-table text-xs">
          <thead><tr><th>فاکتور / مشتری</th><th>قسط</th><th>سررسید</th><th>مبلغ</th><th>وضعیت</th></tr></thead>
          <tbody>
            <?php if (empty($installments)): ?>
              <tr><td colspan="5" class="text-center py-6 text-ink-muted">قسطی یافت نشد.</td></tr>
            <?php else: ?>
              <?php foreach ($installments as $ins): ?>
                <?php $ov = $ins['status'] === 'pending' && $ins['due_date'] < $today; ?>
                <tr>
                  <td>
                    <a href="<?= e(url('/invoices/' . (int) $ins['invoice_id'])) ?>" class="font-semibold text-primary hover:underline" dir="ltr"><?= e($ins['invoice_number']) ?></a>
                    <div class="text-[11px] text-ink-muted"><?= e($ins['customer_name_snapshot']) ?></div>
                  </td>
                  <td class="num">#<?= e(fa((int) $ins['sequence_no'])) ?></td>
                  <td class="num <?= $ov ? 'text-rose-600 font-bold' : '' ?>"><?= e(jdate($ins['due_date'] . ' 12:00:00', 'Y/m/d')) ?></td>
                  <td class="num font-semibold"><?= e(money((int) $ins['amount'], $curr, false)) ?></td>
                  <td>
                    <?php if ($ins['status'] === 'paid'): ?><span class="badge-success">پرداخت‌شده</span>
                    <?php elseif ($ov): ?><span class="badge-danger">معوق</span>
                    <?php else: ?><span class="badge-warning">در انتظار</span><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card overflow-hidden">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">چک‌های صیادی</h2></div>
      <div class="overflow-x-auto">
        <table class="data-table text-xs">
          <thead><tr><th>صیادی / بانک</th><th>فاکتور</th><th>سررسید</th><th>مبلغ</th><th>وضعیت</th></tr></thead>
          <tbody>
            <?php if (empty($checks)): ?>
              <tr><td colspan="5" class="text-center py-6 text-ink-muted">چکی یافت نشد.</td></tr>
            <?php else: ?>
              <?php foreach ($checks as $ch): ?>
                <tr>
                  <td>
                    <div dir="ltr" class="font-mono font-semibold text-ink"><?= e($ch['sayadi_id']) ?></div>
                    <div class="text-[11px] text-ink-muted"><?= e($ch['bank_name']) ?> · <?= e($ch['drawer_name']) ?></div>
                  </td>
                  <td><a href="<?= e(url('/invoices/' . (int) $ch['invoice_id'])) ?>" class="text-primary hover:underline" dir="ltr"><?= e($ch['invoice_number']) ?></a></td>
                  <td class="num"><?= e(jdate($ch['due_date'] . ' 12:00:00', 'Y/m/d')) ?></td>
                  <td class="num font-semibold"><?= e(money((int) $ch['amount'], $curr, false)) ?></td>
                  <td>
                    <?php
                    $cls = match ($ch['status']) {
                        'cleared' => 'badge-success',
                        'bounced' => 'badge-danger',
                        'returned' => 'badge-neutral',
                        default => 'badge-warning',
                    };
                    ?>
                    <span class="<?= $cls ?>"><?= e($checkStatuses[$ch['status']] ?? $ch['status']) ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
/** @var array $invoices */
/** @var string $q */
/** @var string $channel */
/** @var string $payment */
/** @var string $dateFrom */
/** @var string $dateTo */
/** @var int $page */
/** @var int $pages */
/** @var int $total */
/** @var array $channelLabels */
/** @var array $paymentLabels */
/** @var array $deliveryLabels */
use App\Core\Rbac;
?>
<div class="page-head">
  <h1>فاکتورها <span class="muted small">(<?= fa_digits($total) ?>)</span></h1>
  <div class="actions">
    <a class="btn btn-primary" href="<?= e(url('/sales/invoices/new')) ?>">+ فاکتور جدید</a>
  </div>
</div>

<form class="filters" method="get" action="<?= e(url('/sales/invoices')) ?>">
  <label class="field"><span>جستجو (شماره / مشتری / موبایل)</span>
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="INV-1404-0001 یا نام مشتری" dir="auto">
  </label>
  <label class="field"><span>کانال</span>
    <select class="input" name="channel">
      <option value="">همه</option>
      <?php foreach ($channelLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $channel === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>وضعیت پرداخت</span>
    <select class="input" name="payment_status">
      <option value="">همه</option>
      <?php foreach ($paymentLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $payment === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>از تاریخ <span class="muted small">(جلالی)</span></span>
    <input class="input" type="text" name="date_from" value="<?= e($dateFrom) ?>" dir="ltr" style="text-align:left" placeholder="1404/01/01" inputmode="numeric">
  </label>
  <label class="field"><span>تا تاریخ</span>
    <input class="input" type="text" name="date_to" value="<?= e($dateTo) ?>" dir="ltr" style="text-align:left" placeholder="1404/12/29" inputmode="numeric">
  </label>
  <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">فیلتر</button></div>
</form>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>شماره</th><th>مشتری</th><th>کانال</th><th>مبلغ کل</th><th>پرداخت</th><th>تحویل</th><th>فروشنده</th><th>تاریخ</th><th></th></tr></thead>
    <tbody>
      <?php if (!$invoices): ?><tr class="empty-row"><td colspan="9">فاکتوری یافت نشد.</td></tr><?php endif; ?>
      <?php foreach ($invoices as $inv): ?>
        <tr class="<?= $inv['status'] === 'cancelled' ? 'row-warning' : '' ?>">
          <td dir="ltr"><a href="<?= e(url('/sales/invoices/' . $inv['id'])) ?>"><code><?= e($inv['number']) ?></code></a></td>
          <td><?= e($inv['customer_name']) ?></td>
          <td><span class="badge badge-<?= e($inv['channel']) ?>"><?= e($channelLabels[$inv['channel']] ?? $inv['channel']) ?></span></td>
          <td><?= fa_money((int)$inv['grand_total']) ?></td>
          <td><span class="badge badge-<?= e($inv['payment_status']) ?>"><?= e($paymentLabels[$inv['payment_status']] ?? $inv['payment_status']) ?></span></td>
          <td><span class="badge badge-<?= e($inv['delivery_status']) ?>"><?= e($deliveryLabels[$inv['delivery_status']] ?? $inv['delivery_status']) ?></span></td>
          <td class="muted"><?= e($inv['salesperson_name']) ?></td>
          <td class="muted"><?= e(fa_date($inv['created_at'], 'date')) ?></td>
          <td class="actions-cell"><a class="btn btn-ghost btn-sm" href="<?= e(url('/sales/invoices/' . $inv['id'])) ?>">مشاهده</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $query = ['q' => $q, 'channel' => $channel, 'payment_status' => $payment, 'date_from' => $dateFrom, 'date_to' => $dateTo]; require __DIR__ . '/../partials/pagination.php'; ?>

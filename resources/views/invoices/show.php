<?php
/** @var array $invoice */
/** @var array $items */
/** @var array $customer */
/** @var array $salesperson */
/** @var array|null $shippingMethod */
/** @var array $channelLabels */
/** @var array $paymentLabels */
/** @var array $deliveryLabels */
use App\Core\Csrf;
use App\Core\Rbac;
$isCancelled = $invoice['status'] === 'cancelled';
$tierLabels = ['retail' => 'خرده حضوری', 'online' => 'اینترنتی', 'wholesale' => 'سازمانی / عمده'];
?>
<div class="page-head">
  <h1>فاکتور <code dir="ltr"><?= e($invoice['number']) ?></code>
    <?php if ($isCancelled): ?><span class="badge badge-unpaid" style="vertical-align:middle">لغو شده</span><?php endif; ?>
  </h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/sales/invoices/' . $invoice['id'] . '/print')) ?>" target="_blank" rel="noopener">چاپ A4</a>
    <a class="btn btn-ghost" href="<?= e(url('/sales/invoices/' . $invoice['id'] . '/print?layout=thermal')) ?>" target="_blank" rel="noopener">فیش حرارتی</a>
    <?php if (!$isCancelled && Rbac::can('invoices.cancel')): ?>
      <form method="post" action="<?= e(url('/sales/invoices/' . $invoice['id'] . '/cancel')) ?>" style="display:inline"><?= Csrf::field() ?><button class="btn btn-danger" type="submit" data-confirm="این فاکتور لغو شود؟ موجودی کالاها به انبار برمی‌گردد.">لغو فاکتور</button></form>
    <?php endif; ?>
  </div>
</div>

<div class="dashboard-columns">
  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <div class="flex-between" style="margin-bottom:10px">
        <h2 class="card-title" style="margin:0">اقلام</h2>
        <span class="muted small"><?= e(fa_date($invoice['created_at'], 'full')) ?></span>
      </div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>شرح کالا</th><th>نحوه قیمت‌گذاری</th><th>تعداد</th><th>بهای واحد</th><th>تخفیف</th><th>مبلغ کل</th></tr></thead>
          <tbody>
            <?php foreach ($items as $it): ?>
              <tr>
                <td><?= e($it['name_snapshot']) ?></td>
                <td class="muted"><?= e($tierLabels[$it['price_tier']] ?? $it['price_tier']) ?></td>
                <td dir="ltr" style="text-align:center"><?= fa_digits($it['qty']) ?></td>
                <td dir="ltr"><?= fa_money((int)$it['unit_price']) ?></td>
                <td dir="ltr"><?= (int)$it['line_discount'] > 0 ? fa_money((int)$it['line_discount']) : '—' ?></td>
                <td dir="ltr"><?= fa_money((int)$it['line_total']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <dl style="max-width:420px;margin-left:auto;margin-top:12px">
        <div class="totals-row"><dt>جمع اقلام</dt><dd><?= fa_money((int)$invoice['subtotal']) ?></dd></div>
        <?php if ((int)$invoice['discount_amount'] > 0): ?>
        <div class="totals-row"><dt>تخفیف<?php if ($invoice['discount_type'] === 'percent'): ?> (<?= fa_digits(rtrim(rtrim((string)$invoice['discount_value'], '0'), '.')) ?>٪)<?php endif; ?></dt><dd>−<?= fa_money((int)$invoice['discount_amount']) ?></dd></div>
        <?php endif; ?>
        <?php if ((int)$invoice['shipping_cost'] > 0): ?>
        <div class="totals-row"><dt>هزینه ارسال<?= $shippingMethod ? ' (' . e($shippingMethod['name']) . ')' : '' ?></dt><dd><?= fa_money((int)$invoice['shipping_cost']) ?></dd></div>
        <?php endif; ?>
        <div class="totals-row"><dt>مالیات ارزش افزوده (<?= fa_digits(rtrim(rtrim((string)$invoice['tax_rate'], '0'), '.')) ?>٪)</dt><dd><?= fa_money((int)$invoice['tax_amount']) ?></dd></div>
        <div class="totals-row grand"><dt>مبلغ کل</dt><dd><?= fa_money((int)$invoice['grand_total']) ?></dd></div>
      </dl>
      <?php if (!empty($invoice['note'])): ?><p class="muted small" style="margin-top:10px">یادداشت: <?= e($invoice['note']) ?></p><?php endif; ?>
    </div>

    <div class="card">
      <h2 class="card-title">پرداخت</h2>
      <?php if ($isCancelled): ?>
        <p class="muted">این فاکتور لغو شده و پرداخت آن قابل تغییر نیست.</p>
      <?php else: ?>
      <form method="post" action="<?= e(url('/sales/invoices/' . $invoice['id'] . '/payment')) ?>" class="filters" style="margin-bottom:0">
        <?= Csrf::field() ?>
        <label class="field"><span>وضعیت</span>
          <select class="input" name="payment_status">
            <?php foreach ($paymentLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $invoice['payment_status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>مبلغ پرداخت‌شده</span>
          <input class="input" name="paid_amount" inputmode="numeric" value="<?= e((string)(int)$invoice['paid_amount']) ?>" dir="ltr" style="text-align:left">
        </label>
        <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">ذخیره پرداخت</button></div>
      </form>
      <div class="muted small" style="margin-top:8px">پرداخت‌شدهٔ فعلی: <b><?= fa_money((int)$invoice['paid_amount']) ?></b> از <b><?= fa_money((int)$invoice['grand_total']) ?></b></div>
      <?php endif; ?>

      <h2 class="card-title" style="margin-top:var(--space-4)">تحویل و ارسال</h2>
      <form method="post" action="<?= e(url('/sales/invoices/' . $invoice['id'] . '/delivery')) ?>" class="filters" style="margin-bottom:0">
        <?= Csrf::field() ?>
        <label class="field"><span>وضعیت تحویل</span>
          <select class="input" name="delivery_status">
            <?php foreach ($deliveryLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $invoice['delivery_status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>کد رهگیری</span>
          <input class="input" name="tracking_code" value="<?= e($invoice['tracking_code'] ?? '') ?>" dir="ltr" style="text-align:left" placeholder="مثال: 5000498123456">
        </label>
        <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">ذخیره تحویل</button></div>
      </form>
      <?php if ($invoice['delivered_at']): ?><div class="muted small" style="margin-top:8px">زمان تحویل: <?= e(fa_date($invoice['delivered_at'], 'datetime')) ?></div><?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">مشتری</h2>
      <p style="margin:0 0 8px"><a href="<?= e(url('/customers/' . $customer['id'])) ?>"><b><?= e($customer['full_name']) ?></b></a><br>
        <span dir="ltr" style="display:inline-block;text-align:right"><?= fa_digits(e($customer['phone'])) ?></span></p>
      <div class="muted small">کانال: <?= e($channelLabels[$invoice['channel']] ?? $invoice['channel']) ?></div>
      <?php if (!empty($customer['city'])): ?><div class="muted small">شهر: <?= e($customer['city']) ?></div><?php endif; ?>
      <?php if (!empty($customer['address'])): ?><div class="muted small">آدرس: <?= e($customer['address']) ?></div><?php endif; ?>
    </div>
    <div class="card">
      <h2 class="card-title">فروشنده</h2>
      <p style="margin:0"><?= e($salesperson['full_name'] ?? '—') ?></p>
      <p class="muted small" style="margin:8px 0 0">شمارهٔ فاکتور بر اساس سال جلالی به‌صورت خودکار و یکتا صادر شده است.</p>
    </div>
  </div>
</div>

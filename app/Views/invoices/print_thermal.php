<?php
$curr = (string) $invoice['currency_code'];
$isProforma = $invoice['doc_type'] === 'proforma';
$isCancelled = $invoice['status'] === 'cancelled';
$taxPct = (float) $invoice['tax_percent'];
$tw = (int) ($thermalWidth ?? 80) === 58 ? 58 : 80;
$companyName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
?>
<div class="sheet-thermal w<?= $tw ?>">
  <div class="t-center">
    <?php if (!empty($logoUrl)): ?>
      <img src="<?= e($logoUrl) ?>" alt="" class="t-logo"><br>
    <?php endif; ?>
    <div class="t-title"><?= e($companyName) ?></div>
    <?php if (!empty($branding['contact_phone'])): ?>
      <div class="ltr"><?= e(fa($branding['contact_phone'])) ?></div>
    <?php endif; ?>
    <div class="t-badge">
      <?= $isCancelled ? 'ابطال‌شده' : ($isProforma ? 'پیش‌فاکتور' : 'فاکتور فروش') ?>
    </div>
  </div>

  <hr class="t-hr">
  <div class="t-row"><span>شماره:</span><strong class="ltr"><?= e($invoice['invoice_number']) ?></strong></div>
  <div class="t-row"><span>تاریخ:</span><span><?= e(jdate($invoice['issued_at'], 'Y/m/d H:i')) ?></span></div>
  <div class="t-row"><span>مشتری:</span><span><?= e($invoice['customer_name_snapshot']) ?></span></div>
  <div class="t-row"><span>فروشنده:</span><span><?= e($invoice['salesperson_name_snapshot']) ?></span></div>

  <hr class="t-hr">
  <table class="t-table">
    <thead>
      <tr>
        <th>کالا</th>
        <th class="c">تعداد</th>
        <th class="l">مبلغ</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name_snapshot']) ?></td>
          <td class="c"><?= e(fa((int) $it['quantity'])) ?></td>
          <td class="l"><?= e(money((int) $it['line_total'], $curr, false)) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="t-row"><span>جمع کالاها:</span><span><?= e(money((int) $invoice['subtotal'], $curr, false)) ?></span></div>
  <?php if ((int) $invoice['discount_amount'] > 0): ?>
    <div class="t-row"><span>تخفیف:</span><span>- <?= e(money((int) $invoice['discount_amount'], $curr, false)) ?></span></div>
  <?php endif; ?>
  <?php if ($taxPct > 0): ?>
    <div class="t-row"><span>مالیات (<?= e(fa(rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.'))) ?>٪):</span><span><?= e(money((int) $invoice['tax_amount'], $curr, false)) ?></span></div>
  <?php endif; ?>
  <?php if ((int) $invoice['shipping_fee'] > 0): ?>
    <div class="t-row"><span>ارسال:</span><span><?= e(money((int) $invoice['shipping_fee'], $curr, false)) ?></span></div>
  <?php endif; ?>

  <div class="t-row t-grand">
    <span>قابل پرداخت:</span>
    <span><?= e(money((int) $invoice['grand_total'], $curr)) ?></span>
  </div>

  <?php if ($invoice['status'] === 'finalized'): ?>
    <div class="t-row"><span>پرداخت‌شده:</span><span><?= e(money((int) $invoice['paid_amount'], $curr)) ?></span></div>
  <?php endif; ?>
  <?php if (!empty($invoice['tracking_code'])): ?>
    <div class="t-row"><span>کد رهگیری:</span><span class="ltr"><?= e($invoice['tracking_code']) ?></span></div>
  <?php endif; ?>

  <hr class="t-hr">
  <div class="t-center" style="font-size:8.5px;">
    <?= e(!empty($invoiceFooter) ? $invoiceFooter : 'از خرید شما سپاسگزاریم') ?>
  </div>
</div>

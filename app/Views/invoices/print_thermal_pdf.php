<?php
/**
 * mPDF-optimized thermal receipt RTL template (classic tables, 80mm / 58mm).
 */
$curr = (string) $invoice['currency_code'];
$isProforma = $invoice['doc_type'] === 'proforma';
$isCancelled = $invoice['status'] === 'cancelled';
$taxPct = (float) $invoice['tax_percent'];
$companyName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
?>
<style>
  body { font-family: vazirmatn, dejavusans, sans-serif; direction: rtl; font-size: 7.5pt; color: #000; }
  table { width: 100%; border-collapse: collapse; }
  .c { text-align: center; }
  .l { text-align: left; }
  .hr { border-top: 1px dashed #000; margin: 4px 0; }
  .items th, .items td { border-bottom: 1px dotted #000; padding: 2px 1px; font-size: 7.2pt; }
  .grand td { border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 3px 0; font-weight: bold; font-size: 8.5pt; }
</style>

<div class="c">
  <div style="font-size:10pt;font-weight:bold;"><?= e($companyName) ?></div>
  <?php if (!empty($branding['contact_phone'])): ?>
    <div><?= e(fa($branding['contact_phone'])) ?></div>
  <?php endif; ?>
  <div style="font-weight:bold;margin-top:2px;"><?= $isCancelled ? '*** ابطال‌شده ***' : ($isProforma ? '*** پیش‌فاکتور ***' : 'فاکتور فروش') ?></div>
</div>

<div class="hr"></div>
<table>
  <tr><td>شماره:</td><td class="l"><strong><?= e($invoice['invoice_number']) ?></strong></td></tr>
  <tr><td>تاریخ:</td><td class="l"><?= e(jdate($invoice['issued_at'], 'Y/m/d H:i')) ?></td></tr>
  <tr><td>مشتری:</td><td class="l"><?= e($invoice['customer_name_snapshot']) ?></td></tr>
  <tr><td>فروشنده:</td><td class="l"><?= e($invoice['salesperson_name_snapshot']) ?></td></tr>
</table>

<div class="hr"></div>
<table class="items">
  <thead>
    <tr><th style="text-align:right;">کالا</th><th class="c">تعداد</th><th class="l">مبلغ</th></tr>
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

<table style="margin-top:4px;">
  <tr><td>جمع کالاها:</td><td class="l"><?= e(money((int) $invoice['subtotal'], $curr, false)) ?></td></tr>
  <?php if ((int) $invoice['discount_amount'] > 0): ?>
    <tr><td>تخفیف:</td><td class="l">- <?= e(money((int) $invoice['discount_amount'], $curr, false)) ?></td></tr>
  <?php endif; ?>
  <?php if ($taxPct > 0): ?>
    <tr><td>مالیات (<?= e(fa(rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.'))) ?>٪):</td><td class="l"><?= e(money((int) $invoice['tax_amount'], $curr, false)) ?></td></tr>
  <?php endif; ?>
  <?php if ((int) $invoice['shipping_fee'] > 0): ?>
    <tr><td>ارسال:</td><td class="l"><?= e(money((int) $invoice['shipping_fee'], $curr, false)) ?></td></tr>
  <?php endif; ?>
  <tr class="grand"><td>قابل پرداخت:</td><td class="l"><?= e(money((int) $invoice['grand_total'], $curr)) ?></td></tr>
</table>

<div class="hr"></div>
<div class="c" style="font-size:6.8pt;"><?= e(!empty($invoiceFooter) ? $invoiceFooter : 'از خرید شما سپاسگزاریم') ?></div>

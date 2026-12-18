<?php
use App\Core\Money;

/**
 * mPDF-optimized A4 RTL invoice template (classic CSS tables — no flexbox/grid).
 */
$curr = (string) $invoice['currency_code'];
$isProforma = $invoice['doc_type'] === 'proforma';
$isCancelled = $invoice['status'] === 'cancelled';
$taxPct = (float) $invoice['tax_percent'];
$remaining = max(0, (int) $invoice['grand_total'] - (int) $invoice['paid_amount']);
$docTitle = $isCancelled ? 'فاکتور ابطال‌شده' : ($isProforma ? 'پیش‌فاکتور فروش' : 'فاکتور فروش');
$companyName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
?>
<style>
  body { font-family: vazirmatn, dejavusans, sans-serif; direction: rtl; font-size: 9.5pt; color: #111827; }
  table { width: 100%; border-collapse: collapse; }
  .hdr td { vertical-align: top; border-bottom: 2px solid #111827; padding-bottom: 8px; }
  .brand-title { font-size: 15pt; font-weight: bold; color: #111827; }
  .muted { font-size: 8.5pt; color: #4b5563; }
  .doc-title { font-size: 13pt; font-weight: bold; }
  .box-tbl { margin-top: 10px; }
  .box-cell { border: 1px solid #d1d5db; padding: 7px 9px; vertical-align: top; font-size: 8.8pt; line-height: 1.7; width: 49%; }
  .box-hdr { font-weight: bold; font-size: 9.5pt; border-bottom: 1px solid #e5e7eb; padding-bottom: 3px; margin-bottom: 4px; }
  .items { margin-top: 10px; font-size: 8.8pt; }
  .items th { background-color: #f3f4f6; border: 1px solid #9ca3af; padding: 5px; font-weight: bold; text-align: center; }
  .items td { border: 1px solid #9ca3af; padding: 5px; }
  .c { text-align: center; }
  .l { text-align: left; }
  .r { text-align: right; }
  .sum-tbl { margin-top: 10px; }
  .tot-tbl td { border: 1px solid #d1d5db; padding: 5px 7px; font-size: 9pt; }
  .tot-grand td { background-color: #111827; color: #ffffff; font-weight: bold; font-size: 10pt; }
  .words { border: 1px solid #d1d5db; background-color: #f9fafb; padding: 6px 8px; font-size: 8.8pt; margin-bottom: 6px; }
  .sig-tbl { margin-top: 32px; text-align: center; font-size: 9pt; }
  .sig-line { border-top: 1px dashed #6b7280; padding-top: 5px; width: 42%; }
  .footer { margin-top: 14px; border-top: 1px solid #e5e7eb; padding-top: 6px; text-align: center; font-size: 8pt; color: #4b5563; }
</style>

<table class="hdr">
  <tr>
    <td style="width:60%;">
      <?php if (!empty($logoPath)): ?>
        <img src="<?= e($logoPath) ?>" style="max-height:48px;max-width:130px;margin-bottom:4px;"><br>
      <?php endif; ?>
      <div class="brand-title"><?= e($companyName) ?></div>
      <?php if (!empty($branding['contact_phone'])): ?>
        <div class="muted">تلفن: <?= e(fa($branding['contact_phone'])) ?></div>
      <?php endif; ?>
      <?php if (!empty($branding['contact_address'])): ?>
        <div class="muted"><?= e($branding['contact_address']) ?></div>
      <?php endif; ?>
    </td>
    <td style="width:40%;text-align:left;line-height:1.8;font-size:9pt;">
      <div class="doc-title"><?= e($docTitle) ?></div>
      <div>شماره: <strong><?= e($invoice['invoice_number']) ?></strong></div>
      <div>تاریخ: <strong><?= e(jdate($invoice['issued_at'], 'Y/m/d H:i')) ?></strong></div>
      <div>فروشنده: <?= e($invoice['salesperson_name_snapshot']) ?></div>
    </td>
  </tr>
</table>

<table class="box-tbl">
  <tr>
    <td class="box-cell">
      <div class="box-hdr">مشخصات فروشنده</div>
      <div><strong>نام:</strong> <?= e($companyName) ?></div>
      <div><strong>شناسه/اقتصادی:</strong> <?= e(fa($branding['company_tax_id'] ?: '—')) ?></div>
      <div><strong>تلفن:</strong> <?= e(fa($branding['contact_phone'] ?: '—')) ?></div>
    </td>
    <td style="width:2%;"></td>
    <td class="box-cell">
      <div class="box-hdr">مشخصات خریدار</div>
      <div><strong>نام:</strong> <?= e($invoice['customer_name_snapshot']) ?></div>
      <div><strong>نوع:</strong> <?= $invoice['customer_type_snapshot'] === 'organization' ? 'سازمانی / حقوقی' : 'حقیقی' ?></div>
      <div><strong>تلفن:</strong> <?= e(fa($invoice['customer_phone_snapshot'])) ?></div>
      <?php if (!empty($customer['address'])): ?>
        <div><strong>نشانی:</strong> <?= e($customer['address']) ?></div>
      <?php endif; ?>
      <?php if (!empty($customer['national_id'])): ?>
        <div><strong>کد/شناسه ملی:</strong> <?= e(fa($customer['national_id'])) ?></div>
      <?php endif; ?>
    </td>
  </tr>
</table>

<table class="items">
  <thead>
    <tr>
      <th style="width:6%;">ردیف</th>
      <th style="width:14%;">کد کالا</th>
      <th>شرح کالا</th>
      <th style="width:9%;">تعداد</th>
      <th style="width:9%;">واحد</th>
      <th style="width:15%;">مبلغ واحد</th>
      <th style="width:12%;">تخفیف</th>
      <th style="width:16%;">مبلغ کل</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($items as $i => $it): ?>
      <tr>
        <td class="c"><?= e(fa($i + 1)) ?></td>
        <td class="c"><?= e($it['product_sku_snapshot']) ?></td>
        <td class="r"><?= e($it['product_name_snapshot']) ?></td>
        <td class="c"><?= e(fa((int) $it['quantity'])) ?></td>
        <td class="c"><?= e($it['product_unit_snapshot']) ?></td>
        <td class="c"><?= e(money((int) $it['unit_price'], $curr, false)) ?></td>
        <td class="c"><?= (int) $it['discount_amount'] > 0 ? e(money((int) $it['discount_amount'], $curr, false)) : '—' ?></td>
        <td class="c"><strong><?= e(money((int) $it['line_total'], $curr, false)) ?></strong></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<table class="sum-tbl">
  <tr>
    <td style="width:55%;vertical-align:top;padding-left:10px;">
      <div class="words">
        <strong>مبلغ قابل پرداخت به حروف:</strong><br>
        <?= e(Money::toWords((int) $invoice['grand_total'], $curr)) ?>
      </div>
      <?php if (!empty($invoice['shipping_method_name_snapshot']) || !empty($invoice['tracking_code'])): ?>
        <div class="words">
          <strong>روش ارسال:</strong> <?= e($invoice['shipping_method_name_snapshot'] ?: '—') ?>
          <?php if (!empty($invoice['tracking_code'])): ?>
            | <strong>کد رهگیری:</strong> <?= e($invoice['tracking_code']) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (!empty($invoice['notes'])): ?>
        <div class="words"><strong>توضیحات:</strong> <?= nl2br(e($invoice['notes'])) ?></div>
      <?php endif; ?>
    </td>
    <td style="width:45%;vertical-align:top;">
      <table class="tot-tbl">
        <tr>
          <td>جمع کل کالاها</td>
          <td class="l"><strong><?= e(money((int) $invoice['subtotal'], $curr)) ?></strong></td>
        </tr>
        <?php if ((int) $invoice['discount_amount'] > 0): ?>
          <tr>
            <td>تخفیف کل فاکتور</td>
            <td class="l">- <?= e(money((int) $invoice['discount_amount'], $curr)) ?></td>
          </tr>
        <?php endif; ?>
        <?php if ($taxPct > 0): ?>
          <tr>
            <td>مالیات (<?= e(fa(rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.'))) ?>٪)</td>
            <td class="l"><?= e(money((int) $invoice['tax_amount'], $curr)) ?></td>
          </tr>
        <?php endif; ?>
        <?php if ((int) $invoice['shipping_fee'] > 0): ?>
          <tr>
            <td>هزینه ارسال</td>
            <td class="l"><?= e(money((int) $invoice['shipping_fee'], $curr)) ?></td>
          </tr>
        <?php endif; ?>
        <tr class="tot-grand">
          <td>مبلغ قابل پرداخت</td>
          <td class="l"><?= e(money((int) $invoice['grand_total'], $curr)) ?></td>
        </tr>
        <?php if ($invoice['status'] === 'finalized'): ?>
          <tr><td>پرداخت‌شده</td><td class="l"><?= e(money((int) $invoice['paid_amount'], $curr)) ?></td></tr>
          <tr><td>مانده</td><td class="l"><?= e(money($remaining, $curr)) ?></td></tr>
        <?php endif; ?>
      </table>
    </td>
  </tr>
</table>

<table class="sig-tbl">
  <tr>
    <td class="sig-line">مهر و امضای فروشنده</td>
    <td style="width:16%;"></td>
    <td class="sig-line">مهر و امضای خریدار</td>
  </tr>
</table>

<?php if (!empty($invoiceFooter)): ?>
  <div class="footer"><?= nl2br(e($invoiceFooter)) ?></div>
<?php endif; ?>

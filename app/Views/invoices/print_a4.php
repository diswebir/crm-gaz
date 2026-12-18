<?php
use App\Core\Money;

$curr = (string) $invoice['currency_code'];
$isProforma = $invoice['doc_type'] === 'proforma';
$isCancelled = $invoice['status'] === 'cancelled';
$taxPct = (float) $invoice['tax_percent'];
$remaining = max(0, (int) $invoice['grand_total'] - (int) $invoice['paid_amount']);
$docTitle = $isCancelled ? 'فاکتور ابطال‌شده' : ($isProforma ? 'پیش‌فاکتور فروش' : 'فاکتور فروش');
$companyName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
?>
<div class="sheet-a4">
  <?php if ($isCancelled): ?>
    <div class="watermark">ابطال‌شده</div>
  <?php elseif ($isProforma): ?>
    <div class="watermark proforma">پیش‌فاکتور</div>
  <?php endif; ?>

  <div class="a4-header">
    <div class="a4-brand">
      <?php if (!empty($logoUrl)): ?>
        <img src="<?= e($logoUrl) ?>" alt="<?= e($companyName) ?>">
      <?php endif; ?>
      <div>
        <h1><?= e($companyName) ?></h1>
        <?php if (!empty($branding['contact_phone'])): ?>
          <p>تلفن: <span class="ltr"><?= e(fa($branding['contact_phone'])) ?></span></p>
        <?php endif; ?>
        <?php if (!empty($branding['contact_address'])): ?>
          <p><?= e($branding['contact_address']) ?></p>
        <?php endif; ?>
      </div>
    </div>
    <div class="a4-meta">
      <div class="doc-title"><?= e($docTitle) ?></div>
      <div>شماره: <strong class="ltr"><?= e($invoice['invoice_number']) ?></strong></div>
      <div>تاریخ: <strong><?= e(jdate($invoice['issued_at'], 'Y/m/d H:i')) ?></strong></div>
      <div>فروشنده: <?= e($invoice['salesperson_name_snapshot']) ?></div>
    </div>
  </div>

  <div class="a4-boxes">
    <div class="a4-box">
      <h3>مشخصات فروشنده</h3>
      <div><strong>نام:</strong> <?= e($companyName) ?></div>
      <div><strong>شناسه/اقتصادی:</strong> <span class="ltr"><?= e(fa($branding['company_tax_id'] ?: '—')) ?></span></div>
      <div><strong>تلفن:</strong> <span class="ltr"><?= e(fa($branding['contact_phone'] ?: '—')) ?></span></div>
    </div>
    <div class="a4-box">
      <h3>مشخصات خریدار</h3>
      <div><strong>نام:</strong> <?= e($invoice['customer_name_snapshot']) ?></div>
      <div><strong>نوع:</strong> <?= $invoice['customer_type_snapshot'] === 'organization' ? 'سازمانی / حقوقی' : 'حقیقی' ?></div>
      <div><strong>تلفن:</strong> <span class="ltr"><?= e(fa($invoice['customer_phone_snapshot'])) ?></span></div>
      <?php if (!empty($customer['address'])): ?>
        <div><strong>نشانی:</strong> <?= e($customer['address']) ?></div>
      <?php endif; ?>
      <?php if (!empty($customer['national_id'])): ?>
        <div><strong>کد/شناسه ملی:</strong> <span class="ltr"><?= e(fa($customer['national_id'])) ?></span></div>
      <?php endif; ?>
    </div>
  </div>

  <table class="a4-table">
    <thead>
      <tr>
        <th style="width:6%">ردیف</th>
        <th style="width:14%">کد کالا</th>
        <th>شرح کالا</th>
        <th style="width:9%">تعداد</th>
        <th style="width:9%">واحد</th>
        <th style="width:15%">مبلغ واحد</th>
        <th style="width:12%">تخفیف</th>
        <th style="width:16%">مبلغ کل</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $i => $it): ?>
        <tr>
          <td class="center"><?= e(fa($i + 1)) ?></td>
          <td class="ltr"><?= e($it['product_sku_snapshot']) ?></td>
          <td><?= e($it['product_name_snapshot']) ?></td>
          <td class="center"><?= e(fa((int) $it['quantity'])) ?></td>
          <td class="center"><?= e($it['product_unit_snapshot']) ?></td>
          <td class="center"><?= e(money((int) $it['unit_price'], $curr, false)) ?></td>
          <td class="center"><?= (int) $it['discount_amount'] > 0 ? e(money((int) $it['discount_amount'], $curr, false)) : '—' ?></td>
          <td class="center"><strong><?= e(money((int) $it['line_total'], $curr, false)) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="a4-summary-grid">
    <div>
      <div class="a4-words">
        <strong>مبلغ قابل پرداخت به حروف:</strong><br>
        <?= e(Money::toWords((int) $invoice['grand_total'], $curr)) ?>
      </div>
      <?php if (!empty($invoice['shipping_method_name_snapshot']) || !empty($invoice['tracking_code'])): ?>
        <div class="a4-words">
          <strong>روش ارسال:</strong> <?= e($invoice['shipping_method_name_snapshot'] ?: '—') ?>
          <?php if (!empty($invoice['tracking_code'])): ?>
            &nbsp;|&nbsp; <strong>کد رهگیری:</strong> <span class="ltr"><?= e($invoice['tracking_code']) ?></span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (!empty($invoice['notes'])): ?>
        <div class="a4-words">
          <strong>توضیحات:</strong> <?= nl2br(e($invoice['notes'])) ?>
        </div>
      <?php endif; ?>
      <?php if ($isCancelled && !empty($invoice['cancel_reason'])): ?>
        <div class="a4-words" style="border-color:#dc2626;color:#991b1b;">
          <strong>دلیل ابطال:</strong> <?= e($invoice['cancel_reason']) ?>
        </div>
      <?php endif; ?>
    </div>

    <table class="a4-totals">
      <tr>
        <td>جمع کل کالاها</td>
        <td class="val"><?= e(money((int) $invoice['subtotal'], $curr)) ?></td>
      </tr>
      <?php if ((int) $invoice['discount_amount'] > 0): ?>
        <tr>
          <td>تخفیف کل فاکتور</td>
          <td class="val">- <?= e(money((int) $invoice['discount_amount'], $curr)) ?></td>
        </tr>
      <?php endif; ?>
      <?php if ($taxPct > 0): ?>
        <tr>
          <td>مالیات (<?= e(fa(rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.'))) ?>٪)</td>
          <td class="val"><?= e(money((int) $invoice['tax_amount'], $curr)) ?></td>
        </tr>
      <?php endif; ?>
      <?php if ((int) $invoice['shipping_fee'] > 0): ?>
        <tr>
          <td>هزینه ارسال</td>
          <td class="val"><?= e(money((int) $invoice['shipping_fee'], $curr)) ?></td>
        </tr>
      <?php endif; ?>
      <tr class="grand">
        <td>مبلغ قابل پرداخت</td>
        <td class="val"><?= e(money((int) $invoice['grand_total'], $curr)) ?></td>
      </tr>
      <?php if ($invoice['status'] === 'finalized'): ?>
        <tr>
          <td>پرداخت‌شده</td>
          <td class="val"><?= e(money((int) $invoice['paid_amount'], $curr)) ?></td>
        </tr>
        <tr>
          <td>مانده</td>
          <td class="val"><?= e(money($remaining, $curr)) ?></td>
        </tr>
      <?php endif; ?>
    </table>
  </div>

  <div class="a4-sigs">
    <div><div class="sig-box">مهر و امضای فروشنده</div></div>
    <div><div class="sig-box">مهر و امضای خریدار</div></div>
  </div>

  <?php if (!empty($invoiceFooter)): ?>
    <div class="a4-footer"><?= nl2br(e($invoiceFooter)) ?></div>
  <?php endif; ?>
</div>

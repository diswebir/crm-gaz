<?php
/** @var array $invoice */
/** @var array $items */
/** @var array $customer */
/** @var array $salesperson */
/** @var array $channelLabels */
use App\Support\Settings;
use App\Support\Money;
use App\Support\NumberToWordsFa;
use App\Support\PersianText;
use App\Support\Jalali;
use App\Support\Clock;

$s = Settings::all();
$brand = ($s['brand_name'] ?? '') !== '' ? $s['brand_name'] : 'کارخانه گز';
$logo = ($s['brand_logo_light'] ?? '') !== '' ? $s['brand_logo_light'] : '';
$unit = Money::unitLabel();
$tierLabels = ['retail' => 'حضوری', 'online' => 'اینترنتی', 'wholesale' => 'سازمانی/عمده'];
?>
<div class="inv">
  <div class="inv-head">
    <div>
      <h1><?= e($brand) ?></h1>
      <div class="inv-meta">
        <?php if (!empty($s['brand_tagline'])): ?><?= e($s['brand_tagline']) ?><br><?php endif; ?>
        <?php if (!empty($s['brand_invoice_header'])): ?><span dir="rtl"><?= e($s['brand_invoice_header']) ?></span><br><?php endif; ?>
        <?php if (!empty($s['brand_address'])): ?><?= e($s['brand_address']) ?><br><?php endif; ?>
        <?php if (!empty($s['brand_phone'])): ?><span dir="ltr"><?= e(PersianText::toEn($s['brand_phone'])) ?></span><?php endif; ?>
      </div>
    </div>
    <div style="text-align:left">
      <?php if ($logo): ?><img src="<?= e(url('/' . $logo)) ?>" alt="<?= e($brand) ?>"><?php endif; ?>
      <div class="inv-meta" style="margin-top:6px"><b>فاکتور فروش</b><br><code><?= e($invoice['number']) ?></code><br><?= e(Jalali::format($invoice['created_at'], 'full')) ?></div>
    </div>
  </div>

  <div class="inv-meta" style="display:flex;justify-content:space-between;gap:10px;margin-bottom:8px;flex-wrap:wrap">
    <div><b>مشتری:</b> <?= e($customer['full_name']) ?><br><b>موبایل:</b> <span dir="ltr"><?= e($customer['phone']) ?></span></div>
    <div><b>کانال:</b> <?= e($channelLabels[$invoice['channel']] ?? $invoice['channel']) ?><br><b>فروشنده:</b> <?= e($salesperson['full_name'] ?? '—') ?></div>
    <?php if (!empty($customer['city'])): ?><div><b>شهر:</b> <?= e($customer['city']) ?><br><b>آدرس:</b> <?= e($customer['address'] ?? '—') ?></div><?php endif; ?>
  </div>

  <table class="items">
    <thead><tr><th>#</th><th class="desc">شرح کالا</th><th>نحوه قیمت‌گذاری</th><th>تعداد</th><th>بهای واحد</th><th>تخفیف</th><th>مبلغ کل</th></tr></thead>
    <tbody>
      <?php foreach ($items as $i => $it): ?>
        <tr>
          <td><?= fa_digits($i + 1) ?></td>
          <td class="desc"><?= e($it['name_snapshot']) ?></td>
          <td><?= e($tierLabels[$it['price_tier']] ?? $it['price_tier']) ?></td>
          <td><?= fa_digits($it['qty']) ?></td>
          <td><?= fa_money((int)$it['unit_price'], '') ?></td>
          <td><?= (int)$it['line_discount'] > 0 ? fa_money((int)$it['line_discount'], '') : '—' ?></td>
          <td><?= fa_money((int)$it['line_total'], '') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <table class="totals">
    <tr><td>جمع اقلام</td><td style="text-align:left"><?= fa_money((int)$invoice['subtotal']) ?></td></tr>
    <?php if ((int)$invoice['discount_amount'] > 0): ?><tr><td>تخفیف</td><td style="text-align:left">−<?= fa_money((int)$invoice['discount_amount']) ?></td></tr><?php endif; ?>
    <?php if ((int)$invoice['shipping_cost'] > 0): ?><tr><td>هزینه ارسال</td><td style="text-align:left"><?= fa_money((int)$invoice['shipping_cost']) ?></td></tr><?php endif; ?>
    <tr><td>مالیات ارزش افزوده (<?= fa_digits(rtrim(rtrim((string)$invoice['tax_rate'], '0'), '.')) ?>٪)</td><td style="text-align:left"><?= fa_money((int)$invoice['tax_amount']) ?></td></tr>
    <tr class="grand"><td>مبلغ قابل پرداخت</td><td style="text-align:left"><?= fa_money((int)$invoice['grand_total']) ?></td></tr>
  </table>

  <div class="words"><b>مبلغ فاکتور به حروف:</b> <?= e(NumberToWordsFa::convertWithUnit((int)$invoice['grand_total'], $unit)) ?></div>

  <?php if (!empty($s['brand_invoice_footer'])): ?><div class="inv-foot"><?= nl2br(e($s['brand_invoice_footer'])) ?></div><?php endif; ?>

  <div class="sign-row">
    <div class="sign-box">مهر و امضای فروشنده</div>
    <div class="sign-box">مهر و امضای خریدار</div>
  </div>
</div>

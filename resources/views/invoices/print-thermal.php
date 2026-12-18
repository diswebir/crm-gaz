<?php
/** @var array $invoice */
/** @var array $items */
/** @var array $customer */
/** @var array $salesperson */
/** @var array $channelLabels */
use App\Support\Settings;
use App\Support\Money;
use App\Support\Jalali;

$s = Settings::all();
$brand = ($s['brand_name'] ?? '') !== '' ? $s['brand_name'] : 'کارخانه گز';
$unit = Money::unitLabel();
?>
<div class="inv">
  <div style="text-align:center;margin-bottom:6px">
    <div style="font-size:15px;font-weight:800"><?= e($brand) ?></div>
    <?php if (!empty($s['brand_phone'])): ?><div><span dir="ltr"><?= e($s['brand_phone']) ?></span></div><?php endif; ?>
    <?php if (!empty($s['brand_address'])): ?><div style="font-size:10px"><?= e($s['brand_address']) ?></div><?php endif; ?>
  </div>
  <div style="border-top:1px dashed #555;padding:6px 0;display:flex;justify-content:space-between;gap:6px">
    <div><b><?= e($invoice['number']) ?></b></div>
    <div><?= e(Jalali::format($invoice['created_at'], 'datetime')) ?></div>
  </div>
  <div style="border-bottom:1px dashed #555;padding-bottom:6px;margin-bottom:6px">
    <div>مشتری: <?= e($customer['full_name']) ?></div>
    <div dir="ltr" style="text-align:right"><?= e($customer['phone']) ?></div>
    <div>فروشنده: <?= e($salesperson['full_name'] ?? '—') ?></div>
  </div>
  <?php foreach ($items as $it): ?>
    <div style="display:flex;justify-content:space-between;gap:6px;padding:2px 0">
      <span><?= e($it['name_snapshot']) ?> × <?= fa_digits($it['qty']) ?></span>
      <span><?= fa_money((int)$it['line_total']) ?></span>
    </div>
  <?php endforeach; ?>
  <div style="border-top:1px dashed #555;margin-top:6px;padding-top:6px">
    <div style="display:flex;justify-content:space-between"><span>جمع اقلام</span><span><?= fa_money((int)$invoice['subtotal']) ?></span></div>
    <?php if ((int)$invoice['discount_amount'] > 0): ?><div style="display:flex;justify-content:space-between"><span>تخفیف</span><span>−<?= fa_money((int)$invoice['discount_amount']) ?></span></div><?php endif; ?>
    <?php if ((int)$invoice['shipping_cost'] > 0): ?><div style="display:flex;justify-content:space-between"><span>ارسال</span><span><?= fa_money((int)$invoice['shipping_cost']) ?></span></div><?php endif; ?>
    <div style="display:flex;justify-content:space-between"><span>مالیات (<?= fa_digits(rtrim(rtrim((string)$invoice['tax_rate'], '0'), '.')) ?>٪)</span><span><?= fa_money((int)$invoice['tax_amount']) ?></span></div>
    <div style="display:flex;justify-content:space-between;font-weight:800;font-size:14px;border-top:1px solid #555;margin-top:4px;padding-top:4px"><span>مبلغ کل</span><span><?= fa_money((int)$invoice['grand_total']) ?></span></div>
  </div>
  <div style="text-align:center;margin-top:8px;border-top:1px dashed #555;padding-top:8px"><?= e($s['brand_receipt_thanks'] ?? 'با تشکر از خرید شما') ?></div>
</div>

<?php
/** @var array $customers */
/** @var array $itemsSheet */
/** @var array $channelLabels */
/** @var string $generatedAt */
use App\Support\Jalali;
use App\Support\Money;
use App\Support\Settings;
$s = Settings::all();
$brand = ($s['brand_name'] ?? '') !== '' ? $s['brand_name'] : 'کارخانه گز';
$totalLtv = 0;
foreach ($customers as $c) { $totalLtv += (int)$c['agg_ltv']; }
?>
<div class="inv">
  <div class="inv-head">
    <div>
      <h1><?= e($brand) ?></h1>
      <div class="inv-meta">گزارش خروجی مشتریان (فیلترهای اعمال‌شده)<?= !empty($s['brand_site']) ? '<br>' . e($s['brand_site']) : '' ?></div>
    </div>
    <div style="text-align:left" class="inv-meta">
      <b>تاریخ گزارش</b><br><?= e(Jalali::format($generatedAt, 'full')) ?><br>تعداد مشتری: <?= fa_digits(count($customers)) ?>
    </div>
  </div>

  <table class="items">
    <thead>
      <tr><th>#</th><th class="desc">نام مشتری</th><th>موبایل</th><th>شهر</th><th>کانال</th><th>نوع</th><th>لول</th><th>مجموع خرید</th><th>فاکتور</th><th class="desc">آخرین خرید</th></tr>
    </thead>
    <tbody>
      <?php if (!$customers): ?><tr><td colspan="10">مشتری‌ای با این فیلتر یافت نشد.</td></tr><?php endif; ?>
      <?php $i = 0; foreach ($customers as $c): $i++; ?>
        <tr>
          <td><?= fa_digits($i) ?></td>
          <td class="desc"><b><?= e($c['full_name']) ?></b></td>
          <td dir="ltr"><?= fa_digits(e($c['phone'])) ?></td>
          <td><?= e($c['city'] ?? '—') ?></td>
          <td><?= e($channelLabels[$c['channel']] ?? $c['channel']) ?></td>
          <td><?= $c['type'] === 'organization' ? 'سازمانی' : 'حقیقی' ?></td>
          <td><?= e($c['tier']['name_fa'] ?? '—') ?></td>
          <td dir="ltr"><?= Money::format((int)$c['agg_ltv'], null, false) ?></td>
          <td><?= fa_digits((int)$c['agg_orders']) ?></td>
          <td class="desc"><?= $c['agg_last_purchase'] ? e(Jalali::format($c['agg_last_purchase'], 'date')) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr><td colspan="6" style="text-align:left;font-weight:800">جمع مجموع خرید</td><td colspan="2" dir="ltr" style="font-weight:800"><?= Money::format($totalLtv, null, false) ?></td><td colspan="2"></td></tr>
    </tfoot>
  </table>

  <h2 style="font-size:14px;margin:16px 0 8px;border-bottom:2px solid #222;padding-bottom:6px">پیوست: محصولات خریداری‌شده هر مشتری</h2>
  <table class="items" style="font-size:10.5px">
    <thead><tr><th class="desc">مشتری</th><th>شماره فاکتور</th><th>تاریخ</th><th class="desc">محصول</th><th>تعداد</th><th>مبلغ سطر</th></tr></thead>
    <tbody>
      <?php foreach (array_slice($itemsSheet, 1) as $item): ?>
        <tr>
          <td class="desc"><?= e($item[0]) ?></td>
          <td><?= e($item[1]) ?></td>
          <td><?= e($item[2]) ?></td>
          <td class="desc"><?= e($item[3]) ?></td>
          <td><?= fa_digits((int)$item[4]) ?></td>
          <td dir="ltr"><?= Money::format((int)$item[5], null, false) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($itemsSheet) <= 1): ?><tr><td colspan="6">موردی ثبت نشده است.</td></tr><?php endif; ?>
    </tbody>
  </table>

  <div class="inv-foot">این گزارش از سامانهٔ مدیریت کارخانه گز تولید شده است — <?= e($s['brand_invoice_footer'] ?? '') ?></div>
</div>

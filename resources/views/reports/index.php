<?php
/** @var bool $isRep */
/** @var string $from */
/** @var string $to */
/** @var string $fromLabel */
/** @var string $toLabel */
/** @var int $totalSales */
/** @var int $invoiceCount */
/** @var int $avgBasket */
/** @var int $unpaidTotal */
/** @var array $trendLabels */
/** @var array $trendValues */
/** @var array $channels */
/** @var array $channelCounts */
/** @var array $channelLabels */
/** @var array $topProducts */
/** @var array $leaderboard */
use App\Support\SvgChart;
use App\Support\PersianText;
?>
<div class="page-head">
  <h1>گزارش‌های فروش<?= $isRep ? ' <span class="muted small">(فروش‌های شما)</span>' : '' ?></h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/reports/export?from=' . urlencode($from) . '&to=' . urlencode($to))) ?>">⬇ خروجی CSV</a>
  </div>
</div>

<form class="filters" method="get" action="<?= e(url('/reports')) ?>">
  <label class="field"><span>از تاریخ <span class="muted small">(جلالی)</span></span>
    <input class="input" type="text" name="from" value="<?= e($from !== '' ? $from : $fromLabel) ?>" dir="ltr" style="text-align:left" placeholder="1404/01/01" inputmode="numeric">
  </label>
  <label class="field"><span>تا تاریخ</span>
    <input class="input" type="text" name="to" value="<?= e($to !== '' ? $to : $toLabel) ?>" dir="ltr" style="text-align:left" placeholder="1404/12/29" inputmode="numeric">
  </label>
  <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">نمایش گزارش</button></div>
</form>

<div class="kpi-grid">
  <div class="kpi-card"><div class="kpi-card__label">مجموع فروش</div><div class="kpi-card__value"><?= fa_money($totalSales) ?></div></div>
  <div class="kpi-card accent-slate"><div class="kpi-card__label">تعداد فاکتور</div><div class="kpi-card__value"><?= fa_digits($invoiceCount) ?></div></div>
  <div class="kpi-card accent-saffron"><div class="kpi-card__label">میانگین سبد خرید</div><div class="kpi-card__value"><?= fa_money($avgBasket) ?></div></div>
  <div class="kpi-card accent-danger"><div class="kpi-card__label">معوقات (پرداخت‌نشده/بخشی)</div><div class="kpi-card__value"><?= fa_money($unpaidTotal) ?></div></div>
</div>

<div class="dashboard-columns">
  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">روند فروش روزانه</h2>
      <?php if ($trendLabels): ?>
        <div style="overflow-x:auto"><?= SvgChart::bar($trendLabels, $trendValues, 200) ?></div>
      <?php else: ?>
        <p class="muted small">در این بازه فاکتوری ثبت نشده است.</p>
      <?php endif; ?>
    </div>

    <div class="card">
      <h2 class="card-title">۱۰ محصول پرفروش (بر اساس مبلغ)</h2>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>محصول</th><th>تعداد فروش</th><th>مبلغ فروش</th></tr></thead>
          <tbody>
            <?php if (!$topProducts): ?><tr class="empty-row"><td colspan="3">داده‌ای در این بازه نیست.</td></tr><?php endif; ?>
            <?php foreach ($topProducts as $i => $p): ?>
              <tr>
                <td><span class="muted"><?= fa_digits($i + 1) ?>.</span> <?= e($p['name']) ?></td>
                <td dir="ltr" style="text-align:center"><?= fa_digits($p['qty']) ?></td>
                <td><?= fa_money((int)$p['revenue']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">سهم کانال‌های فروش</h2>
      <div style="overflow-x:auto"><?= SvgChart::horizontalBar(['حضوری', 'اینترنتی', 'سازمانی'], [(int)$channels['in_person'], (int)$channels['online'], (int)$channels['b2b']]) ?></div>
      <table class="table" style="margin-top:8px">
        <thead><tr><th>کانال</th><th>مبلغ</th><th>تعداد</th></tr></thead>
        <tbody>
          <?php foreach ($channelLabels as $key => $label): ?>
            <tr>
              <td><span class="badge badge-<?= e($key) ?>"><?= e($label) ?></span></td>
              <td><?= fa_money((int)$channels[$key]) ?></td>
              <td dir="ltr" style="text-align:center"><?= fa_digits($channelCounts[$key]) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if (!$isRep && $leaderboard): ?>
    <div class="card">
      <h2 class="card-title">رتبه‌بندی فروشندگان</h2>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>فروشنده</th><th>فاکتور</th><th>فروش</th></tr></thead>
          <tbody>
            <?php foreach ($leaderboard as $i => $row): ?>
              <tr>
                <td><?php if ($i < 3): ?><span class="badge badge-warning"><?= fa_digits($i + 1) ?></span><?php else: ?><span class="muted small"><?= fa_digits($i + 1) ?>.</span><?php endif; ?> <?= e($row['full_name']) ?></td>
                <td dir="ltr" style="text-align:center"><?= fa_digits($row['cnt']) ?></td>
                <td><?= fa_money((int)$row['sales']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

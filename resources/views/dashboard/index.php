<?php
/** @var int $salesToday */
/** @var int $salesMonth */
/** @var int $invoiceCountMonth */
/** @var int $receivable */
/** @var int $customerNewMonth */
/** @var int $customerTotal */
/** @var int $lowStock */
/** @var array $channelTotals */
/** @var array $chartLabels */
/** @var array $chartValues */
/** @var array $latest */
/** @var bool $isRep */
/** @var array $followUps */
/** @var int $stagnantCount */
use App\Support\Money;
use App\Support\Jalali;
use App\Support\SvgChart;

$channelLabels = ['in_person' => 'حضوری', 'online' => 'اینترنتی', 'b2b' => 'سازمانی'];
$channelMax = max(1, max($channelTotals ?: [1]));
$unit = Money::unitLabel();
?>
<div class="page-head">
  <h1>داشبورد</h1>
  <div class="actions">
    <a class="btn btn-primary" href="<?= e(url('/sales/invoices/new')) ?>">+ فاکتور جدید</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-card__label">فروش امروز</div>
    <div class="kpi-card__value"><?= fa_money($salesToday) ?></div>
  </div>
  <div class="kpi-card accent-saffron">
    <div class="kpi-card__label">فروش این ماه <span class="muted small">(<?= fa_digits($invoiceCountMonth) ?> فاکتور)</span></div>
    <div class="kpi-card__value"><?= fa_money($salesMonth) ?></div>
  </div>
  <div class="kpi-card accent-danger">
    <div class="kpi-card__label">مطالبات معوق (پرداخت‌نشده/بخشی)</div>
    <div class="kpi-card__value"><?= fa_money($receivable) ?></div>
  </div>
  <div class="kpi-card accent-slate">
    <div class="kpi-card__label">مشتریان جدید این ماه</div>
    <div class="kpi-card__value"><?= fa_digits($customerNewMonth) ?> <span class="muted" style="font-size:.8rem">/ کل <?= fa_digits($customerTotal) ?></span></div>
  </div>
</div>

<div class="dashboard-columns">
  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">فروش ۱۴ روز اخیر (تومان — روز جلالی)</h2>
      <div style="overflow-x:auto"><?= SvgChart::bar($chartLabels, $chartValues, 190) ?></div>
    </div>

    <div class="card">
      <h2 class="card-title">آخرین فاکتورها</h2>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>شماره</th><th>مشتری</th><th>مبلغ</th><th>پرداخت</th><th>زمان</th></tr></thead>
          <tbody>
          <?php if (!$latest): ?>
            <tr class="empty-row"><td colspan="5">هنوز فاکتوری ثبت نشده است.</td></tr>
          <?php endif; ?>
          <?php foreach ($latest as $inv): ?>
            <tr>
              <td dir="ltr"><a href="<?= e(url('/sales/invoices/' . $inv['id'])) ?>"><code><?= e($inv['number']) ?></code></a></td>
              <td><?= e($inv['customer_name']) ?></td>
              <td><?= fa_money((int)$inv['grand_total']) ?></td>
              <td><span class="badge badge-<?= e($inv['payment_status']) ?>"><?= e(['paid' => 'پرداخت‌شده', 'partial' => 'بخشی', 'unpaid' => 'پرداخت‌نشده'][$inv['payment_status']] ?? $inv['payment_status']) ?></span></td>
              <td class="muted"><?= e(fa_date($inv['created_at'], 'datetime')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">فروش این ماه به تفکیک کانال</h2>
      <?php foreach ($channelLabels as $key => $label): ?>
        <?php $v = (int)($channelTotals[$key] ?? 0); $pct = (int)round($v / $channelMax * 100); ?>
        <div style="margin-bottom:10px">
          <div class="flex-between"><span class="small"><?= e($label) ?></span><span class="small muted"><?= fa_money($v) ?></span></div>
          <div class="stat-bar" aria-hidden="true"><span style="width:<?= $pct ?>%"></span></div>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($lowStock > 0): ?>
    <div class="alert alert-error" style="margin-bottom:var(--space-4)">
      <b><?= fa_digits($lowStock) ?> قلم کالا به حداقل موجودی رسیده‌اند.</b><br>
      <a href="<?= e(url('/products')) ?>">محصولات و موجودی ←</a>
    </div>
    <?php endif; ?>

    <?php if ($isRep): ?>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">پیگیری‌های باز شما <span class="badge badge-muted"><?= fa_digits(count($followUps)) ?></span></h2>
      <?php if (!$followUps): ?>
        <p class="muted small">پیگیری بازی ثبت نشده است. از صفحهٔ هر مشتری می‌توانید یادآور پیگیری بسازید.</p>
      <?php else: ?>
        <ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:8px">
          <?php foreach ($followUps as $f): ?>
            <li style="border:1px solid var(--color-border);border-radius:10px;padding:8px 10px">
              <div class="flex-between"><a href="<?= e(url('/customers/' . $f['customer_id'])) ?>"><b><?= e($f['customer_name']) ?></b></a><?php if ($f['due_at']): ?><span class="badge badge-warning"><?= e(fa_date($f['due_at'], 'date')) ?></span><?php endif; ?></div>
              <div class="small muted" style="margin-top:4px"><?= e(mb_strimwidth($f['body'], 0, 90, '…')) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <div class="kpi-card">
      <div class="kpi-card__label">مشتریان بدون خرید ۹۰ روز اخیر</div>
      <div class="kpi-card__value"><?= fa_digits($stagnantCount) ?></div>
      <div class="hint"><a href="<?= e(url('/customers')) ?>">مشاهدهٔ لیست مشتریان ←</a></div>
    </div>
    <?php endif; ?>
  </div>
</div>

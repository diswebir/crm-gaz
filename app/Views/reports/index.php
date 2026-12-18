<?php
$curr = (string) ($currencyCode ?? 'IRT');
$kpi = $summary['kpi'];
$chLabels = ['in_person' => 'فروش حضوری', 'online' => 'فروش آنلاین', 'b2b' => 'سازمانی (B2B)'];
$qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== ''));
$chartData = [
    'monthlyLabels' => array_map(static fn(array $m): string => (string) $m['label'], $summary['monthly']),
    'monthlyTotals' => array_map(static fn(array $m): int => (int) $m['total'], $summary['monthly']),
    'channelLabels' => array_values($chLabels),
    'channelTotals' => [
        (int) ($summary['channels']['in_person']['total'] ?? 0),
        (int) ($summary['channels']['online']['total'] ?? 0),
        (int) ($summary['channels']['b2b']['total'] ?? 0),
    ],
    'prodLabels' => array_map(static fn(array $p): string => mb_substr((string) $p['name'], 0, 28), array_slice($summary['top_products'], 0, 8)),
    'prodTotals' => array_map(static fn(array $p): int => (int) $p['total'], array_slice($summary['top_products'], 0, 8)),
];
?>
<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">گزارش‌ها و تحلیل فروش</h1>
      <p class="text-xs text-ink-muted mt-1">تحلیل گرافیکی و جدولی بر اساس فاکتورهای قطعی (محدوده دسترسی شما)</p>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <a href="<?= e(url('/reports/export-sales?format=xlsx' . ($qs ? '&' . $qs : ''))) ?>" class="btn-secondary text-xs">
        <?= icon('download', 'w-4 h-4') ?> خروجی اکسل
      </a>
      <a href="<?= e(url('/reports/export-sales?format=csv' . ($qs ? '&' . $qs : ''))) ?>" class="btn-secondary text-xs">
        <?= icon('download', 'w-4 h-4') ?> CSV
      </a>
      <button type="button" onclick="window.print()" class="btn-ghost border border-line text-xs">
        <?= icon('printer', 'w-4 h-4') ?> چاپ
      </button>
    </div>
  </div>

  <!-- Filters -->
  <form method="get" action="<?= e(url('/reports')) ?>" class="card card-body py-3.5">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
      <div><label class="label">از تاریخ (شمسی)</label><input name="from" dir="ltr" value="<?= e($filters['from']) ?>" placeholder="1405/01/01" class="input text-xs num"></div>
      <div><label class="label">تا تاریخ (شمسی)</label><input name="to" dir="ltr" value="<?= e($filters['to']) ?>" placeholder="1405/12/29" class="input text-xs num"></div>
      <?php if ($canViewAll): ?>
        <div>
          <label class="label">کارشناس فروش</label>
          <select name="salesperson_id" class="select text-xs">
            <option value="">همه کارشناسان</option>
            <?php foreach ($staffList as $s): ?>
              <option value="<?= (int) $s['id'] ?>" <?= (string) $filters['salesperson_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="flex items-center gap-2">
        <button type="submit" class="btn-primary flex-1 text-xs">اعمال فیلتر</button>
        <a href="<?= e(url('/reports')) ?>" class="btn-ghost text-xs">پاک‌سازی</a>
      </div>
    </div>
  </form>

  <!-- KPI Cards -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">کل فروش قطعی</div>
      <div class="text-lg font-bold text-ink num mt-1"><?= e(money((int) $kpi['total_revenue'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted num mt-0.5"><?= e(fa((int) $kpi['invoice_count'])) ?> فاکتور</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">وصول‌شده</div>
      <div class="text-lg font-bold text-emerald-600 num mt-1"><?= e(money((int) $kpi['total_collected'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted num mt-0.5">مانده مطالبات: <?= e(money((int) $kpi['total_receivable'], $curr, false)) ?></div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">میانگین هر سفارش</div>
      <div class="text-lg font-bold text-ink num mt-1"><?= e(money((int) $kpi['avg_order_value'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted num mt-0.5"><?= e(fa((int) $kpi['active_customers'])) ?> مشتری فعال</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">جمع تخفیف و مالیات</div>
      <div class="text-sm font-bold text-ink num mt-1">تخفیف: <?= e(money((int) $kpi['total_discount'], $curr, false)) ?></div>
      <div class="text-[11px] text-ink-muted num mt-0.5">مالیات: <?= e(money((int) $kpi['total_tax'], $curr, false)) ?></div>
    </div>
  </div>

  <!-- Charts -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="lg:col-span-2 card">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">روند فروش ۶ ماه شمسی اخیر</h2></div>
      <div class="card-body h-72"><canvas id="chartMonthly"></canvas></div>
    </div>
    <div class="card">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">سهم کانال‌های فروش</h2></div>
      <div class="card-body h-72"><canvas id="chartChannels"></canvas></div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="card">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">پرفروش‌ترین محصولات</h2></div>
      <div class="card-body h-72"><canvas id="chartProducts"></canvas></div>
    </div>

    <div class="card overflow-hidden">
      <div class="card-header"><h2 class="font-bold text-sm text-ink"><?= $canViewAll ? 'عملکرد به تفکیک کارشناس' : 'جدول محصولات پرفروش' ?></h2></div>
      <div class="overflow-x-auto">
        <table class="data-table text-xs">
          <?php if ($canViewAll): ?>
            <thead><tr><th>کارشناس</th><th>تعداد</th><th>فروش کل</th><th>وصول‌شده</th></tr></thead>
            <tbody>
              <?php foreach ($summary['by_staff'] as $st): ?>
                <tr>
                  <td class="font-semibold"><?= e($st['name'] ?: '—') ?></td>
                  <td class="num"><?= e(fa((int) $st['cnt'])) ?></td>
                  <td class="num font-bold"><?= e(money((int) $st['total'], $curr, false)) ?></td>
                  <td class="num text-emerald-600"><?= e(money((int) $st['collected'], $curr, false)) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($summary['by_staff'])): ?><tr><td colspan="4" class="text-center py-6 text-ink-muted">داده‌ای ثبت نشده است.</td></tr><?php endif; ?>
            </tbody>
          <?php else: ?>
            <thead><tr><th>محصول</th><th>تعداد</th><th>فروش</th></tr></thead>
            <tbody>
              <?php foreach ($summary['top_products'] as $pr): ?>
                <tr>
                  <td class="font-semibold"><?= e($pr['name']) ?></td>
                  <td class="num"><?= e(fa((int) $pr['qty'])) ?></td>
                  <td class="num font-bold"><?= e(money((int) $pr['total'], $curr, false)) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($summary['top_products'])): ?><tr><td colspan="3" class="text-center py-6 text-ink-muted">داده‌ای ثبت نشده است.</td></tr><?php endif; ?>
            </tbody>
          <?php endif; ?>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="<?= e(asset('/assets/js/chart.min.js')) ?>"></script>
<script>
(function () {
  if (typeof Chart === 'undefined') return;
  const d = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE) ?>;
  const cs = getComputedStyle(document.documentElement);
  const ink = cs.getPropertyValue('--ink').trim() || '#0f172a';
  const muted = cs.getPropertyValue('--ink-muted').trim() || '#64748b';
  const primary = cs.getPropertyValue('--primary').trim() || '#2f6f3e';
  Chart.defaults.font.family = 'Vazirmatn, sans-serif';
  Chart.defaults.color = muted;

  new Chart(document.getElementById('chartMonthly'), {
    type: 'line',
    data: {
      labels: d.monthlyLabels,
      datasets: [{ label: 'فروش', data: d.monthlyTotals, borderColor: primary, backgroundColor: primary + '22', fill: true, tension: 0.35 }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
  });

  new Chart(document.getElementById('chartChannels'), {
    type: 'doughnut',
    data: {
      labels: d.channelLabels,
      datasets: [{ data: d.channelTotals, backgroundColor: ['#10b981', '#0ea5e9', '#f59e0b'] }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
  });

  new Chart(document.getElementById('chartProducts'), {
    type: 'bar',
    data: {
      labels: d.prodLabels,
      datasets: [{ label: 'مبلغ فروش', data: d.prodTotals, backgroundColor: primary, borderRadius: 6 }]
    },
    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
  });
})();
</script>

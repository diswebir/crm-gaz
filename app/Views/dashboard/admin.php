<?php
use App\Services\CustomerService;

$curr = (string) ($currencyCode ?? 'IRT');
$channelMap = [];
foreach ($stats['channel_breakdown'] as $row) {
    $channelMap[$row['channel']] = ['cnt' => (int) $row['cnt'], 'total' => (int) $row['total']];
}
$monthTotalForBar = max(1, (int) $stats['month_sales']);
?>
<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">داشبورد مدیریت</h1>
      <p class="text-xs text-ink-muted mt-1 num">امروز <?= e(fa($todayLabel)) ?> — نمای کلی فروش و انبار</p>
    </div>
    <div class="flex items-center gap-2">
      <a href="<?= e(url('/customers/create')) ?>" class="btn-secondary text-xs"><?= icon('plus', 'w-4 h-4') ?><span>مشتری جدید</span></a>
      <a href="<?= e(url('/invoices/create')) ?>" class="btn-primary text-xs"><?= icon('plus', 'w-4 h-4') ?><span>صدور فاکتور</span></a>
    </div>
  </div>

  <!-- KPI Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">فروش امروز (قطعی)</div>
      <div class="text-lg font-bold text-primary mt-1.5 num"><?= e(money((int) $stats['today_sales'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num"><?= e(fa($stats['today_count'])) ?> فاکتور صادرشده</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">فروش ماه جاری (قطعی)</div>
      <div class="text-lg font-bold text-ink mt-1.5 num"><?= e(money((int) $stats['month_sales'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num"><?= e(fa($stats['month_count'])) ?> فاکتور قطعی</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">کل مشتریان فعال</div>
      <div class="text-lg font-bold text-ink mt-1.5 num"><?= e(fa($stats['total_customers'])) ?></div>
      <div class="text-[11px] text-emerald-600 mt-1 num">+ <?= e(fa($stats['month_new_customers'])) ?> مشتری جدید این ماه</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">مطالبات باز / پیش‌فاکتورها</div>
      <div class="text-lg font-bold <?= (int) $stats['unpaid_total'] > 0 ? 'text-amber-600' : 'text-emerald-600' ?> mt-1.5 num"><?= e(money((int) $stats['unpaid_total'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num"><?= e(fa($stats['open_proformas'])) ?> پیش‌فاکتور پیش‌نویس</div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Recent Invoices -->
    <div class="card overflow-hidden lg:col-span-2">
      <div class="card-header flex items-center justify-between">
        <h2 class="font-bold text-sm text-ink">آخرین فاکتورها و پیش‌فاکتورها</h2>
        <a href="<?= e(url('/invoices')) ?>" class="text-xs text-primary hover:underline">مشاهده همه</a>
      </div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th>شماره</th>
              <th>مشتری</th>
              <th>فروشنده</th>
              <th>وضعیت</th>
              <th>مبلغ کل</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($stats['recent_invoices'])): ?>
              <tr><td colspan="5" class="text-center py-8 text-xs text-ink-muted">هنوز سندی ثبت نشده است.</td></tr>
            <?php else: ?>
              <?php foreach ($stats['recent_invoices'] as $inv): ?>
                <tr>
                  <td dir="ltr" class="font-mono text-xs font-semibold">
                    <a href="<?= e(url('/invoices/' . (int) $inv['id'])) ?>" class="hover:text-primary"><?= e($inv['invoice_number']) ?></a>
                  </td>
                  <td class="text-xs text-ink"><?= e($inv['customer_name_snapshot']) ?></td>
                  <td class="text-xs text-ink-muted"><?= e($inv['salesperson_name_snapshot']) ?></td>
                  <td>
                    <?php if ($inv['status'] === 'cancelled'): ?>
                      <span class="badge-danger">ابطال‌شده</span>
                    <?php elseif ($inv['doc_type'] === 'proforma'): ?>
                      <span class="badge-info">پیش‌فاکتور</span>
                    <?php else: ?>
                      <span class="badge-success">قطعی</span>
                    <?php endif; ?>
                  </td>
                  <td class="num text-xs font-bold"><?= e(money((int) $inv['grand_total'], (string) $inv['currency_code'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Side Widgets -->
    <div class="space-y-5">
      <!-- Channel breakdown -->
      <div class="card">
        <div class="card-header"><h2 class="font-bold text-sm text-ink">فروش ماه جاری به تفکیک کانال</h2></div>
        <div class="card-body space-y-3">
          <?php foreach (CustomerService::CHANNELS as $chKey => $chLabel): ?>
            <?php
            $info = $channelMap[$chKey] ?? ['cnt' => 0, 'total' => 0];
            $pct = $stats['month_sales'] > 0 ? min(100, (int) round(($info['total'] / $monthTotalForBar) * 100)) : 0;
            ?>
            <div class="space-y-1">
              <div class="flex justify-between text-xs">
                <span class="text-ink font-medium"><?= e($chLabel) ?> <span class="text-ink-muted num">(<?= e(fa($info['cnt'])) ?>)</span></span>
                <span class="num font-semibold text-ink"><?= e(money($info['total'], $curr)) ?></span>
              </div>
              <div class="w-full h-2 rounded-full bg-surface-muted overflow-hidden">
                <div class="h-full bg-primary rounded-full" style="width: <?= $pct ?>%"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Top Sales Reps -->
      <div class="card">
        <div class="card-header"><h2 class="font-bold text-sm text-ink">فروشندگان برتر این ماه</h2></div>
        <div class="card-body space-y-2.5 text-xs">
          <?php if (empty($stats['top_reps'])): ?>
            <p class="text-ink-muted text-center py-3">هنوز فروش قطعی ثبت نشده است.</p>
          <?php else: ?>
            <?php foreach ($stats['top_reps'] as $idx => $rep): ?>
              <div class="flex items-center justify-between border-b border-line pb-2 last:border-0 last:pb-0">
                <div class="flex items-center gap-2">
                  <span class="w-5 h-5 rounded-full bg-primary-soft text-primary flex items-center justify-center font-bold num text-[11px]"><?= e(fa($idx + 1)) ?></span>
                  <span class="font-medium text-ink"><?= e($rep['salesperson_name_snapshot']) ?></span>
                </div>
                <div class="text-left">
                  <div class="num font-bold text-ink"><?= e(money((int) $rep['total'], $curr)) ?></div>
                  <div class="text-[10px] text-ink-muted num"><?= e(fa((int) $rep['cnt'])) ?> فاکتور</div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Low Stock -->
      <div class="card">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink">هشدار کمبود موجودی</h2>
          <span class="badge-<?= (int) $stats['low_stock_count'] > 0 ? 'warning' : 'success' ?> num"><?= e(fa($stats['low_stock_count'])) ?></span>
        </div>
        <div class="card-body space-y-2 text-xs">
          <?php if (empty($stats['low_stock_products'])): ?>
            <p class="text-emerald-600 text-center py-3">موجودی تمام محصولات در وضعیت مطلوب است.</p>
          <?php else: ?>
            <?php foreach ($stats['low_stock_products'] as $p): ?>
              <a href="<?= e(url('/products/' . (int) $p['id'])) ?>" class="flex items-center justify-between hover:bg-surface-muted rounded-lg px-2 py-1.5 -mx-2">
                <span class="font-medium text-ink truncate"><?= e($p['name']) ?></span>
                <span class="num font-bold <?= (int) $p['stock_qty'] === 0 ? 'text-rose-600' : 'text-amber-600' ?> whitespace-nowrap mr-2">
                  <?= e(fa((int) $p['stock_qty'])) ?> / <?= e(fa((int) $p['low_stock_threshold'])) ?> <?= e($p['unit']) ?>
                </span>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

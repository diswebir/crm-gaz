<?php
use App\Services\CustomerService;

$curr = (string) ($currencyCode ?? 'IRT');
?>
<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">میز کار فروش</h1>
      <p class="text-xs text-ink-muted mt-1 num">خوش آمدید <?= e($currentUser['full_name'] ?? '') ?> — <?= e(fa($todayLabel)) ?></p>
    </div>
    <div class="flex items-center gap-2">
      <a href="<?= e(url('/customers/create')) ?>" class="btn-secondary text-xs"><?= icon('plus', 'w-4 h-4') ?><span>ثبت مشتری</span></a>
      <a href="<?= e(url('/invoices/create')) ?>" class="btn-primary text-xs"><?= icon('plus', 'w-4 h-4') ?><span>صدور فاکتور</span></a>
    </div>
  </div>

  <!-- Personal KPIs -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">فروش امروز من</div>
      <div class="text-lg font-bold text-primary mt-1.5 num"><?= e(money((int) $stats['today_sales'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num"><?= e(fa($stats['today_count'])) ?> فاکتور قطعی</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">فروش ماه جاری من</div>
      <div class="text-lg font-bold text-ink mt-1.5 num"><?= e(money((int) $stats['month_sales'], $curr)) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num"><?= e(fa($stats['month_count'])) ?> فاکتور قطعی</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">مشتریان اختصاصی من</div>
      <div class="text-lg font-bold text-ink mt-1.5 num"><?= e(fa($stats['my_customers'])) ?></div>
      <div class="text-[11px] text-ink-muted mt-1 num"><?= e(fa($stats['my_open_proformas'])) ?> پیش‌فاکتور باز</div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">مانده تسویه‌نشده مشتریان من</div>
      <div class="text-lg font-bold <?= (int) $stats['my_unpaid'] > 0 ? 'text-amber-600' : 'text-emerald-600' ?> mt-1.5 num"><?= e(money((int) $stats['my_unpaid'], $curr)) ?></div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="card overflow-hidden lg:col-span-2">
      <div class="card-header flex items-center justify-between">
        <h2 class="font-bold text-sm text-ink">آخرین فاکتورهای من</h2>
        <a href="<?= e(url('/invoices')) ?>" class="text-xs text-primary hover:underline">مشاهده همه</a>
      </div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th>شماره</th>
              <th>مشتری</th>
              <th>تاریخ</th>
              <th>وضعیت</th>
              <th>مبلغ کل</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($stats['recent_invoices'])): ?>
              <tr><td colspan="5" class="text-center py-8 text-xs text-ink-muted">هنوز فاکتوری صادر نکرده‌اید.</td></tr>
            <?php else: ?>
              <?php foreach ($stats['recent_invoices'] as $inv): ?>
                <tr>
                  <td dir="ltr" class="font-mono text-xs font-semibold">
                    <a href="<?= e(url('/invoices/' . (int) $inv['id'])) ?>" class="hover:text-primary"><?= e($inv['invoice_number']) ?></a>
                  </td>
                  <td class="text-xs text-ink"><?= e($inv['customer_name_snapshot']) ?></td>
                  <td class="num text-xs text-ink-muted"><?= e(jdate($inv['issued_at'], 'Y/m/d')) ?></td>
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

    <div class="card">
      <div class="card-header flex items-center justify-between">
        <h2 class="font-bold text-sm text-ink">جدیدترین مشتریان من</h2>
        <a href="<?= e(url('/customers')) ?>" class="text-xs text-primary hover:underline">همه</a>
      </div>
      <div class="card-body space-y-2.5 text-xs">
        <?php if (empty($stats['recent_customers'])): ?>
          <p class="text-ink-muted text-center py-4">هنوز مشتری ثبت نشده است.</p>
        <?php else: ?>
          <?php foreach ($stats['recent_customers'] as $c): ?>
            <a href="<?= e(url('/customers/' . (int) $c['id'])) ?>" class="block rounded-xl border border-line p-2.5 hover:bg-surface-muted transition">
              <div class="font-semibold text-ink"><?= e($c['customer_type'] === 'organization' && !empty($c['company_name']) ? $c['company_name'] . ' — ' . $c['full_name'] : $c['full_name']) ?></div>
              <div class="flex justify-between text-[11px] text-ink-muted mt-1">
                <span><?= e(CustomerService::channelLabel((string) $c['channel'])) ?></span>
                <span class="num" dir="ltr"><?= e(fa($c['phone'])) ?></span>
              </div>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

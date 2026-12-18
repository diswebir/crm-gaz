<?php
$q = (string) ($results['query'] ?? '');
$totalFound = count($results['customers']) + count($results['invoices']) + count($results['products']) + count($results['checks'] ?? []) + count($results['staff'] ?? []);
?>
<div class="space-y-5 max-w-5xl">
  <div>
    <h1 class="text-xl font-bold text-ink">جستجوی سریع</h1>
    <?php if ($q !== ''): ?>
      <p class="text-xs text-ink-muted mt-1 num">
        <?= e(fa($totalFound)) ?> نتیجه برای عبارت «<strong><?= e($q) ?></strong>»
      </p>
    <?php endif; ?>
  </div>

  <form method="get" action="<?= e(url('/search')) ?>" class="card card-body py-3.5 flex gap-2">
    <input type="text" name="q" value="<?= e($q) ?>" autofocus placeholder="نام مشتری، موبایل، شماره فاکتور، کد رهگیری، نام یا کد محصول..." class="input flex-1">
    <button type="submit" class="btn-primary">جستجو</button>
  </form>

  <?php if ($q !== '' && $totalFound === 0): ?>
    <div class="card card-body text-center py-12 text-sm text-ink-muted">
      هیچ نتیجه‌ای مطابق با سطح دسترسی شما یافت نشد.
    </div>
  <?php elseif ($q !== ''): ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
      <!-- Customers -->
      <div class="card">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink">مشتریان</h2>
          <span class="badge-neutral num"><?= e(fa(count($results['customers']))) ?></span>
        </div>
        <div class="card-body space-y-2 text-xs">
          <?php if (empty($results['customers'])): ?>
            <p class="text-ink-muted text-center py-4">موردی یافت نشد.</p>
          <?php else: ?>
            <?php foreach ($results['customers'] as $c): ?>
              <a href="<?= e(url('/customers/' . (int) $c['id'])) ?>" class="block rounded-xl border border-line p-2.5 hover:bg-surface-muted">
                <div class="font-semibold text-ink"><?= e($c['full_name']) ?></div>
                <?php if (!empty($c['company_name'])): ?>
                  <div class="text-[11px] text-ink-muted"><?= e($c['company_name']) ?></div>
                <?php endif; ?>
                <div class="text-[11px] text-ink-muted num mt-0.5" dir="ltr"><?= e(fa($c['phone'])) ?></div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Invoices -->
      <div class="card">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink">فاکتورها</h2>
          <span class="badge-neutral num"><?= e(fa(count($results['invoices']))) ?></span>
        </div>
        <div class="card-body space-y-2 text-xs">
          <?php if (empty($results['invoices'])): ?>
            <p class="text-ink-muted text-center py-4">موردی یافت نشد.</p>
          <?php else: ?>
            <?php foreach ($results['invoices'] as $inv): ?>
              <a href="<?= e(url('/invoices/' . (int) $inv['id'])) ?>" class="block rounded-xl border border-line p-2.5 hover:bg-surface-muted">
                <div class="flex justify-between font-semibold text-ink">
                  <span dir="ltr" class="font-mono"><?= e($inv['invoice_number']) ?></span>
                  <span class="num"><?= e(money((int) $inv['grand_total'], (string) $inv['currency_code'])) ?></span>
                </div>
                <div class="text-[11px] text-ink-muted mt-0.5"><?= e($inv['customer_name_snapshot']) ?></div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Products -->
      <div class="card">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink">محصولات</h2>
          <span class="badge-neutral num"><?= e(fa(count($results['products']))) ?></span>
        </div>
        <div class="card-body space-y-2 text-xs">
          <?php if (empty($results['products'])): ?>
            <p class="text-ink-muted text-center py-4">موردی یافت نشد.</p>
          <?php else: ?>
            <?php foreach ($results['products'] as $p): ?>
              <a href="<?= e(url('/products/' . (int) $p['id'])) ?>" class="block rounded-xl border border-line p-2.5 hover:bg-surface-muted">
                <div class="font-semibold text-ink"><?= e($p['name']) ?></div>
                <div class="flex justify-between text-[11px] text-ink-muted mt-0.5">
                  <span dir="ltr" class="font-mono"><?= e($p['sku']) ?></span>
                  <span class="num">موجودی: <?= e(fa((int) $p['stock_qty'])) ?></span>
                </div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if (!empty($results['checks']) || !empty($results['staff'])): ?>
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <?php if (!empty($results['checks'])): ?>
          <div class="card">
            <div class="card-header flex items-center justify-between">
              <h2 class="font-bold text-sm text-ink">چک‌ها (صیادی)</h2>
              <span class="badge-neutral num"><?= e(fa(count($results['checks']))) ?></span>
            </div>
            <div class="card-body space-y-2 text-xs">
              <?php foreach ($results['checks'] as $ch): ?>
                <a href="<?= e(url('/invoices/' . (int) $ch['invoice_id'])) ?>" class="block rounded-xl border border-line p-2.5 hover:bg-surface-muted">
                  <div class="flex justify-between font-semibold text-ink">
                    <span dir="ltr" class="font-mono"><?= e($ch['sayadi_id']) ?></span>
                    <span class="num"><?= e(money((int) $ch['amount'])) ?></span>
                  </div>
                  <div class="text-[11px] text-ink-muted mt-0.5"><?= e($ch['bank_name']) ?> — فاکتور <?= e($ch['invoice_number']) ?></div>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
        <?php if (!empty($results['staff'])): ?>
          <div class="card">
            <div class="card-header flex items-center justify-between">
              <h2 class="font-bold text-sm text-ink">کارمندان</h2>
              <span class="badge-neutral num"><?= e(fa(count($results['staff']))) ?></span>
            </div>
            <div class="card-body space-y-2 text-xs">
              <?php foreach ($results['staff'] as $st): ?>
                <a href="<?= e(url('/staff')) ?>" class="block rounded-xl border border-line p-2.5 hover:bg-surface-muted">
                  <div class="font-semibold text-ink"><?= e($st['full_name']) ?></div>
                  <div class="text-[11px] text-ink-muted mt-0.5"><?= e($st['role_name_fa']) ?> — <span dir="ltr" class="font-mono"><?= e($st['username']) ?></span></div>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

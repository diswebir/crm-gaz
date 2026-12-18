<?php
$todayIso = gmdate('Y-m-d');
?>
<div class="space-y-5 max-w-5xl">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">هشدار تاریخ انقضا و بچ‌های نزدیک انقضا</h1>
      <p class="text-xs text-ink-muted mt-1 num">بچ‌های دارای موجودی که منقضی شده یا تا <?= e(fa($days)) ?> روز آینده منقضی می‌شوند.</p>
    </div>
    <div class="flex items-center gap-2">
      <?php foreach ([15, 30, 60, 90] as $opt): ?>
        <a href="<?= e(url('/products/expiring?days=' . $opt)) ?>" class="<?= $days === $opt ? 'btn-primary' : 'btn-secondary' ?> text-xs py-1.5 px-3 num">
          <?= e(fa($opt)) ?> روزه
        </a>
      <?php endforeach; ?>
      <a href="<?= e(url('/products')) ?>" class="btn-ghost text-xs">محصولات</a>
    </div>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>محصول</th>
            <th>کد بچ / سری ساخت</th>
            <th>تاریخ تولید</th>
            <th>تاریخ انقضا</th>
            <th>باقی‌مانده</th>
            <th>وضعیت</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($batches)): ?>
            <tr>
              <td colspan="6" class="text-center py-10 text-sm text-emerald-600">
                هیچ بچ منقضی یا نزدیک انقضایی در این بازه وجود ندارد.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($batches as $b): ?>
              <?php
              $exp = (string) $b['expiry_date'];
              $diffDays = (int) floor((strtotime($exp) - strtotime($todayIso)) / 86400);
              $isExpired = $diffDays < 0;
              $isSoon = !$isExpired && $diffDays <= 10;
              ?>
              <tr>
                <td>
                  <a href="<?= e(url('/products/' . (int) $b['product_id'])) ?>" class="font-semibold text-xs text-ink hover:text-primary"><?= e($b['product_name']) ?></a>
                  <div class="text-[11px] font-mono text-ink-muted" dir="ltr"><?= e($b['product_sku']) ?></div>
                </td>
                <td dir="ltr" class="font-mono text-xs font-semibold"><?= e($b['batch_code']) ?></td>
                <td class="num text-xs text-ink-muted"><?= !empty($b['produced_date']) ? e(jdate($b['produced_date'] . ' 12:00:00', 'Y/m/d')) : '—' ?></td>
                <td class="num text-xs font-semibold"><?= e(jdate($exp . ' 12:00:00', 'Y/m/d')) ?></td>
                <td class="num text-xs font-bold"><?= e(fa((int) $b['remaining_qty'])) ?> <?= e($b['product_unit']) ?></td>
                <td>
                  <?php if ($isExpired): ?>
                    <span class="badge-danger num">منقضی‌شده (<?= e(fa(abs($diffDays))) ?> روز پیش)</span>
                  <?php elseif ($diffDays === 0): ?>
                    <span class="badge-danger">انقضا امروز</span>
                  <?php elseif ($isSoon): ?>
                    <span class="badge-warning num">بحرانی (<?= e(fa($diffDays)) ?> روز مانده)</span>
                  <?php else: ?>
                    <span class="badge-info num"><?= e(fa($diffDays)) ?> روز مانده</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

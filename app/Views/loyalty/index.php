<?php
$curr = (string) ($currencyCode ?? 'IRT');
$periods = ['today' => 'امروز', 'month' => 'ماه جاری', 'year' => 'سال جاری', 'all' => 'کل زمان'];
$medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
?>
<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">باشگاه مشتریان و جدول برترین فروشندگان</h1>
      <p class="text-xs text-ink-muted mt-1">رتبه‌بندی تجمعی عملکرد فروش و مدیریت سطوح وفاداری مشتریان</p>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <?php foreach ($periods as $k => $lbl): ?>
        <a href="<?= e(url('/loyalty?period=' . $k)) ?>" class="<?= $period === $k ? 'btn-primary' : 'btn-secondary' ?> text-xs py-1.5 px-3"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Leaderboard -->
  <div class="card overflow-hidden">
    <div class="card-header flex items-center justify-between">
      <h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('award', 'w-4 h-4 text-amber-500') ?> جدول برترین کارشناسان فروش (<?= e($periods[$period]) ?>)</h2>
      <span class="text-[11px] text-ink-muted">آمار تجمعی (بدون افشای جزئیات مشتریان)</span>
    </div>
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>رتبه</th>
            <th>نام کارشناس</th>
            <th>نقش</th>
            <th>تعداد فاکتور</th>
            <th>مشتریان منحصربه‌فرد</th>
            <th>مجموع فروش</th>
            <th>امتیاز</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($leaderboard as $row): ?>
            <tr class="<?= ((int) $row['user_id'] === (int) ($currentUser['id'] ?? 0)) ? 'bg-primary-soft/40' : '' ?>">
              <td class="num font-bold"><?= $medals[$row['rank']] ?? e(fa($row['rank'])) ?></td>
              <td class="font-semibold text-ink"><?= e($row['full_name']) ?></td>
              <td class="text-xs text-ink-muted"><?= e($row['role_name_fa']) ?></td>
              <td class="num text-xs"><?= e(fa($row['invoice_count'])) ?></td>
              <td class="num text-xs"><?= e(fa($row['unique_customers'])) ?></td>
              <td class="num text-xs font-bold text-ink"><?= e(money((int) $row['total_sales'], $curr)) ?></td>
              <td><span class="badge-primary num font-bold"><?= e(fa($row['points'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Loyalty tiers distribution -->
  <div class="space-y-3">
    <div class="flex items-center justify-between gap-3">
      <h2 class="font-bold text-base text-ink">سطوح وفاداری باشگاه مشتریان</h2>
      <?php if ($canManage): ?>
        <form method="post" action="<?= e(url('/loyalty/recalculate')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn-secondary text-xs"><?= icon('refresh', 'w-3.5 h-3.5') ?> بازمحاسبه سطح همه مشتریان</button>
        </form>
      <?php endif; ?>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <?php foreach ($distribution as $d): ?>
        <div class="card card-body border-t-4 space-y-2" style="border-top-color: <?= e($d['color_hex']) ?>">
          <div class="flex items-center justify-between">
            <span class="font-bold text-ink"><?= e($d['name_fa']) ?></span>
            <span class="badge-neutral num"><?= e(fa((int) $d['member_count'])) ?> عضو</span>
          </div>
          <div class="text-xs text-ink-muted space-y-1 num">
            <div>حداقل خرید: <strong class="text-ink"><?= e(money((int) $d['min_spend'], $curr)) ?></strong></div>
            <div>حداقل سفارش: <strong class="text-ink"><?= e(fa((int) $d['min_orders'])) ?></strong></div>
            <div>تخفیف پیشنهادی: <strong class="text-emerald-600"><?= e(fa((float) $d['discount_percent'])) ?>٪</strong></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($canManage): ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
      <div class="lg:col-span-2 card overflow-hidden">
        <div class="card-header"><h3 class="font-bold text-sm text-ink">مدیریت سطوح</h3></div>
        <div class="overflow-x-auto">
          <table class="data-table text-xs">
            <thead>
              <tr><th>عنوان</th><th>شناسه</th><th>حداقل خرید</th><th>حداقل سفارش</th><th>تخفیف</th><th>اولویت</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($tiers as $t): ?>
                <tr>
                  <td class="font-semibold"><span class="inline-block w-2.5 h-2.5 rounded-full ml-1.5" style="background: <?= e($t['color_hex']) ?>"></span><?= e($t['name_fa']) ?></td>
                  <td dir="ltr" class="font-mono text-ink-muted"><?= e($t['slug']) ?></td>
                  <td class="num"><?= e(money((int) $t['min_spend'], $curr, false)) ?></td>
                  <td class="num"><?= e(fa((int) $t['min_orders'])) ?></td>
                  <td class="num"><?= e(fa((float) $t['discount_percent'])) ?>٪</td>
                  <td class="num"><?= e(fa((int) $t['priority'])) ?></td>
                  <td class="text-left">
                    <form method="post" action="<?= e(url('/loyalty/tiers/' . (int) $t['id'] . '/delete')) ?>" onsubmit="return confirm('حذف این سطح؟');">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-ghost p-1 text-rose-600"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <form method="post" action="<?= e(url('/loyalty/tiers')) ?>" class="card card-body space-y-3 text-xs">
        <?= csrf_field() ?>
        <h3 class="font-bold text-sm text-ink">افزودن سطح جدید</h3>
        <div><label class="label">عنوان فارسی *</label><input name="name_fa" required class="input text-xs" placeholder="مثلاً: VIP پلاتینیوم"></div>
        <div class="grid grid-cols-2 gap-2">
          <div><label class="label">شناسه انگلیسی *</label><input name="slug" dir="ltr" required class="input text-xs font-mono" placeholder="platinum"></div>
          <div><label class="label">رنگ نشان</label><input name="color_hex" type="color" value="#7c3aed" class="input h-9 p-1"></div>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div><label class="label">حداقل خرید (تومان)</label><input name="min_spend" type="number" min="0" dir="ltr" value="0" class="input text-xs num"></div>
          <div><label class="label">حداقل سفارش</label><input name="min_orders" type="number" min="0" dir="ltr" value="0" class="input text-xs num"></div>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div><label class="label">درصد تخفیف</label><input name="discount_percent" type="number" min="0" max="100" step="0.5" dir="ltr" value="0" class="input text-xs num"></div>
          <div><label class="label">اولویت (بیشتر=بالاتر)</label><input name="priority" type="number" dir="ltr" value="50" class="input text-xs num"></div>
        </div>
        <button type="submit" class="btn-primary w-full text-xs">ایجاد سطح</button>
      </form>
    </div>
  <?php endif; ?>
</div>

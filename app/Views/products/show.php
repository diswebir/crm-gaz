<?php
use App\Repositories\InventoryMovementRepository;

$canManage = in_array('products.manage', (array) ($currentPermissions ?? []), true);
$curr = (string) ($currencyCode ?? 'IRT');
$pid = (int) $product['id'];
$stock = (int) $product['stock_qty'];
$threshold = (int) $product['low_stock_threshold'];
$isOut = $stock <= 0;
$isLow = !$isOut && $stock <= $threshold;
?>
<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <div class="flex items-center gap-2 flex-wrap">
        <h1 class="text-xl font-bold text-ink"><?= e($product['name']) ?></h1>
        <span class="<?= (int) $product['is_active'] === 1 ? 'badge-success' : 'badge-neutral' ?>">
          <?= (int) $product['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?>
        </span>
      </div>
      <p class="text-xs text-ink-muted mt-1 font-mono" dir="ltr">SKU: <?= e($product['sku']) ?></p>
    </div>
    <div class="flex items-center gap-2">
      <a href="<?= e(url('/products')) ?>" class="btn-secondary">فهرست محصولات</a>
      <?php if ($canManage): ?>
        <a href="<?= e(url('/products/' . $pid . '/edit')) ?>" class="btn-primary">
          <?= icon('edit', 'w-4 h-4') ?>
          <span>ویرایش</span>
        </a>
        <form method="post" action="<?= e(url('/products/' . $pid . '/delete')) ?>" onsubmit="return confirm('آیا از حذف نرم این محصول مطمئن هستید؟');">
          <?= csrf_field() ?>
          <button type="submit" class="btn-danger"><?= icon('trash', 'w-4 h-4') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- KPI cards -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">موجودی فعلی</div>
      <div class="text-2xl font-bold num mt-1 <?= $isOut ? 'text-rose-600' : ($isLow ? 'text-amber-600' : 'text-ink') ?>">
        <?= e(fa($stock)) ?> <span class="text-xs font-normal text-ink-muted"><?= e($product['unit']) ?></span>
      </div>
      <div class="text-[11px] text-ink-muted mt-1 num">آستانه هشدار: <?= e(fa($threshold)) ?></div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">قیمت حضوری</div>
      <div class="text-lg font-bold num text-ink mt-1"><?= e(money((int) $product['price_retail'], $curr)) ?></div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">قیمت اینترنتی</div>
      <div class="text-lg font-bold num text-ink mt-1">
        <?= (int) $product['price_online'] > 0 ? e(money((int) $product['price_online'], $curr)) : 'معادل حضوری' ?>
      </div>
    </div>
    <div class="card card-body py-4">
      <div class="text-xs text-ink-muted">قیمت عمده / B2B</div>
      <div class="text-lg font-bold num text-ink mt-1">
        <?= (int) $product['price_wholesale'] > 0 ? e(money((int) $product['price_wholesale'], $curr)) : 'معادل حضوری' ?>
      </div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Ledger -->
    <div class="lg:col-span-2 card overflow-hidden">
      <div class="card-header">
        <h2 class="font-bold text-sm text-ink">کاردکس و گردش موجودی انبار</h2>
      </div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th>تاریخ و ساعت</th>
              <th>تغییر</th>
              <th>قبل → بعد</th>
              <th>علت</th>
              <th>ثبت‌کننده</th>
              <th>توضیح</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($ledger['items'])): ?>
              <tr>
                <td colspan="6" class="text-center py-8 text-xs text-ink-muted">هنوز هیچ گردش موجودی برای این محصول ثبت نشده است.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($ledger['items'] as $m): ?>
                <?php $chg = (int) $m['change_qty']; ?>
                <tr>
                  <td class="num text-xs text-ink-muted whitespace-nowrap"><?= e(jdate($m['created_at'], 'Y/m/d H:i')) ?></td>
                  <td class="num font-bold <?= $chg > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>" dir="ltr">
                    <?= $chg > 0 ? '+' . e(fa($chg)) : e(fa($chg)) ?>
                  </td>
                  <td class="num text-xs text-ink-muted"><?= e(fa((int) $m['qty_before'])) ?> ← <?= e(fa((int) $m['qty_after'])) ?></td>
                  <td class="text-xs"><?= e(InventoryMovementRepository::reasonLabel((string) $m['reason'])) ?></td>
                  <td class="text-xs text-ink-muted"><?= e($m['actor_name'] ?? 'سیستم') ?></td>
                  <td class="text-xs text-ink-muted"><?= e($m['note'] ?? '—') ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php
      $pagination = [
          'page' => $ledger['page'],
          'last_page' => $ledger['last_page'],
          'total' => $ledger['total'],
          'base_url' => url('/products/' . $pid),
      ];
      require __DIR__ . '/../partials/pagination.php';
      ?>
    </div>

    <!-- Side column: adjust stock + specs -->
    <div class="space-y-5">
      <?php if ($canManage): ?>
        <div class="card">
          <div class="card-header">
            <h2 class="font-bold text-sm text-ink">تعدیل دستی موجودی</h2>
          </div>
          <div class="card-body">
            <form method="post" action="<?= e(url('/products/' . $pid . '/adjust-stock')) ?>" class="space-y-3" x-data="{ reason: 'restock' }">
              <?= csrf_field() ?>
              <div>
                <label class="label" for="reason">نوع عملیات</label>
                <select id="reason" name="reason" x-model="reason" class="select">
                  <option value="restock">شارژ انبار (افزایش +)</option>
                  <option value="damage">ضایعات / خرابی (کاهش -)</option>
                  <option value="adjustment">اصلاح انبارگردانی (مثبت یا منفی)</option>
                </select>
              </div>
              <div>
                <label class="label" for="quantity">تعداد</label>
                <input id="quantity" name="quantity" type="text" dir="ltr" required class="input num <?= has_error('quantity') ? 'input-error' : '' ?>" :placeholder="reason === 'adjustment' ? 'مثلاً -3 یا 5' : 'مثلاً 20'">
                <?= field_error('quantity') ?>
              </div>
              <div>
                <label class="label" for="note">توضیح (اختیاری)</label>
                <input id="note" name="note" type="text" class="input" placeholder="مثلاً: تولید شیفت صبح">
              </div>
              <button type="submit" class="btn-primary w-full">ثبت تغییر موجودی</button>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="card-header">
          <h2 class="font-bold text-sm text-ink">مشخصات فنی گز</h2>
        </div>
        <div class="card-body space-y-2.5 text-xs">
          <div class="flex justify-between"><span class="text-ink-muted">نوع گز:</span><span class="font-medium text-ink"><?= e($product['gaz_type'] ?: '—') ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">نوع مغز:</span><span class="font-medium text-ink"><?= e($product['nut_type'] ?: '—') ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">درصد مغز:</span><span class="font-medium text-ink num"><?= $product['nut_percentage'] !== null ? e(fa($product['nut_percentage'])) . '٪' : '—' ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">وزن خالص:</span><span class="font-medium text-ink num"><?= $product['weight_grams'] !== null ? e(fa($product['weight_grams'])) . ' گرم' : '—' ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">بسته‌بندی:</span><span class="font-medium text-ink"><?= e($product['packaging_type'] ?: '—') ?></span></div>
          <div class="flex justify-between"><span class="text-ink-muted">تاریخ ثبت:</span><span class="font-medium text-ink num"><?= e(jdate($product['created_at'], 'Y/m/d')) ?></span></div>
          <?php if (!empty($product['description'])): ?>
            <div class="pt-2 border-t border-line text-ink-muted leading-relaxed"><?= nl2br(e($product['description'])) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Batches & Expiry (ENH-01) -->
      <div class="card">
        <div class="card-header flex items-center justify-between">
          <h2 class="font-bold text-sm text-ink">بچ‌ها و تاریخ انقضا</h2>
          <a href="<?= e(url('/products/expiring')) ?>" class="text-xs text-primary hover:underline">گزارش انقضا</a>
        </div>
        <div class="card-body space-y-3 text-xs">
          <?php if (empty($batches)): ?>
            <p class="text-ink-muted text-center py-2">هنوز هیچ سری تولیدی ثبت نشده است.</p>
          <?php else: ?>
            <?php $todayIso = gmdate('Y-m-d'); ?>
            <div class="space-y-2">
              <?php foreach ($batches as $b): ?>
                <?php
                $exp = (string) $b['expiry_date'];
                $diff = (int) floor((strtotime($exp) - strtotime($todayIso)) / 86400);
                $badgeCls = $diff < 0 ? 'badge-danger' : ($diff <= 30 ? 'badge-warning' : 'badge-success');
                ?>
                <div class="rounded-xl border border-line p-2.5 space-y-1.5">
                  <div class="flex items-center justify-between gap-2">
                    <span dir="ltr" class="font-mono font-bold text-ink"><?= e($b['batch_code']) ?></span>
                    <span class="<?= $badgeCls ?> num"><?= $diff < 0 ? 'منقضی' : e(fa($diff)) . ' روز' ?></span>
                  </div>
                  <div class="flex justify-between text-[11px] text-ink-muted num">
                    <span>انقضا: <?= e(jdate($exp . ' 12:00:00', 'Y/m/d')) ?></span>
                    <span>مانده: <strong class="text-ink"><?= e(fa((int) $b['remaining_qty'])) ?></strong> / <?= e(fa((int) $b['initial_qty'])) ?></span>
                  </div>
                  <?php if ($canManage): ?>
                    <div class="flex items-center gap-1.5 pt-1">
                      <form method="post" action="<?= e(url('/products/' . $pid . '/batches/' . (int) $b['id'] . '/adjust')) ?>" class="flex items-center gap-1 flex-1">
                        <?= csrf_field() ?>
                        <input type="number" name="remaining_qty" min="0" dir="ltr" value="<?= (int) $b['remaining_qty'] ?>" class="input py-1 px-2 text-xs w-20 num">
                        <button type="submit" class="btn-secondary py-1 px-2 text-[11px]">ذخیره</button>
                      </form>
                      <form method="post" action="<?= e(url('/products/' . $pid . '/batches/' . (int) $b['id'] . '/delete')) ?>" onsubmit="return confirm('حذف این بچ؟');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-ghost p-1 text-rose-600" title="حذف"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                      </form>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($canManage): ?>
            <form method="post" action="<?= e(url('/products/' . $pid . '/batches')) ?>" class="space-y-2.5 pt-3 border-t border-line">
              <?= csrf_field() ?>
              <div class="font-semibold text-ink">ثبت بچ جدید</div>
              <input type="text" name="batch_code" required placeholder="کد بچ (مثلاً B-1405-09)" class="input py-1.5 text-xs">
              <div class="grid grid-cols-2 gap-2">
                <input type="text" name="produced_date" dir="ltr" placeholder="تولید 1405/09/25" class="input py-1.5 text-xs num">
                <input type="text" name="expiry_date" dir="ltr" required placeholder="انقضا 1406/03/25 *" class="input py-1.5 text-xs num">
              </div>
              <div class="grid grid-cols-2 gap-2 items-center">
                <input type="number" name="quantity" min="1" required dir="ltr" placeholder="تعداد *" class="input py-1.5 text-xs num">
                <label class="flex items-center gap-1.5 text-[11px] text-ink-muted cursor-pointer">
                  <input type="checkbox" name="sync_stock" value="1" checked>
                  <span>افزودن به موجودی</span>
                </label>
              </div>
              <button type="submit" class="btn-secondary w-full py-1.5 text-xs">افزودن بچ</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

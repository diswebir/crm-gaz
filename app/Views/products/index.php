<?php
$canManage = in_array('products.manage', (array) ($currentPermissions ?? []), true);
$curr = (string) ($currencyCode ?? 'IRT');
?>
<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">محصولات و انبار</h1>
      <p class="text-xs text-ink-muted mt-1 num">
        مجموع <?= e(fa($result['total'])) ?> محصول
        <?php if ($lowStockCount > 0): ?>
          — <a href="<?= e(url('/products?low_stock=1')) ?>" class="text-amber-600 dark:text-amber-400 font-semibold hover:underline"><?= e(fa($lowStockCount)) ?> مورد کمبود موجودی</a>
        <?php endif; ?>
      </p>
    </div>
    <div class="flex items-center gap-2 flex-wrap self-start sm:self-auto">
      <a href="<?= e(url('/products/expiring')) ?>" class="btn-secondary text-xs">
        <?= icon('clock', 'w-4 h-4') ?>
        <span>هشدار انقضا</span>
        <?php if (!empty($expiringCount)): ?>
          <span class="badge-warning num px-1.5 py-0"><?= e(fa((int) $expiringCount)) ?></span>
        <?php endif; ?>
      </a>
      <?php if ($canManage): ?>
        <a href="<?= e(url('/products/import')) ?>" class="btn-secondary text-xs">
          <?= icon('upload', 'w-4 h-4') ?>
          <span>ورود اکسل</span>
        </a>
        <a href="<?= e(url('/products/create')) ?>" class="btn-primary text-xs">
          <?= icon('plus', 'w-4 h-4') ?>
          <span>افزودن محصول</span>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Filters -->
  <form method="get" action="<?= e(url('/products')) ?>" class="card card-body py-3.5">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
      <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="جستجو نام محصول، کد کالا (SKU)..." class="input lg:col-span-2">
      <select name="gaz_type" class="select">
        <option value="">همه انواع گز</option>
        <?php foreach ($gazTypes as $gt): ?>
          <option value="<?= e($gt) ?>" <?= $filters['gaz_type'] === $gt ? 'selected' : '' ?>><?= e($gt) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status" class="select">
        <option value="">همه وضعیت‌ها</option>
        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>فعال</option>
        <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>غیرفعال</option>
      </select>
      <label class="flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-xs text-ink cursor-pointer">
        <input type="checkbox" name="low_stock" value="1" <?= $filters['low_stock'] === '1' ? 'checked' : '' ?>>
        <span>فقط کمبود موجودی</span>
      </label>
      <button type="submit" class="btn-secondary">اعمال فیلتر</button>
    </div>
  </form>

  <!-- Table -->
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>محصول / مشخصات گز</th>
            <th>کد کالا</th>
            <th>قیمت حضوری</th>
            <th>قیمت اینترنتی</th>
            <th>قیمت عمده / B2B</th>
            <th>موجودی انبار</th>
            <th>وضعیت</th>
            <th class="text-left">عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($result['items'])): ?>
            <tr>
              <td colspan="8" class="text-center py-10 text-ink-muted text-sm">هیچ محصولی با این فیلتر یافت نشد.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($result['items'] as $p): ?>
              <?php
              $pid = (int) $p['id'];
              $stock = (int) $p['stock_qty'];
              $threshold = (int) $p['low_stock_threshold'];
              $isOut = $stock <= 0;
              $isLow = !$isOut && $stock <= $threshold;
              $isActive = (int) $p['is_active'] === 1;
              $specs = array_filter([
                  $p['gaz_type'] ?? null,
                  !empty($p['nut_type']) ? ($p['nut_type'] . (!empty($p['nut_percentage']) ? ' ' . fa($p['nut_percentage']) . '٪' : '')) : null,
                  !empty($p['weight_grams']) ? fa($p['weight_grams']) . ' گرم' : null,
              ]);
              ?>
              <tr>
                <td>
                  <a href="<?= e(url('/products/' . $pid)) ?>" class="font-semibold text-ink hover:text-primary transition-colors">
                    <?= e($p['name']) ?>
                  </a>
                  <?php if ($specs !== []): ?>
                    <div class="text-xs text-ink-muted mt-0.5 num"><?= e(implode(' · ', $specs)) ?></div>
                  <?php endif; ?>
                </td>
                <td dir="ltr" class="text-xs font-mono text-ink-muted"><?= e($p['sku']) ?></td>
                <td class="num text-xs font-semibold text-ink"><?= e(money((int) $p['price_retail'], $curr)) ?></td>
                <td class="num text-xs text-ink-muted">
                  <?= (int) $p['price_online'] > 0 ? e(money((int) $p['price_online'], $curr)) : '<span class="opacity-60">معادل حضوری</span>' ?>
                </td>
                <td class="num text-xs text-ink-muted">
                  <?= (int) $p['price_wholesale'] > 0 ? e(money((int) $p['price_wholesale'], $curr)) : '<span class="opacity-60">معادل حضوری</span>' ?>
                </td>
                <td class="num">
                  <span class="<?= $isOut ? 'badge-danger' : ($isLow ? 'badge-warning' : 'badge-success') ?>">
                    <?= e(fa($stock)) ?> <?= e($p['unit']) ?>
                    <?= $isOut ? '(ناموجود)' : ($isLow ? '(کم)' : '') ?>
                  </span>
                </td>
                <td>
                  <span class="<?= $isActive ? 'badge-success' : 'badge-neutral' ?>">
                    <?= $isActive ? 'فعال' : 'غیرفعال' ?>
                  </span>
                </td>
                <td class="text-left">
                  <div class="flex items-center justify-end gap-1.5">
                    <a href="<?= e(url('/products/' . $pid)) ?>" class="btn-ghost px-2 py-1 text-xs">جزئیات</a>
                    <?php if ($canManage): ?>
                      <a href="<?= e(url('/products/' . $pid . '/edit')) ?>" class="btn-ghost px-2 py-1 text-xs">ویرایش</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
    $pagination = [
        'page' => $result['page'],
        'last_page' => $result['last_page'],
        'total' => $result['total'],
        'base_url' => url('/products'),
        'query' => array_filter($filters, static fn($v): bool => $v !== ''),
    ];
    require __DIR__ . '/../partials/pagination.php';
    ?>
  </div>
</div>

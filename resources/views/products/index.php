<?php
/** @var array $products */
/** @var string $q */
/** @var string $type */
/** @var int $page */
/** @var int $pages */
/** @var int $total */
/** @var array $typeLabels */
use App\Core\Rbac;
use App\Support\Jalali;
?>
<div class="page-head">
  <h1>محصولات <span class="muted small">(<?= fa_digits($total) ?> قلم)</span></h1>
  <div class="actions">
    <?php if (Rbac::can('products.manage')): ?><a class="btn btn-ghost" href="<?= e(url('/products/import')) ?>">⬆ ایمپورت اکسل/CSV</a><?php endif; ?>
    <?php if (Rbac::can('products.manage')): ?><a class="btn btn-primary" href="<?= e(url('/products/create')) ?>">+ محصول جدید</a><?php endif; ?>
  </div>
</div>

<form class="filters" method="get" action="<?= e(url('/products')) ?>">
  <label class="field"><span>جستجو (نام / SKU / بارکد)</span>
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="مثال: گز لقمه پسته‌ای">
  </label>
  <label class="field"><span>نوع محصول</span>
    <select class="input" name="type">
      <option value="">همه</option>
      <?php foreach ($typeLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">فیلتر</button></div>
</form>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>تصویر</th><th>نام / SKU</th><th>نوع</th><th>قیمت پایه</th><th>موجودی</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
      <?php if (!$products): ?><tr class="empty-row"><td colspan="7">محصولی یافت نشد.</td></tr><?php endif; ?>
      <?php foreach ($products as $p): ?>
        <?php $low = (int)$p['stock'] <= (int)$p['low_stock_threshold']; ?>
        <tr>
          <td><?php if (!empty($p['image'])): ?><img class="product-thumb" src="<?= e(url('/' . $p['image'])) ?>" alt="<?= e($p['name']) ?>"><?php else: ?><div class="product-thumb" style="display:flex;align-items:center;justify-content:center;color:var(--color-text-muted);font-size:.7rem">—</div><?php endif; ?></td>
          <td><b><?= e($p['name']) ?></b><br><code dir="ltr"><?= e($p['sku']) ?></code><?php if ($p['expiry_date']): ?><br><span class="muted small">انقضا: <?= e(Jalali::birthInfo($p['expiry_date'])['jalali'] ?? $p['expiry_date']) ?></span><?php endif; ?></td>
          <td><?= e($typeLabels[$p['product_type']] ?? $p['product_type']) ?><?php if ($p['nut_percent']): ?><br><span class="muted small">مغز <?= fa_digits($p['nut_percent']) ?>٪</span><?php endif; ?></td>
          <td><?= fa_money((int)$p['base_price']) ?></td>
          <td><span class="badge badge-<?= $low ? 'low' : 'in-stock' ?>"><?= fa_digits($p['stock']) ?> <?= $low ? '(کم)' : '' ?></span></td>
          <td><?= (int)$p['is_active'] === 1 ? '<span class="badge badge-active">فعال</span>' : '<span class="badge badge-inactive">غیرفعال</span>' ?></td>
          <td class="actions-cell"><a class="btn btn-ghost btn-sm" href="<?= e(url('/products/' . $p['id'] . '/edit')) ?>">ویرایش</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $query = ['q' => $q, 'type' => $type]; require __DIR__ . '/../partials/pagination.php'; ?>

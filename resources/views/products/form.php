<?php
/** @var array|null $product */
/** @var array|null $movements */
/** @var array $typeLabels */
/** @var array $nutLabels */
use App\Core\Csrf;
use App\Support\Jalali;
$editing = $product !== null;
$action = $editing ? url('/products/' . $product['id']) : url('/products');
$old = fn(string $key, $default = '') => old($key, $editing ? ($product[$key] ?? $default) : $default);
$priceVal = fn(string $col): string => old($col, $editing ? (string)((int)$product[$col]) : '');
$expiryJalali = '';
if ($editing && $product['expiry_date']) {
    $info = Jalali::birthInfo($product['expiry_date']);
    $expiryJalali = $info['slash'] ?? '';
}
$expiryJalali = old('expiry_date', $expiryJalali);
$faNum = fn($v) => fa_digits((string)$v);
?>
<div class="page-head">
  <h1><?= $editing ? 'ویرایش محصول' : 'محصول جدید' ?></h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/products')) ?>">بازگشت</a></div>
</div>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
  <?= Csrf::field() ?>
  <div class="form-grid">
    <div class="card span-2">
      <h2 class="card-title">مشخصات اصلی</h2>
      <div class="form-grid">
        <div class="field span-2">
          <label for="name">نام محصول <span style="color:var(--color-danger)">*</span></label>
          <input class="input" name="name" id="name" value="<?= e($old('name')) ?>" required placeholder="مثال: گز لقمه پسته‌ای ۳۰ گرمی">
        </div>
        <div class="field">
          <label for="sku">SKU <span class="muted small">(خالی = خودکار)</span></label>
          <input class="input" name="sku" id="sku" value="<?= e($old('sku')) ?>" dir="ltr" style="text-align:left" placeholder="GAZ-0001">
        </div>
        <div class="field">
          <label for="barcode">بارکد</label>
          <input class="input" name="barcode" id="barcode" value="<?= e($old('barcode')) ?>" dir="ltr" style="text-align:left" inputmode="numeric">
        </div>
        <div class="field">
          <label for="product_type">نوع محصول</label>
          <select class="input" name="product_type" id="product_type">
            <?php foreach ($typeLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $old('product_type', 'loghmeh') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="nut_type">نوع مغز</label>
          <select class="input" name="nut_type" id="nut_type">
            <?php foreach ($nutLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $old('nut_type', 'none') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="nut_percent">درصد مغز</label>
          <input class="input" name="nut_percent" id="nut_percent" type="number" min="0" max="100" value="<?= e($old('nut_percent', '0')) ?>">
        </div>
        <div class="field">
          <label for="weight_g">وزن (گرم)</label>
          <input class="input" name="weight_g" id="weight_g" type="number" min="0" value="<?= e($old('weight_g', '0')) ?>">
        </div>
        <div class="field">
          <label for="packaging">نوع بسته‌بندی</label>
          <input class="input" name="packaging" id="packaging" value="<?= e($old('packaging')) ?>" placeholder="جعبه ۲۵ عددی / پاکت ۵۰۰ گرمی">
        </div>
        <div class="field">
          <label for="batch_no">شماره بچ</label>
          <input class="input" name="batch_no" id="batch_no" value="<?= e($old('batch_no')) ?>" dir="ltr" style="text-align:left">
        </div>
        <div class="field">
          <label for="expiry_date">تاریخ انقضا <span class="muted small">(جلالی)</span></label>
          <input class="input" name="expiry_date" id="expiry_date" value="<?= e($expiryJalali) ?>" dir="ltr" style="text-align:left" placeholder="1405/06/30" inputmode="numeric">
        </div>
        <div class="field">
          <label for="image">تصویر محصول</label>
          <input class="input" type="file" name="image" id="image" accept="image/png,image/jpeg,image/webp">
          <?php if ($editing && !empty($product['image'])): ?><img class="product-thumb" style="margin-top:6px;width:88px;height:88px" src="<?= e(url('/' . $product['image'])) ?>" alt="<?= e($product['name']) ?>"><?php endif; ?>
        </div>
        <div class="field" style="align-self:end">
          <label class="checkbox-row"><input type="checkbox" name="is_active" value="1" <?= (int)$old('is_active', '1') === 1 ? 'checked' : '' ?>> محصول فعال است</label>
        </div>
      </div>
    </div>

    <div class="card span-2">
      <h2 class="card-title">قیمت‌گذاری (تومان/ریال)</h2>
      <div class="form-grid">
        <div class="field">
          <label for="base_price">قیمت پایه (فروشگاه حضوری)</label>
          <input class="input" name="base_price" id="base_price" value="<?= e($priceVal('base_price')) ?>" inputmode="numeric" required>
        </div>
        <div class="field">
          <label for="price_online">قیمت اینترنتی</label>
          <input class="input" name="price_online" id="price_online" value="<?= e($priceVal('price_online')) ?>" inputmode="numeric">
        </div>
        <div class="field">
          <label for="price_wholesale">قیمت سازمانی / عمده</label>
          <input class="input" name="price_wholesale" id="price_wholesale" value="<?= e($priceVal('price_wholesale')) ?>" inputmode="numeric">
        </div>
      </div>
      <h2 class="card-title" style="margin-top:var(--space-4)">موجودی</h2>
      <div class="form-grid">
        <?php if (!$editing): ?>
        <div class="field">
          <label for="stock">موجودی اولیه</label>
          <input class="input" name="stock" id="stock" type="number" min="0" value="<?= e($old('stock', '0')) ?>">
        </div>
        <?php else: ?>
        <div class="field">
          <label>موجودی فعلی</label>
          <div class="input" style="display:flex;align-items:center;justify-content:space-between;background:var(--color-surface-alt)"><b><?= $faNum($product['stock']) ?> عدد</b><span class="muted small">اصلاح با «ورود کالا» پایین فرم</span></div>
        </div>
        <?php endif; ?>
        <div class="field">
          <label for="low_stock_threshold">آستانه هشدار کمبود</label>
          <input class="input" name="low_stock_threshold" id="low_stock_threshold" type="number" min="0" value="<?= e($old('low_stock_threshold', '10')) ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= $editing ? 'ذخیره تغییرات' : 'ایجاد محصول' ?></button>
    <a class="btn btn-ghost" href="<?= e(url('/products')) ?>">انصراف</a>
  </div>
</form>

<?php if ($editing): ?>
<div class="card" style="margin-top:var(--space-4);max-width:640px">
  <h2 class="card-title">ورود کالا / اصلاح موجودی</h2>
  <form method="post" action="<?= e(url('/products/' . $product['id'] . '/stock-in')) ?>" class="filters" style="margin-bottom:0">
    <?= Csrf::field() ?>
    <label class="field"><span>تعداد</span><input class="input" type="number" min="1" name="qty" required dir="ltr" style="text-align:left"></label>
    <label class="field"><span>یادداشت</span><input class="input" name="note" placeholder="مثال: خرید بچ جدید از تأمین‌کننده"></label>
    <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">ثبت ورود</button></div>
  </form>
</div>

<div class="card" style="margin-top:var(--space-4)">
  <h2 class="card-title">کاردکس موجودی (۲۰ حرکت اخیر)</h2>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>زمان</th><th>نوع</th><th>تعداد</th><th>مرجع</th><th>یادداشت</th><th>ثبت‌کننده</th></tr></thead>
      <tbody>
        <?php if (empty($movements)): ?><tr class="empty-row"><td colspan="6">حرکتی ثبت نشده است.</td></tr><?php endif; ?>
        <?php foreach (($movements ?? []) as $m): ?>
          <?php $typeLabel = ['purchase' => 'ورود خرید', 'sale' => 'فروش', 'adjustment' => 'اصلاح', 'cancel_restock' => 'برگشت از لغو فاکتور'][$m['type']] ?? $m['type']; ?>
          <tr>
            <td class="muted"><?= e(fa_date($m['created_at'], 'datetime')) ?></td>
            <td><?= e($typeLabel) ?></td>
            <td dir="ltr" style="text-align:center"><?= $m['qty'] >= 0 ? '+' : '' ?><?= e(fa_digits((string)$m['qty'])) ?></td>
            <td><?= e($m['reference_type'] ?? '') ?> <?= e($m['reference_id'] ?? '') ?></td>
            <td><?= e($m['note'] ?? '') ?></td>
            <td><?= e($m['user_name'] ?? 'سیستمی') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

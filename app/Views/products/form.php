<?php
$isEdit = $product !== null;
$action = $isEdit ? url('/products/' . (int) $product['id']) : url('/products');
$unitLabel = \App\Core\Money::unitLabel((string) ($currencyCode ?? 'IRT'));
$selectedGaz = old('gaz_type', $product['gaz_type'] ?? '');
$selectedNut = old('nut_type', $product['nut_type'] ?? '');
$isActive = (int) old('is_active', $isEdit ? (int) $product['is_active'] : 1);
?>
<div class="space-y-5 max-w-3xl">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink"><?= $isEdit ? 'ویرایش محصول' : 'افزودن محصول جدید' ?></h1>
      <p class="text-xs text-ink-muted mt-1"><?= $isEdit ? e($product['name']) : 'مشخصات پایه، قیمت‌گذاری سه‌کاناله و ویژگی‌های تخصصی گز را وارد کنید.' ?></p>
    </div>
    <a href="<?= e($isEdit ? url('/products/' . (int) $product['id']) : url('/products')) ?>" class="btn-secondary">بازگشت</a>
  </div>

  <form method="post" action="<?= e($action) ?>" class="space-y-5">
    <?= csrf_field() ?>

    <!-- Basic info -->
    <div class="card card-body space-y-4">
      <h2 class="font-bold text-sm text-ink border-b border-line pb-2">اطلاعات پایه محصول</h2>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="sm:col-span-2">
          <label class="label" for="name">نام محصول *</label>
          <input id="name" name="name" type="text" required value="<?= e(old('name', $product['name'] ?? '')) ?>" class="input <?= has_error('name') ? 'input-error' : '' ?>" placeholder="مثلاً: گز لقمه‌ای ۲۸٪ پسته ممتاز ۴۵۰ گرمی">
          <?= field_error('name') ?>
        </div>
        <div>
          <label class="label" for="sku">کد کالا (SKU) *</label>
          <input id="sku" name="sku" type="text" dir="ltr" required value="<?= e(old('sku', $product['sku'] ?? '')) ?>" class="input font-mono <?= has_error('sku') ? 'input-error' : '' ?>" placeholder="GAZ-L28-450">
          <?= field_error('sku') ?>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="label" for="unit">واحد شمارش</label>
          <input id="unit" name="unit" type="text" value="<?= e(old('unit', $product['unit'] ?? 'بسته')) ?>" class="input" placeholder="بسته / جعبه / کیلوگرم">
        </div>
        <div>
          <label class="label" for="low_stock_threshold">آستانه هشدار کمبود موجودی</label>
          <input id="low_stock_threshold" name="low_stock_threshold" type="text" dir="ltr" value="<?= e(old('low_stock_threshold', (string) ($product['low_stock_threshold'] ?? 10))) ?>" class="input num <?= has_error('low_stock_threshold') ? 'input-error' : '' ?>">
          <?= field_error('low_stock_threshold') ?>
        </div>
        <div>
          <label class="label" for="is_active">وضعیت فروش</label>
          <select id="is_active" name="is_active" class="select">
            <option value="1" <?= $isActive === 1 ? 'selected' : '' ?>>فعال</option>
            <option value="0" <?= $isActive === 0 ? 'selected' : '' ?>>غیرفعال</option>
          </select>
        </div>
      </div>

      <?php if (!$isEdit): ?>
        <div class="max-w-xs">
          <label class="label" for="stock_qty">موجودی اولیه انبار</label>
          <input id="stock_qty" name="stock_qty" type="text" dir="ltr" value="<?= e(old('stock_qty', '0')) ?>" class="input num <?= has_error('stock_qty') ? 'input-error' : '' ?>">
          <?= field_error('stock_qty') ?>
        </div>
      <?php else: ?>
        <p class="text-xs text-ink-muted">برای تغییر موجودی انبار (شارژ، ضایعات یا اصلاح دستی)، از فرم «تعدیل موجودی» در صفحه جزئیات محصول استفاده کنید تا سابقه گردش ثبت شود.</p>
      <?php endif; ?>

      <div>
        <label class="label" for="description">توضیحات (اختیاری)</label>
        <textarea id="description" name="description" rows="2" class="textarea"><?= e(old('description', $product['description'] ?? '')) ?></textarea>
      </div>
    </div>

    <!-- 3-tier pricing -->
    <div class="card card-body space-y-4">
      <div class="border-b border-line pb-2">
        <h2 class="font-bold text-sm text-ink">قیمت‌گذاری سه‌کاناله (<?= e($unitLabel) ?>)</h2>
        <p class="text-[11px] text-ink-muted mt-0.5">اگر قیمت اینترنتی یا عمده برابر ۰ باشد، هنگام صدور فاکتور همان قیمت فروش حضوری اعمال می‌شود.</p>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="label" for="price_retail">قیمت فروش حضوری *</label>
          <input id="price_retail" name="price_retail" type="text" dir="ltr" required value="<?= e(old('price_retail', (string) ($product['price_retail'] ?? ''))) ?>" class="input num <?= has_error('price_retail') ? 'input-error' : '' ?>" placeholder="450000">
          <?= field_error('price_retail') ?>
        </div>
        <div>
          <label class="label" for="price_online">قیمت فروش اینترنتی</label>
          <input id="price_online" name="price_online" type="text" dir="ltr" value="<?= e(old('price_online', (string) ($product['price_online'] ?? '0'))) ?>" class="input num <?= has_error('price_online') ? 'input-error' : '' ?>" placeholder="0">
          <?= field_error('price_online') ?>
        </div>
        <div>
          <label class="label" for="price_wholesale">قیمت عمده / سازمانی (B2B)</label>
          <input id="price_wholesale" name="price_wholesale" type="text" dir="ltr" value="<?= e(old('price_wholesale', (string) ($product['price_wholesale'] ?? '0'))) ?>" class="input num <?= has_error('price_wholesale') ? 'input-error' : '' ?>" placeholder="0">
          <?= field_error('price_wholesale') ?>
        </div>
      </div>
    </div>

    <!-- Gaz attributes -->
    <div class="card card-body space-y-4">
      <h2 class="font-bold text-sm text-ink border-b border-line pb-2">مشخصات تخصصی گز (اختیاری)</h2>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="label" for="gaz_type">نوع گز</label>
          <select id="gaz_type" name="gaz_type" class="select <?= has_error('gaz_type') ? 'input-error' : '' ?>">
            <option value="">انتخاب کنید...</option>
            <?php foreach ($gazTypes as $gt): ?>
              <option value="<?= e($gt) ?>" <?= $selectedGaz === $gt ? 'selected' : '' ?>><?= e($gt) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_error('gaz_type') ?>
        </div>
        <div>
          <label class="label" for="nut_type">نوع مغز</label>
          <select id="nut_type" name="nut_type" class="select">
            <option value="">انتخاب کنید...</option>
            <?php foreach ($nutTypes as $nt): ?>
              <option value="<?= e($nt) ?>" <?= $selectedNut === $nt ? 'selected' : '' ?>><?= e($nt) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="label" for="nut_percentage">درصد مغز (۰ تا ۱۰۰)</label>
          <input id="nut_percentage" name="nut_percentage" type="text" dir="ltr" value="<?= e(old('nut_percentage', (string) ($product['nut_percentage'] ?? ''))) ?>" class="input num <?= has_error('nut_percentage') ? 'input-error' : '' ?>" placeholder="28">
          <?= field_error('nut_percentage') ?>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="weight_grams">وزن خالص (گرم)</label>
          <input id="weight_grams" name="weight_grams" type="text" dir="ltr" value="<?= e(old('weight_grams', (string) ($product['weight_grams'] ?? ''))) ?>" class="input num <?= has_error('weight_grams') ? 'input-error' : '' ?>" placeholder="450">
          <?= field_error('weight_grams') ?>
        </div>
        <div>
          <label class="label" for="packaging_type">نوع بسته‌بندی</label>
          <input id="packaging_type" name="packaging_type" type="text" value="<?= e(old('packaging_type', $product['packaging_type'] ?? '')) ?>" class="input" placeholder="جعبه مقوایی / قوطی فلزی / ترمه">
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?= e($isEdit ? url('/products/' . (int) $product['id']) : url('/products')) ?>" class="btn-secondary">انصراف</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'ذخیره تغییرات' : 'ثبت محصول' ?></button>
    </div>
  </form>
</div>

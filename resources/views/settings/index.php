<?php
/** @var array $settings */
/** @var array $themes */
use App\Core\Csrf;
$palettes = [
  'pistachio' => 'سبز پسته‌ای',
  'saffron'   => 'طلایی زعفرانی',
  'turquoise' => 'فیروزه‌ای اصفهانی',
  'slate'     => 'سرمه‌ای کلاسیک',
  'charcoal'  => 'زغالی مینیمال',
];
$val = fn(string $k, string $d = '') => $settings[$k] ?? $d;
$logoLight = ($val('brand_logo_light') !== '' ? $val('brand_logo_light') : '');
$logoDark = ($val('brand_logo_dark') !== '' ? $val('brand_logo_dark') : '');
?>
<div class="page-head">
  <h1>تنظیمات سامانه</h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/settings/shipping')) ?>">روش‌های ارسال</a>
    <a class="btn btn-ghost" href="<?= e(url('/backup')) ?>">بکاپ دیتابیس</a>
  </div>
</div>

<div class="form-grid" style="align-items:start">
  <div class="card span-2">
    <h2 class="card-title">① عمومی — فروش و فاکتور</h2>
    <form method="post" action="<?= e(url('/settings')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="section" value="general">
      <div class="form-grid">
        <div class="field">
          <label for="currency">واحد پول</label>
          <select class="input" name="currency" id="currency">
            <option value="TOMAN" <?= $val('currency', 'TOMAN') === 'TOMAN' ? 'selected' : '' ?>>تومان</option>
            <option value="RIAL" <?= $val('currency') === 'RIAL' ? 'selected' : '' ?>>ریال</option>
          </select>
        </div>
        <div class="field">
          <label for="invoice_prefix">پیشوند شماره فاکتور <span class="muted small">(انگلیسی)</span></label>
          <input class="input" name="invoice_prefix" id="invoice_prefix" value="<?= e($val('invoice_prefix', 'INV')) ?>" dir="ltr" style="text-align:left" maxlength="10">
        </div>
        <div class="field">
          <label for="tax_rate_default">مالیات ارزش افزوده پیش‌فرض (٪)</label>
          <input class="input" name="tax_rate_default" id="tax_rate_default" value="<?= e($val('tax_rate_default', '10')) ?>" dir="ltr" style="text-align:left" inputmode="decimal">
        </div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">ذخیره عمومی</button></div>
    </form>
  </div>

  <div class="card span-2">
    <h2 class="card-title">② وایت‌لیبل — هویت کارخانه</h2>
    <form method="post" action="<?= e(url('/settings')) ?>" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <input type="hidden" name="section" value="branding">
      <div class="form-grid">
        <div class="field span-2">
          <label for="brand_name">نام برند / کارخانه</label>
          <input class="input" name="brand_name" id="brand_name" value="<?= e($val('brand_name')) ?>" placeholder="کارخانه گز سکه">
        </div>
        <div class="field span-2">
          <label for="brand_tagline">شعار</label>
          <input class="input" name="brand_tagline" id="brand_tagline" value="<?= e($val('brand_tagline')) ?>">
        </div>
        <div class="field">
          <label for="brand_phone">تلفن</label>
          <input class="input" name="brand_phone" id="brand_phone" value="<?= e($val('brand_phone')) ?>" dir="ltr" style="text-align:left">
        </div>
        <div class="field">
          <label for="brand_site">وب‌سایت</label>
          <input class="input" name="brand_site" id="brand_site" value="<?= e($val('brand_site')) ?>" dir="ltr" style="text-align:left">
        </div>
        <div class="field span-2">
          <label for="brand_address">آدرس</label>
          <input class="input" name="brand_address" id="brand_address" value="<?= e($val('brand_address')) ?>">
        </div>
        <div class="field">
          <label>لوگوی روشن</label>
          <?php if ($logoLight): ?><div style="margin-bottom:6px"><img src="<?= e(url('/' . $logoLight)) ?>" alt="لوگوی روشن" style="max-height:48px;max-width:180px;background:#fff;border:1px solid var(--color-border);border-radius:8px;padding:4px"></div><?php endif; ?>
          <span class="muted small">از «تنظیمات → وایت‌لیبل ویزارد» یا آپلود جدید در همین فرم تغییر نمی‌کند؛ تغییر لوگو از همان ویزارد یا تعویض فایل در <code dir="ltr">uploads/brand</code> انجام می‌شود.</span>
        </div>
        <div class="field">
          <label>لوگوی تیره</label>
          <?php if ($logoDark): ?><div style="margin-bottom:6px"><img src="<?= e(url('/' . $logoDark)) ?>" alt="لوگوی تیره" style="max-height:48px;max-width:180px;background:#1a1a1a;border:1px solid var(--color-border);border-radius:8px;padding:4px"></div><?php endif; ?>
        </div>
        <div class="field span-2">
          <label for="brand_invoice_header">سربرگ فاکتور (اختیاری)</label>
          <input class="input" name="brand_invoice_header" id="brand_invoice_header" value="<?= e($val('brand_invoice_header')) ?>" placeholder="شناسه ملی: … | کد اقتصادی: …">
        </div>
        <div class="field span-2">
          <label for="brand_invoice_footer">پاورقی فاکتور</label>
          <textarea class="input" name="brand_invoice_footer" id="brand_invoice_footer" rows="2"><?= e($val('brand_invoice_footer')) ?></textarea>
        </div>
        <div class="field span-2">
          <label for="brand_receipt_thanks">متن تشکر فیش حرارتی</label>
          <input class="input" name="brand_receipt_thanks" id="brand_receipt_thanks" value="<?= e($val('brand_receipt_thanks')) ?>">
        </div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">ذخیره وایت‌لیبل</button></div>
    </form>
  </div>

  <div class="card span-2">
    <h2 class="card-title">④ سطوح وفاداری مشتریان (FR-06)</h2>
    <p class="muted small" style="margin-top:-6px">سطح مشتری از مجموع خرید یا تعداد فاکتور (هرکدام زودتر) خودکار محاسبه می‌شود؛ ردیف خالی = سطح جدید. ترتیب ردیف‌ها = ترتیب سطوح.</p>
    <form method="post" action="<?= e(url('/settings')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="section" value="loyalty">
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>نام سطح</th><th>حداقل مجموع خرید</th><th>حداقل فاکتور</th><th>تخفیف٪ (خالی = ندارد)</th><th>رنگ</th></tr></thead>
          <tbody>
            <?php $tierRows = ($loyaltyTiers ?? []); for ($i = 0; $i < count($tierRows) + 1; $i++): $t = $tierRows[$i] ?? null; ?>
            <tr>
              <td><input class="input" name="tier_name[]" value="<?= e($t['name_fa'] ?? '') ?>" placeholder="<?= $t === null ? 'سطح جدید…' : '' ?>" maxlength="60"></td>
              <td><input class="input" name="tier_min_spend[]" value="<?= $t ? (int)$t['min_spend'] : '' ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="0"></td>
              <td><input class="input" name="tier_min_orders[]" value="<?= $t ? (int)$t['min_orders'] : '' ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="0"></td>
              <td><input class="input" name="tier_discount_pct[]" value="<?= $t && $t['discount_pct'] !== null ? e(rtrim(rtrim(number_format((float)$t['discount_pct'], 2), '0'), '.')) : '' ?>" dir="ltr" style="text-align:left" inputmode="decimal" placeholder="—"></td>
              <td>
                <select class="input" name="tier_color[]">
                  <?php foreach (['amber' => 'برنزی/کهربایی', 'slate' => 'خاکستری سرمه‌ای', 'saffron' => 'زعفرانی', 'pistachio' => 'سبز', 'turquoise' => 'فیروزه‌ای'] as $ck => $cl): ?>
                    <option value="<?= e($ck) ?>" <?= ($t['color'] ?? 'slate') === $ck ? 'selected' : '' ?>><?= e($cl) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
            </tr>
            <?php endfor; ?>
          </tbody>
        </table>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">ذخیره سطوح</button></div>
      <span class="hint">هشدار: با ذخیره، سطوح قبلی جایگزین می‌شوند؛ فیلترهای لول براساس id به‌روز می‌شوند.</span>
    </form>
  </div>

  <?php if (($currentUser['role'] ?? '') === 'super_admin'): ?>
  <div class="card span-2">
    <div class="flex-between" style="gap:var(--space-3);flex-wrap:wrap">
      <div>
        <h2 class="card-title" style="margin:0">⑥ ربات اعلان‌ها (بله) <span class="muted small">FR-17</span></h2>
        <p class="muted small" style="margin-top:6px">اتصال ربات بله/تلگرام، تست ارسال، کران و صف پیام‌ها — فقط برای مدیر ارشد.</p>
      </div>
      <a class="btn btn-primary" href="<?= e(url('/settings/bots')) ?>">باز کردن تنظیمات ربات ←</a>
    </div>
  </div>
  <?php endif; ?>

  <div class="card span-2">
    <h2 class="card-title">⑤ ظاهر پیش‌فرض سامانه</h2>
    <form method="post" action="<?= e(url('/settings')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="section" value="theme">
      <div class="palette-grid">
        <?php foreach ($palettes as $key => $label): ?>
          <label class="palette-card">
            <input type="radio" name="default_theme" value="<?= e($key) ?>" <?= ($val('default_theme', 'pistachio') === $key) ? 'checked' : '' ?>>
            <b style="font-size:.9rem"><?= e($label) ?></b>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="field" style="margin-top:14px;max-width:340px">
        <label>حالت پیش‌فرض</label>
        <div style="display:flex;gap:14px">
          <label class="checkbox-row"><input type="radio" name="default_mode" value="light" <?= $val('default_mode', 'light') === 'light' ? 'checked' : '' ?>> روشن</label>
          <label class="checkbox-row"><input type="radio" name="default_mode" value="dark" <?= $val('default_mode') === 'dark' ? 'checked' : '' ?>> تاریک</label>
          <label class="checkbox-row"><input type="radio" name="default_mode" value="system" <?= $val('default_mode') === 'system' ? 'checked' : '' ?>> مطابق سیستم</label>
        </div>
        <span class="hint">کاربران می‌توانند تم شخصی خود را از دکمه‌های بالا‌برگی (نوار بالا) تغییر دهند؛ این فقط پیش‌فرض اولیه است.</span>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">ذخیره ظاهر</button></div>
    </form>
  </div>
</div>

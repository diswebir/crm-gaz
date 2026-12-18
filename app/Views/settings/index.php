<?php
$b = $brandingSettings;
$inv = $invoiceSettings;
$tabs = [
    'branding' => 'برندینگ و وایت‌لیبل',
    'invoice' => 'مالی و فاکتور',
    'appearance' => 'ظاهر و تم پیش‌فرض',
    'status' => 'وضعیت سیستم',
];
?>
<div class="space-y-5 max-w-4xl">
  <div>
    <h1 class="text-xl font-bold text-ink">تنظیمات سیستم</h1>
    <p class="text-xs text-ink-muted mt-1">مدیریت هویت بصری، واحد پول، تنظیمات چاپ و ظاهر پیش‌فرض (ویژه مدیرکل)</p>
  </div>

  <!-- Tabs -->
  <div class="flex flex-wrap gap-1.5 border-b border-line pb-2">
    <?php foreach ($tabs as $slug => $label): ?>
      <a
        href="<?= e(url('/settings?tab=' . $slug)) ?>"
        class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors <?= $activeTab === $slug ? 'bg-primary text-primary-fg' : 'text-ink-muted hover:bg-surface-muted hover:text-ink' ?>"
      >
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($activeTab === 'branding'): ?>
    <form method="post" action="<?= e(url('/settings/branding')) ?>" enctype="multipart/form-data" class="card card-body space-y-4">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="brand_name">نام کارخانه / برند *</label>
          <input id="brand_name" name="brand_name" type="text" required value="<?= e(old('brand_name', $b['brand_name'])) ?>" class="input <?= has_error('brand_name') ? 'input-error' : '' ?>">
          <?= field_error('brand_name') ?>
        </div>
        <div>
          <label class="label" for="brand_tagline">شعار یا توضیح کوتاه</label>
          <input id="brand_tagline" name="brand_tagline" type="text" value="<?= e(old('brand_tagline', $b['brand_tagline'])) ?>" class="input">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="contact_phone">تلفن تماس</label>
          <input id="contact_phone" name="contact_phone" type="text" dir="ltr" value="<?= e(old('contact_phone', $b['contact_phone'])) ?>" class="input num">
        </div>
        <div>
          <label class="label" for="contact_email">ایمیل تماس</label>
          <input id="contact_email" name="contact_email" type="email" dir="ltr" value="<?= e(old('contact_email', $b['contact_email'])) ?>" class="input <?= has_error('contact_email') ? 'input-error' : '' ?>">
          <?= field_error('contact_email') ?>
        </div>
        <div>
          <label class="label" for="company_tax_id">شناسه ملی / کد اقتصادی (جهت چاپ فاکتور)</label>
          <input id="company_tax_id" name="company_tax_id" type="text" dir="ltr" value="<?= e(old('company_tax_id', $b['company_tax_id'] ?? '')) ?>" class="input num">
        </div>
      </div>

      <div>
        <label class="label" for="contact_address">نشانی کارخانه / فروشگاه</label>
        <input id="contact_address" name="contact_address" type="text" value="<?= e(old('contact_address', $b['contact_address'])) ?>" class="input">
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-line">
        <div>
          <label class="label" for="logo_light">لوگوی حالت روشن</label>
          <input id="logo_light" name="logo_light" type="file" accept=".png,.jpg,.jpeg,.webp" class="input text-xs py-2">
          <?php if (!empty($b['logo_light_url'])): ?>
            <div class="mt-2 flex items-center gap-2">
              <img src="<?= e($b['logo_light_url']) ?>" alt="لوگو روشن" class="h-10 object-contain rounded border border-line p-1 bg-white">
              <label class="text-[11px] text-rose-600 flex items-center gap-1 cursor-pointer">
                <input type="checkbox" name="remove_logo_light" value="1"> حذف
              </label>
            </div>
          <?php endif; ?>
          <?= field_error('logo_light') ?>
        </div>

        <div>
          <label class="label" for="logo_dark">لوگوی حالت تیره</label>
          <input id="logo_dark" name="logo_dark" type="file" accept=".png,.jpg,.jpeg,.webp" class="input text-xs py-2">
          <?php if (!empty($b['logo_dark_url'])): ?>
            <div class="mt-2 flex items-center gap-2">
              <img src="<?= e($b['logo_dark_url']) ?>" alt="لوگو تیره" class="h-10 object-contain rounded border border-line p-1 bg-zinc-900">
              <label class="text-[11px] text-rose-600 flex items-center gap-1 cursor-pointer">
                <input type="checkbox" name="remove_logo_dark" value="1"> حذف
              </label>
            </div>
          <?php endif; ?>
          <?= field_error('logo_dark') ?>
        </div>

        <div>
          <label class="label" for="favicon">فاوآیکون (PNG/ICO)</label>
          <input id="favicon" name="favicon" type="file" accept=".png,.ico" class="input text-xs py-2">
          <?php if (!empty($b['favicon_url'])): ?>
            <div class="mt-2 flex items-center gap-2">
              <img src="<?= e($b['favicon_url']) ?>" alt="فاوآیکون" class="h-8 w-8 object-contain rounded border border-line p-1">
              <label class="text-[11px] text-rose-600 flex items-center gap-1 cursor-pointer">
                <input type="checkbox" name="remove_favicon" value="1"> حذف
              </label>
            </div>
          <?php endif; ?>
          <?= field_error('favicon') ?>
        </div>
      </div>

      <div class="flex justify-end pt-3 border-t border-line">
        <button type="submit" class="btn-primary">ذخیره برندینگ</button>
      </div>
    </form>

  <?php elseif ($activeTab === 'invoice'): ?>
    <form method="post" action="<?= e(url('/settings/invoice')) ?>" class="card card-body space-y-4">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="currency_code">واحد پول پیش‌فرض</label>
          <select id="currency_code" name="currency_code" class="select <?= has_error('currency_code') ? 'input-error' : '' ?>">
            <option value="IRT" <?= $inv['currency_code'] === 'IRT' ? 'selected' : '' ?>>تومان (IRT)</option>
            <option value="IRR" <?= $inv['currency_code'] === 'IRR' ? 'selected' : '' ?>>ریال (IRR)</option>
          </select>
          <p class="text-[11px] text-ink-muted mt-1">توجه: تغییر واحد پول فقط روی فاکتورهای جدید اعمال می‌شود و فاکتورهای ثبت‌شده قبلی واحد پول خود را حفظ می‌کنند.</p>
          <?= field_error('currency_code') ?>
        </div>
        <div>
          <label class="label" for="thermal_width_mm">عرض کاغذ پرینتر حرارتی</label>
          <select id="thermal_width_mm" name="thermal_width_mm" class="select <?= has_error('thermal_width_mm') ? 'input-error' : '' ?>">
            <option value="80" <?= (int) $inv['thermal_width_mm'] === 80 ? 'selected' : '' ?>>۸۰ میلی‌متر (استاندارد)</option>
            <option value="58" <?= (int) $inv['thermal_width_mm'] === 58 ? 'selected' : '' ?>>۵۸ میلی‌متر (باریک)</option>
          </select>
          <?= field_error('thermal_width_mm') ?>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="invoice_prefix">پیشوند شماره فاکتور قطعی</label>
          <input id="invoice_prefix" name="invoice_prefix" type="text" dir="ltr" required value="<?= e(old('invoice_prefix', $inv['invoice_prefix'])) ?>" class="input font-mono <?= has_error('invoice_prefix') ? 'input-error' : '' ?>" placeholder="INV">
          <?= field_error('invoice_prefix') ?>
        </div>
        <div>
          <label class="label" for="proforma_prefix">پیشوند شماره پیش‌فاکتور</label>
          <input id="proforma_prefix" name="proforma_prefix" type="text" dir="ltr" required value="<?= e(old('proforma_prefix', $inv['proforma_prefix'])) ?>" class="input font-mono <?= has_error('proforma_prefix') ? 'input-error' : '' ?>" placeholder="PRF">
          <?= field_error('proforma_prefix') ?>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="invoice_header">متن سربرگ فاکتور</label>
          <textarea id="invoice_header" name="invoice_header" rows="3" class="textarea"><?= e(old('invoice_header', $inv['invoice_header'])) ?></textarea>
        </div>
        <div>
          <label class="label" for="invoice_footer">متن پاورقی فاکتور</label>
          <textarea id="invoice_footer" name="invoice_footer" rows="3" class="textarea"><?= e(old('invoice_footer', $inv['invoice_footer'])) ?></textarea>
        </div>
      </div>

      <div class="flex justify-end pt-3 border-t border-line">
        <button type="submit" class="btn-primary">ذخیره تنظیمات فاکتور</button>
      </div>
    </form>

  <?php elseif ($activeTab === 'appearance'): ?>
    <form method="post" action="<?= e(url('/settings/appearance')) ?>" class="card card-body space-y-5" x-data="{ palette: <?= e(json_encode($selectedPalette)) ?>, mode: <?= e(json_encode($selectedMode)) ?> }">
      <?= csrf_field() ?>
      <div>
        <span class="label">پالت رنگی پیش‌فرض سیستم</span>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-1">
          <?php foreach ($palettes as $p): ?>
            <label
              class="flex items-center gap-3 rounded-xl border p-3.5 cursor-pointer transition-colors"
              :class="palette === <?= e(json_encode($p['slug'])) ?> ? 'border-primary bg-primary-soft/50' : 'border-line hover:bg-surface-muted/50'"
            >
              <input
                type="radio"
                name="theme_palette"
                value="<?= e($p['slug']) ?>"
                x-model="palette"
                @change="window.CrmGaz && window.CrmGaz.previewPalette(palette)"
                class="sr-only"
              >
              <span class="w-8 h-8 rounded-full shrink-0 border border-black/10" style="background: <?= e($p['primary_hex']) ?>"></span>
              <div class="min-w-0">
                <div class="text-xs font-bold text-ink truncate"><?= e($p['name_fa']) ?></div>
                <div class="text-[11px] text-ink-muted truncate"><?= e($p['description_fa']) ?></div>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <span class="label">حالت ظاهری پیش‌فرض</span>
        <div class="grid grid-cols-3 gap-3 mt-1 max-w-md">
          <?php foreach (['light' => 'روشن', 'dark' => 'تیره', 'system' => 'مطابق سیستم'] as $mVal => $mLabel): ?>
            <label
              class="flex items-center justify-center rounded-xl border py-2.5 px-3 cursor-pointer text-xs font-semibold transition-colors"
              :class="mode === <?= e(json_encode($mVal)) ?> ? 'border-primary bg-primary-soft text-primary' : 'border-line text-ink hover:bg-surface-muted/50'"
            >
              <input
                type="radio"
                name="theme_mode"
                value="<?= e($mVal) ?>"
                x-model="mode"
                @change="window.CrmGaz && window.CrmGaz.applyTheme(mode, palette)"
                class="sr-only"
              >
              <span><?= e($mLabel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <p class="text-[11px] text-ink-muted mt-2">کاربران همچنان می‌توانند در صفحه «پروفایل کاربری» تم شخصی خود را انتخاب کنند.</p>
      </div>

      <div class="flex justify-end pt-3 border-t border-line">
        <button type="submit" class="btn-primary">ذخیره تم پیش‌فرض</button>
      </div>
    </form>

  <?php else: ?>
    <div class="card card-body space-y-4 text-xs">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="rounded-xl border border-line p-3 flex justify-between">
          <span class="text-ink-muted">نسخه PHP</span>
          <span class="font-bold text-ink num" dir="ltr"><?= e($envCheck['php_version']) ?></span>
        </div>
        <div class="rounded-xl border border-line p-3 flex justify-between">
          <span class="text-ink-muted">موتور دیتابیس</span>
          <span class="font-bold text-ink num" dir="ltr"><?= e(strtoupper($dbInfo['driver']) . ' ' . $dbInfo['version']) ?></span>
        </div>
        <div class="rounded-xl border border-line p-3 flex justify-between">
          <span class="text-ink-muted">وضعیت قفل ویزارد نصب</span>
          <span class="<?= $isLocked ? 'badge-success' : 'badge-danger' ?>"><?= $isLocked ? 'قفل‌شده و ایمن' : 'باز' ?></span>
        </div>
        <div class="rounded-xl border border-line p-3 flex justify-between">
          <span class="text-ink-muted">مسیر پایه (BASE_PATH)</span>
          <span class="font-mono text-ink" dir="ltr"><?= e($basePath !== '' ? $basePath : '/') ?></span>
        </div>
      </div>

      <div>
        <div class="font-semibold text-ink mb-2">افزونه‌های PHP</div>
        <div class="flex flex-wrap gap-1.5">
          <?php foreach ($envCheck['required_extensions'] as $ext => $ok): ?>
            <span class="<?= $ok ? 'badge-success' : 'badge-danger' ?>" dir="ltr"><?= e($ext) ?></span>
          <?php endforeach; ?>
          <?php foreach ($envCheck['recommended_extensions'] as $ext => $ok): ?>
            <span class="<?= $ok ? 'badge-info' : 'badge-warning' ?>" dir="ltr"><?= e($ext) ?></span>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <div class="font-semibold text-ink mb-2">دسترسی نوشتن پوشه‌ها</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
          <?php foreach ($envCheck['writable_dirs'] as $rel => $ok): ?>
            <div class="flex justify-between rounded-lg border border-line px-3 py-1.5">
              <span class="font-mono text-ink-muted truncate" dir="ltr"><?= e($rel) ?></span>
              <span class="<?= $ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600' ?> font-medium"><?= $ok ? 'قابل نوشتن' : 'خطا' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="pt-2 border-t border-line space-y-1.5">
        <div class="font-semibold text-ink">دستور پیشنهادی Cron Job در cPanel (برای صف پس‌زمینه)</div>
        <pre dir="ltr" class="rounded-xl bg-surface-muted border border-line p-3 overflow-x-auto font-mono text-[11px] text-ink"><?= e($cronSnippet) ?></pre>
      </div>
    </div>
  <?php endif; ?>
</div>

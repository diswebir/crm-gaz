<div class="space-y-6">
  <div>
    <h2 class="text-lg font-bold text-ink">مرحله ۳: تنظیمات وایت‌لیبل و برندینگ کارخانه</h2>
    <p class="text-xs text-ink-muted mt-1">این اطلاعات در پنل، صفحه ورود و سربرگ فاکتورها نمایش داده می‌شود (بعداً در تنظیمات قابل ویرایش است).</p>
  </div>

  <form method="post" action="<?= e(url('/install/step/3')) ?>" enctype="multipart/form-data" class="space-y-4">
    <?= csrf_field() ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="brand_name">نام کارخانه / برند *</label>
        <input id="brand_name" name="brand_name" type="text" required value="<?= e(old('brand_name', $brand['brand_name'] ?? '')) ?>" class="input <?= has_error('brand_name') ? 'input-error' : '' ?>" placeholder="مثلاً: گز اصیل اصفهان">
        <?= field_error('brand_name') ?>
      </div>
      <div>
        <label class="label" for="brand_tagline">شعار یا توضیح کوتاه (اختیاری)</label>
        <input id="brand_tagline" name="brand_tagline" type="text" value="<?= e(old('brand_tagline', $brand['brand_tagline'] ?? '')) ?>" class="input" placeholder="تولیدکننده گز ممتاز پسته و بادام">
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="contact_phone">تلفن تماس (برای فاکتور)</label>
        <input id="contact_phone" name="contact_phone" type="text" dir="ltr" value="<?= e(old('contact_phone', $brand['contact_phone'] ?? '')) ?>" class="input num" placeholder="031-32220000">
      </div>
      <div>
        <label class="label" for="contact_email">ایمیل تماس</label>
        <input id="contact_email" name="contact_email" type="email" dir="ltr" value="<?= e(old('contact_email', $brand['contact_email'] ?? '')) ?>" class="input <?= has_error('contact_email') ? 'input-error' : '' ?>">
        <?= field_error('contact_email') ?>
      </div>
    </div>

    <div>
      <label class="label" for="contact_address">نشانی کارخانه / فروشگاه</label>
      <input id="contact_address" name="contact_address" type="text" value="<?= e(old('contact_address', $brand['contact_address'] ?? '')) ?>" class="input" placeholder="اصفهان، ...">
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
      <div>
        <label class="label" for="logo_light">لوگوی حالت روشن (PNG/JPG/WEBP)</label>
        <input id="logo_light" name="logo_light" type="file" accept=".png,.jpg,.jpeg,.webp" class="input text-xs py-2">
        <?php if (!empty($brand['logo_light'])): ?>
          <img src="<?= e(url('/media/branding/' . $brand['logo_light'])) ?>" alt="لوگو روشن" class="mt-2 h-10 object-contain rounded border border-line p-1 bg-white">
        <?php endif; ?>
        <?= field_error('logo_light') ?>
      </div>
      <div>
        <label class="label" for="logo_dark">لوگوی حالت تیره (اختیاری)</label>
        <input id="logo_dark" name="logo_dark" type="file" accept=".png,.jpg,.jpeg,.webp" class="input text-xs py-2">
        <?php if (!empty($brand['logo_dark'])): ?>
          <img src="<?= e(url('/media/branding/' . $brand['logo_dark'])) ?>" alt="لوگو تیره" class="mt-2 h-10 object-contain rounded border border-line p-1 bg-zinc-900">
        <?php endif; ?>
        <?= field_error('logo_dark') ?>
      </div>
      <div>
        <label class="label" for="favicon">فاوآیکون (PNG/ICO)</label>
        <input id="favicon" name="favicon" type="file" accept=".png,.ico" class="input text-xs py-2">
        <?php if (!empty($brand['favicon'])): ?>
          <img src="<?= e(url('/media/branding/' . $brand['favicon'])) ?>" alt="فاوآیکون" class="mt-2 h-8 w-8 object-contain rounded border border-line p-1">
        <?php endif; ?>
        <?= field_error('favicon') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="invoice_header">متن سربرگ فاکتور (اختیاری)</label>
        <textarea id="invoice_header" name="invoice_header" rows="2" class="textarea" placeholder="تضمین اصالت و تازگی محصول"><?= e(old('invoice_header', $brand['invoice_header'] ?? '')) ?></textarea>
      </div>
      <div>
        <label class="label" for="invoice_footer">متن پاورقی فاکتور (اختیاری)</label>
        <textarea id="invoice_footer" name="invoice_footer" rows="2" class="textarea" placeholder="از خرید شما سپاسگزاریم."><?= e(old('invoice_footer', $brand['invoice_footer'] ?? '')) ?></textarea>
      </div>
    </div>

    <div class="flex items-center justify-between pt-3 border-t border-line">
      <a href="<?= e(url('/install/step/2')) ?>" class="btn-secondary">
        <?= icon('arrow-right', 'w-4 h-4') ?>
        <span>مرحله قبل</span>
      </a>
      <button type="submit" class="btn-primary">
        <span>ادامه و واحد پول</span>
        <?= icon('arrow-left', 'w-4 h-4') ?>
      </button>
    </div>
  </form>
</div>

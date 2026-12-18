<div class="card">
  <h2 class="card-title">وایت‌لیبل — هویت کارخانه</h2>
  <p class="muted small">این اطلاعات روی فاکتور چاپی، فیش حرارتی و صفحه ورود نمایش داده می‌شود؛ همهٔ موارد بعداً از «تنظیمات» قابل تغییرند.</p>
  <form method="post" action="<?= e(url('/setup/branding')) ?>" enctype="multipart/form-data">
    <?= \App\Core\Csrf::field() ?>
    <div class="form-grid">
      <div class="field span-2">
        <label for="brand_name">نام کارخانه / برند <span style="color:var(--color-danger)">*</span></label>
        <input class="input" name="brand_name" id="brand_name" value="<?= e(old('brand_name')) ?>" required placeholder="مثال: کارخانه گز سکه">
      </div>
      <div class="field span-2">
        <label for="brand_tagline">شعار / تگ‌لاین</label>
        <input class="input" name="brand_tagline" id="brand_tagline" value="<?= e(old('brand_tagline')) ?>" placeholder="مثال: گز اصل اصفهان از سال ۱۳۴۸">
      </div>
      <div class="field">
        <label for="brand_phone">تلفن</label>
        <input class="input" name="brand_phone" id="brand_phone" value="<?= e(old('brand_phone')) ?>" dir="ltr" style="text-align:left" placeholder="031XXXXXXX">
      </div>
      <div class="field">
        <label for="brand_site">وب‌سایت</label>
        <input class="input" name="brand_site" id="brand_site" value="<?= e(old('brand_site')) ?>" dir="ltr" style="text-align:left" placeholder="https://example.ir">
      </div>
      <div class="field span-2">
        <label for="brand_address">آدرس</label>
        <input class="input" name="brand_address" id="brand_address" value="<?= e(old('brand_address')) ?>" placeholder="اصفهان، شهرک صنعتی …">
      </div>
      <div class="field span-2">
        <label for="logo_light">لوگوی حالت روشن <span class="muted small">(PNG/JPEG/WEBP — حداکثر ۵۱۲KB)</span></label>
        <input class="input" type="file" name="logo_light" id="logo_light" accept="image/png,image/jpeg,image/webp,image/gif">
      </div>
      <div class="field span-2">
        <label for="logo_dark">لوگوی حالت تیره <span class="muted small">(PNG/JPEG/WEBP — حداکثر ۵۱۲KB)</span></label>
        <input class="input" type="file" name="logo_dark" id="logo_dark" accept="image/png,image/jpeg,image/webp,image/gif">
      </div>
      <div class="field span-2">
        <label for="favicon">فاوآیکون <span class="muted small">(اختیاری)</span></label>
        <input class="input" type="file" name="favicon" id="favicon" accept="image/png,image/jpeg,image/webp,image/gif">
      </div>
      <div class="field span-2">
        <label for="brand_invoice_header">متن سربرگ فاکتور <span class="muted small">(اختیاری — مثلاً شناسه ملی / کد اقتصادی)</span></label>
        <input class="input" name="brand_invoice_header" id="brand_invoice_header" value="<?= e(old('brand_invoice_header')) ?>" placeholder="شناسه ملی: ۱۴۰۰۰۰۰۰۰۰۰ | کد اقتصادی: ...">
      </div>
      <div class="field span-2">
        <label for="brand_invoice_footer">متن پاورقی فاکتور</label>
        <textarea class="input" name="brand_invoice_footer" id="brand_invoice_footer" rows="2"><?= e(old('brand_invoice_footer', 'با تشکر از انتخاب شما')) ?></textarea>
      </div>
      <div class="field span-2">
        <label for="brand_receipt_thanks">متن تشکر فیش حرارتی</label>
        <input class="input" name="brand_receipt_thanks" id="brand_receipt_thanks" value="<?= e(old('brand_receipt_thanks', 'با تشکر از خرید شما')) ?>">
      </div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">ادامه ← واحد پول</button>
    </div>
  </form>
</div>

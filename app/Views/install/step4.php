<div class="space-y-6">
  <div>
    <h2 class="text-lg font-bold text-ink">مرحله ۴: واحد پول و تنظیمات پایه فاکتور</h2>
    <p class="text-xs text-ink-muted mt-1">واحد پول پیش‌فرض نمایش مبالغ و عرض کاغذ پرینتر حرارتی فروشگاه حضوری را مشخص کنید.</p>
  </div>

  <form method="post" action="<?= e(url('/install/step/4')) ?>" class="space-y-5">
    <?= csrf_field() ?>

    <div>
      <span class="label">واحد پول پیش‌فرض</span>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-1">
        <label class="flex items-start gap-3 rounded-xl border border-line p-4 cursor-pointer hover:bg-surface-muted/50 has-[:checked]:border-primary has-[:checked]:bg-primary-soft/50">
          <input type="radio" name="currency_code" value="IRT" <?= $currencyCode === 'IRT' ? 'checked' : '' ?> class="mt-1 accent-emerald-700">
          <div>
            <div class="font-semibold text-sm text-ink">تومان (پیشنهادی)</div>
            <div class="text-xs text-ink-muted mt-0.5 num">مثلاً: ۱,۲۵۰,۰۰۰ تومان</div>
          </div>
        </label>
        <label class="flex items-start gap-3 rounded-xl border border-line p-4 cursor-pointer hover:bg-surface-muted/50 has-[:checked]:border-primary has-[:checked]:bg-primary-soft/50">
          <input type="radio" name="currency_code" value="IRR" <?= $currencyCode === 'IRR' ? 'checked' : '' ?> class="mt-1 accent-emerald-700">
          <div>
            <div class="font-semibold text-sm text-ink">ریال</div>
            <div class="text-xs text-ink-muted mt-0.5 num">مثلاً: ۱۲,۵۰۰,۰۰۰ ریال</div>
          </div>
        </label>
      </div>
    </div>

    <div>
      <span class="label">عرض کاغذ پرینتر حرارتی فروشگاه حضوری</span>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-1">
        <label class="flex items-start gap-3 rounded-xl border border-line p-4 cursor-pointer hover:bg-surface-muted/50 has-[:checked]:border-primary has-[:checked]:bg-primary-soft/50">
          <input type="radio" name="thermal_width_mm" value="80" <?= (int) $thermalWidth === 80 ? 'checked' : '' ?> class="mt-1 accent-emerald-700">
          <div>
            <div class="font-semibold text-sm text-ink num">۸۰ میلی‌متر (استاندارد — پیشنهادی)</div>
            <div class="text-xs text-ink-muted mt-0.5">مناسب اکثر فیش‌پرینترهای فروشگاهی</div>
          </div>
        </label>
        <label class="flex items-start gap-3 rounded-xl border border-line p-4 cursor-pointer hover:bg-surface-muted/50 has-[:checked]:border-primary has-[:checked]:bg-primary-soft/50">
          <input type="radio" name="thermal_width_mm" value="58" <?= (int) $thermalWidth === 58 ? 'checked' : '' ?> class="mt-1 accent-emerald-700">
          <div>
            <div class="font-semibold text-sm text-ink num">۵۸ میلی‌متر (باریک)</div>
            <div class="text-xs text-ink-muted mt-0.5">مناسب پرینترهای کوچک و سیار</div>
          </div>
        </label>
      </div>
    </div>

    <div class="rounded-xl border border-line bg-surface-muted/40 p-3.5 text-xs text-ink-muted">
      <strong class="text-ink">مالیات (VAT):</strong> به‌صورت پیش‌فرض روی فاکتورها ۰٪ است و هنگام صدور فاکتور برای <strong>مشتریان سازمانی (B2B)</strong> می‌توانید درصد مالیات را به‌صورت دستی وارد کنید.
    </div>

    <div class="flex items-center justify-between pt-3 border-t border-line">
      <a href="<?= e(url('/install/step/3')) ?>" class="btn-secondary">
        <?= icon('arrow-right', 'w-4 h-4') ?>
        <span>مرحله قبل</span>
      </a>
      <button type="submit" class="btn-primary">
        <span>ادامه و انتخاب تم</span>
        <?= icon('arrow-left', 'w-4 h-4') ?>
      </button>
    </div>
  </form>
</div>

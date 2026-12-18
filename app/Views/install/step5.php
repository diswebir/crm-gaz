<div class="space-y-6" x-data="{ palette: <?= e(json_encode($selectedPalette)) ?>, mode: <?= e(json_encode($selectedMode)) ?> }">
  <div>
    <h2 class="text-lg font-bold text-ink">مرحله ۵: انتخاب پالت رنگی اولیه و تکمیل نصب</h2>
    <p class="text-xs text-ink-muted mt-1">با کلیک روی هر پالت یا حالت، پیش‌نمایش زنده را روی همین صفحه ببینید.</p>
  </div>

  <form method="post" action="<?= e(url('/install/complete')) ?>" class="space-y-5">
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
      <div class="grid grid-cols-3 gap-3 mt-1">
        <?php foreach (['light' => 'روشن', 'dark' => 'تیره', 'system' => 'مطابق سیستم'] as $mVal => $mLabel): ?>
          <label
            class="flex items-center justify-center gap-2 rounded-xl border py-2.5 px-3 cursor-pointer text-xs font-semibold transition-colors"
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
    </div>

    <div class="rounded-xl border border-line bg-surface-muted/40 p-4 space-y-2 text-xs">
      <div class="font-bold text-ink mb-2">خلاصه تنظیمات نصب</div>
      <div class="grid grid-cols-2 gap-2">
        <div class="text-ink-muted">دیتابیس:</div><div class="font-medium text-ink" dir="ltr"><?= e($summary['database']) ?></div>
        <div class="text-ink-muted">نام کاربری مدیرکل:</div><div class="font-medium text-ink" dir="ltr"><?= e($summary['admin_username']) ?></div>
        <div class="text-ink-muted">نام برند:</div><div class="font-medium text-ink"><?= e($summary['brand_name']) ?></div>
        <div class="text-ink-muted">واحد پول:</div><div class="font-medium text-ink"><?= e($summary['currency']) ?></div>
        <div class="text-ink-muted">عرض فیش حرارتی:</div><div class="font-medium text-ink num"><?= e(fa($summary['thermal'])) ?> میلی‌متر</div>
      </div>
    </div>

    <div class="flex items-center justify-between pt-3 border-t border-line">
      <a href="<?= e(url('/install/step/4')) ?>" class="btn-secondary">
        <?= icon('arrow-right', 'w-4 h-4') ?>
        <span>مرحله قبل</span>
      </a>
      <button type="submit" class="btn-primary">
        <?= icon('check', 'w-4 h-4') ?>
        <span>تکمیل نصب و قفل ویزارد</span>
      </button>
    </div>
  </form>
</div>

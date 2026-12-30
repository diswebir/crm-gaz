<?php
$palettes = [
  'pistachio' => ['name' => 'سبز پسته‌ای', 'dots' => ['#2e7d32', '#66bb6a', '#f5f9f3']],
  'saffron'   => ['name' => 'طلایی زعفرانی', 'dots' => ['#b45309', '#d97706', '#faf6ec']],
  'turquoise' => ['name' => 'فیروزه‌ای اصفهانی', 'dots' => ['#0f766e', '#2dd4bf', '#eefafa']],
  'slate'     => ['name' => 'سرمه‌ای کلاسیک', 'dots' => ['#1e3a5f', '#d4af37', '#eef1f6']],
  'charcoal'  => ['name' => 'زغالی مینیمال', 'dots' => ['#3f3f46', '#a1a1aa', '#f4f4f5']],
];
?>
<div class="card">
  <h2 class="card-title">پالت رنگ و حالت پیش‌فرض</h2>
  <p class="muted small">۵ پالت × ۲ حالت (روشن/تاریک) — همه با نسبت کنتراست WCAG AA. هر کاربر بعداً می‌تواند تم خود را تغییر دهد.</p>
  <form method="post" action="<?= e(url('/setup/theme')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="palette-grid">
      <?php foreach ($palettes as $key => $p): ?>
        <label class="palette-card">
          <input type="radio" name="theme" value="<?= e($key) ?>" <?= $selected === $key ? 'checked' : '' ?>>
          <div class="palette-swatch"><?php foreach ($p['dots'] as $d): ?><span class="palette-dot" style="background:<?= e($d) ?>"></span><?php endforeach; ?></div>
          <b style="font-size:.88rem"><?= e($p['name']) ?></b>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="field" style="margin-top:16px">
      <label>حالت پیش‌فرض</label>
      <div style="display:flex;gap:14px;flex-wrap:wrap">
        <label class="checkbox-row"><input type="radio" name="mode" value="light" <?= $mode !== 'dark' && $mode !== 'system' ? 'checked' : '' ?>> حالت روشن</label>
        <label class="checkbox-row"><input type="radio" name="mode" value="dark" <?= $mode === 'dark' ? 'checked' : '' ?>> حالت تاریک</label>
        <label class="checkbox-row"><input type="radio" name="mode" value="system" <?= $mode === 'system' ? 'checked' : '' ?>> مطابق سیستم کاربر</label>
      </div>
    </div>
    <div class="alert alert-success" style="margin-top:14px">با زدن دکمهٔ «پایان نصب»، ویزارد برای همیشه قفل می‌شود. تنها راه بازگشایی: افزودن <code dir="ltr">SetEnv CRM_SETUP_RESET 1</code> به فایل <code>.htaccess</code> (سپس حذفش کنید).</div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">✓ پایان نصب و قفل ویزارد</button>
    </div>
  </form>
</div>

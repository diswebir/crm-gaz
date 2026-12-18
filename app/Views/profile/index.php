<?php
$user = (array) ($user ?? $currentUser ?? []);
$currentMode = (string) ($user['theme_mode'] ?? 'system');
$currentPalette = (string) ($user['theme_palette'] ?? '');
?>
<div class="space-y-6 max-w-4xl">
  <div>
    <h1 class="text-xl font-bold text-ink">پروفایل کاربری</h1>
    <p class="text-xs text-ink-muted mt-1">تغییر رمز عبور و شخصی‌سازی ظاهر پنل</p>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="card">
      <div class="card-header">
        <h2 class="font-bold text-sm text-ink">تغییر رمز عبور</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/profile/password')) ?>" class="space-y-4">
          <?= csrf_field() ?>
          <div>
            <label class="label" for="current_password">رمز عبور فعلی</label>
            <input id="current_password" name="current_password" type="password" dir="ltr" required autocomplete="current-password" class="input <?= has_error('current_password') ? 'input-error' : '' ?>">
            <?= field_error('current_password') ?>
          </div>
          <div>
            <label class="label" for="password">رمز عبور جدید (حداقل ۸ کاراکتر)</label>
            <input id="password" name="password" type="password" dir="ltr" required minlength="8" autocomplete="new-password" class="input <?= has_error('password') ? 'input-error' : '' ?>">
            <?= field_error('password') ?>
          </div>
          <div>
            <label class="label" for="password_confirmation">تکرار رمز عبور جدید</label>
            <input id="password_confirmation" name="password_confirmation" type="password" dir="ltr" required minlength="8" autocomplete="new-password" class="input">
          </div>
          <button type="submit" class="btn-primary">ذخیره رمز عبور جدید</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2 class="font-bold text-sm text-ink">ظاهر و تم شخصی</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/profile/appearance')) ?>" class="space-y-4">
          <?= csrf_field() ?>
          <div>
            <label class="label" for="theme_mode">حالت روشن / تیره</label>
            <select id="theme_mode" name="theme_mode" class="select">
              <option value="system" <?= $currentMode === 'system' ? 'selected' : '' ?>>مطابق سیستم عامل</option>
              <option value="light" <?= $currentMode === 'light' ? 'selected' : '' ?>>روشن</option>
              <option value="dark" <?= $currentMode === 'dark' ? 'selected' : '' ?>>تیره</option>
            </select>
          </div>
          <div>
            <label class="label" for="theme_palette">پالت رنگی</label>
            <select id="theme_palette" name="theme_palette" class="select">
              <option value="" <?= $currentPalette === '' ? 'selected' : '' ?>>پیروی از پیش‌فرض سیستم</option>
              <?php foreach ($palettes as $p): ?>
                <option value="<?= e($p['slug']) ?>" <?= $currentPalette === $p['slug'] ? 'selected' : '' ?>><?= e($p['name_fa']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn-primary">ذخیره تنظیمات ظاهری</button>
        </form>
      </div>
    </div>
  </div>
</div>

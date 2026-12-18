<div class="space-y-6">
  <div>
    <h2 class="text-lg font-bold text-ink">مرحله ۲: ایجاد حساب مدیرکل (Super Admin)</h2>
    <p class="text-xs text-ink-muted mt-1">این حساب دسترسی کامل به تمام بخش‌ها، تنظیمات و مدیریت کارمندان خواهد داشت.</p>
  </div>

  <form method="post" action="<?= e(url('/install/step/2')) ?>" class="space-y-4">
    <?= csrf_field() ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="full_name">نام و نام خانوادگی</label>
        <input id="full_name" name="full_name" type="text" required value="<?= e(old('full_name', $admin['full_name'])) ?>" class="input <?= has_error('full_name') ? 'input-error' : '' ?>" placeholder="مثلاً: محمد رضایی">
        <?= field_error('full_name') ?>
      </div>
      <div>
        <label class="label" for="username">نام کاربری (انگلیسی)</label>
        <input id="username" name="username" type="text" dir="ltr" required value="<?= e(old('username', $admin['username'])) ?>" class="input <?= has_error('username') ? 'input-error' : '' ?>" placeholder="admin">
        <?= field_error('username') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="email">ایمیل (اختیاری)</label>
        <input id="email" name="email" type="email" dir="ltr" value="<?= e(old('email', $admin['email'])) ?>" class="input <?= has_error('email') ? 'input-error' : '' ?>" placeholder="admin@example.com">
        <?= field_error('email') ?>
      </div>
      <div>
        <label class="label" for="phone">شماره موبایل (اختیاری)</label>
        <input id="phone" name="phone" type="tel" dir="ltr" value="<?= e(old('phone', $admin['phone'])) ?>" class="input num <?= has_error('phone') ? 'input-error' : '' ?>" placeholder="09123456789">
        <?= field_error('phone') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="password">رمز عبور (حداقل ۸ کاراکتر)</label>
        <input id="password" name="password" type="password" dir="ltr" <?= empty($admin['has_saved_password']) ? 'required' : '' ?> minlength="8" autocomplete="new-password" class="input <?= has_error('password') ? 'input-error' : '' ?>" placeholder="<?= !empty($admin['has_saved_password']) ? '•••••••• (ذخیره شده)' : '' ?>">
        <?= field_error('password') ?>
      </div>
      <div>
        <label class="label" for="password_confirmation">تکرار رمز عبور</label>
        <input id="password_confirmation" name="password_confirmation" type="password" dir="ltr" <?= empty($admin['has_saved_password']) ? 'required' : '' ?> minlength="8" autocomplete="new-password" class="input">
      </div>
    </div>

    <div class="flex items-center justify-between pt-3 border-t border-line">
      <a href="<?= e(url('/install/step/1')) ?>" class="btn-secondary">
        <?= icon('arrow-right', 'w-4 h-4') ?>
        <span>مرحله قبل</span>
      </a>
      <button type="submit" class="btn-primary">
        <span>ادامه و برندینگ</span>
        <?= icon('arrow-left', 'w-4 h-4') ?>
      </button>
    </div>
  </form>
</div>
